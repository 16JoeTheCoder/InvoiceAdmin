<?php

namespace App\Filament\Resources\SalesOrders;

use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Services\CommercialFlowService;
use App\Services\InvoiceService;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Throwable;

final class SalesOrderActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::convertToInvoice(), self::pdf(), self::whatsApp(), self::cancel()];
    }

    public static function modeField(): Radio
    {
        return Radio::make('mode')
            ->label('Invoice status')
            ->options([
                'draft' => 'Keep as draft (review before finalizing)',
                'finalize' => 'Finalize now (deduct stock, post journal)',
            ])
            ->default('draft')
            ->required();
    }

    public static function convertToInvoice(): Action
    {
        return Action::make('convertToInvoice')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('invoices.create'))
            ->label('Convert to invoice')
            ->icon(Heroicon::OutlinedDocumentCurrencyDollar)
            ->visible(fn (SalesOrder $record) => $record->status === 'open')
            ->schema([self::modeField()])
            ->modalSubmitActionLabel(__('Convert'))
            ->action(fn (SalesOrder $record, array $data, $livewire) => self::invoice($record, $data['mode'] === 'finalize', $livewire));
    }

    /** Draft invoice from the order, then an optional finalize through S3's InvoiceService. */
    public static function invoice(SalesOrder $so, bool $finalize, ?Component $livewire = null): ?Invoice
    {
        try {
            $invoice = app(CommercialFlowService::class)->convertSalesOrderToInvoice($so);
        } catch (ValidationException $e) {
            Notification::make()->title('Conversion stopped')->body(collect($e->errors())->flatten()->first())->danger()->send();

            return null;
        }

        $notification = Notification::make()->title("Draft invoice {$invoice->invoice_number} created")->success();
        if ($finalize && class_exists(InvoiceService::class)) {
            try {
                $invoice = app(InvoiceService::class)->finalize($invoice);
                $notification->title("Invoice {$invoice->invoice_number} finalized");
                $livewire?->dispatch('kairos:celebrate');
            } catch (Throwable $e) {
                $notification->title("Draft invoice {$invoice->invoice_number} created, but finalize stopped")
                    ->body($e->getMessage().' Fix it on the invoice, then finalize there.')
                    ->warning();
            }
        }

        $invoiceResource = 'App\\Filament\\Resources\\Invoices\\InvoiceResource';
        if (class_exists($invoiceResource)) {
            $notification->actions([Action::make('open')->label('Open invoice')->url($invoiceResource::getUrl('edit', ['record' => $invoice]))]);
        }
        $notification->send();

        return $invoice;
    }

    public static function pdf(): Action
    {
        return Action::make('pdf')
            ->label('PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(fn (SalesOrder $record) => Pdf::download(
                'pdf.quotation',
                ['doc' => $record->load(['items.product', 'customer', 'salesRep'])],
                Pdf::filename($record->number, 'SalesOrder'),
            ));
    }

    public static function whatsApp(): Action
    {
        return Action::make('whatsapp')
            ->label('Share on WhatsApp')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->visible(fn (SalesOrder $record) => filled($record->loadMissing('customer')->customer->phone))
            ->url(fn (SalesOrder $record) => app(CommercialFlowService::class)->whatsAppUrl($record), shouldOpenInNewTab: true);
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('quotations.void'))
            ->label('Cancel order')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (SalesOrder $record) => $record->status === 'open')
            ->requiresConfirmation()
            ->action(function (SalesOrder $record) {
                $record->update(['status' => 'cancelled']);
                Notification::make()->title("{$record->number} cancelled")->success()->send();
            });
    }
}
