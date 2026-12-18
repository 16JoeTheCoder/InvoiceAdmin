<?php

namespace App\Filament\Resources\PurchaseOrders;

use App\Contracts\ImportLandedCostInterface;
use App\Contracts\JournalEngineInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Enums\PurchaseOrderStatus;
use App\Enums\TrxCode;
use App\Events\PurchaseOrderReceived;
use App\Models\PurchaseOrder;
use App\Support\MoneyMath;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

/** PO status actions + the contract §5 goods-receipt flow. */
final class PurchaseOrderActions
{
    public static function markOrdered(): Action
    {
        return Action::make('markOrdered')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('purchase_orders.edit'))
            ->label('Mark ordered')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Draft)
            ->requiresConfirmation()
            ->modalDescription(__('The PO is sent to the supplier; lines stay editable until goods arrive.'))
            ->action(function (PurchaseOrder $record) {
                if (! $record->items()->exists()) {
                    Notification::make()->title('Add at least one line before ordering')->danger()->send();

                    return;
                }
                $record->update(['status' => PurchaseOrderStatus::Ordered]);
                Notification::make()->title("{$record->number} marked as ordered")->success()->send();
            });
    }

    public static function receiveGoods(): Action
    {
        return Action::make('receiveGoods')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('purchase_orders.edit'))
            ->label('Receive goods')
            ->icon(Heroicon::OutlinedInboxArrowDown)
            ->color('success')
            ->visible(fn (PurchaseOrder $record) => $record->status === PurchaseOrderStatus::Ordered)
            ->modalHeading(fn (PurchaseOrder $record) => "Receive {$record->number}")
            ->modalDescription(fn (PurchaseOrder $record) => "Stock goes into {$record->warehouse?->name} at these unit costs; the weighted average cost is updated.")
            ->modalSubmitActionLabel(__('Receive into stock'))
            ->mountUsing(function (PurchaseOrder $record) {
                if (self::allocatesLandedCost($record)) {
                    app(ImportLandedCostInterface::class)->allocateToPurchaseOrder($record);
                }
                $record->load(['items.product', 'warehouse']);
            })
            ->schema(fn (PurchaseOrder $record) => $record->items()->with('product')->get()->map(
                fn ($item) => TextEntry::make("receive_line_{$item->id}")
                    ->label("{$item->product->sku} × {$item->qty}".($item->dot_code ? " · DOT {$item->dot_code}" : ''))
                    ->state(function () use ($record, $item) {
                        $line = $record->items->firstWhere('id', $item->id) ?? $item;

                        return MoneyMath::gt($line->landed_unit_cost, 0)
                            ? MoneyMath::idr($line->unit_price).' + landed '.MoneyMath::idr($line->landed_cost_alloc).' → '.MoneyMath::idr($line->landed_unit_cost).' / unit'
                            : MoneyMath::idr($line->unit_price).' / unit';
                    })
                    ->inlineLabel()
                    ->extraAttributes(['class' => 'kairos-num'])
            )->all())
            ->action(function (PurchaseOrder $record, $livewire) {
                self::receive($record);
                $record->load(['items.product', 'landedCosts', 'supplier', 'warehouse']);
                Notification::make()->title("{$record->number} received into stock")->success()->send();
                $livewire->dispatch('kairos:celebrate');
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('purchase_orders.void'))
            ->label('Cancel')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (PurchaseOrder $record) => in_array($record->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Ordered], true))
            ->requiresConfirmation()
            ->modalDescription(__('No stock moves. A cancelled PO cannot be received.'))
            ->action(fn (PurchaseOrder $record) => $record->update(['status' => PurchaseOrderStatus::Cancelled]));
    }

    /** Totals refresh → landed-cost allocation → stock + WAC → journal, in one transaction; event after commit. */
    public static function receive(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            self::recalculate($po);
            if (self::allocatesLandedCost($po)) {
                app(ImportLandedCostInterface::class)->allocateToPurchaseOrder($po);
            }
            app(StockLedgerInterface::class)->receivePurchaseOrder($po);
            app(JournalEngineInterface::class)->postFromPurchaseOrder($po->refresh());
        });

        PurchaseOrderReceived::dispatch($po);
    }

    /**
     * @param  iterable<array{qty?: mixed, unit_price?: mixed}>  $lines
     * @param  iterable<mixed>  $landedAmounts
     * @return array{subtotal: string, vat_amount: string, landed_cost_total: string, grand_total: string}
     */
    public static function totals(iterable $lines, iterable $landedAmounts, bool $isImport): array
    {
        $clean = [];
        foreach ($lines as $line) {
            $clean[] = ['qty' => (int) self::num($line['qty'] ?? 0), 'unit_price' => MoneyMath::round(self::num($line['unit_price'] ?? 0))];
        }
        $subtotal = MoneyMath::sum(array_map(fn ($l) => MoneyMath::mul($l['unit_price'], $l['qty']), $clean));
        $vat = $isImport || $clean === []
            ? MoneyMath::round(0)
            : app(TaxCalculatorInterface::class)->calculateInvoiceTotals($clean, TrxCode::Standard)['vat_amount'];
        $landed = MoneyMath::sum(collect($landedAmounts)->map(fn ($a) => self::num($a)));

        return [
            'subtotal' => $subtotal,
            'vat_amount' => $vat,
            'landed_cost_total' => $landed,
            'grand_total' => MoneyMath::add($subtotal, $vat, $landed),
        ];
    }

    public static function recalculate(PurchaseOrder $po): void
    {
        $po->load(['items', 'landedCosts']);
        foreach ($po->items as $item) {
            $item->update(['line_total' => MoneyMath::mul($item->unit_price, $item->qty)]);
        }
        $po->update(self::totals(
            $po->items->map(fn ($i) => ['qty' => $i->qty, 'unit_price' => $i->unit_price]),
            $po->landedCosts->pluck('amount'),
            (bool) $po->is_import,
        ));
    }

    private static function allocatesLandedCost(PurchaseOrder $po): bool
    {
        return app(ModuleRegistryInterface::class)->isEnabled('import_landed_cost') && $po->landedCosts()->exists();
    }

    private static function num(mixed $value): string
    {
        return is_numeric($value) ? (string) $value : '0';
    }
}
