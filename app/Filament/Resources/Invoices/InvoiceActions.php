<?php

namespace App\Filament\Resources\Invoices;

use App\Contracts\ModuleRegistryInterface;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\MoneyMath;
use App\Support\Pdf;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use InvalidArgumentException;
use Livewire\Component;

/** Invoice record actions shared by the list table and the view page. */
class InvoiceActions
{
    public const PDF_RELATIONS = ['customer', 'items.product', 'items.batch'];

    /** @return list<Action> */
    public static function all(): array
    {
        return [
            self::finalize(),
            self::recordPayment(),
            self::suratJalan(),
            self::printPack(),
            self::pdf(),
            self::kwitansi(),
            self::whatsapp(),
            self::duplicate(),
            self::void(),
        ];
    }

    public static function finalize(): Action
    {
        return Action::make('finalize')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('invoices.edit'))
            ->label('Finalize & deduct stock')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('primary')
            ->visible(fn (Invoice $record) => $record->status === InvoiceStatus::Draft)
            ->requiresConfirmation()
            ->modalHeading(fn (Invoice $record) => "Finalize {$record->invoice_number}?")
            ->modalDescription(__('Stock is deducted from the invoice warehouse, the sale is posted and the invoice becomes read-only.'))
            ->modalSubmitActionLabel(__('Finalize'))
            ->schema([
                Toggle::make('allow_negative')
                    ->label('Allow negative stock')
                    ->helperText(__('Ship before the goods are booked in. Super Admin only.'))
                    ->visible(fn () => self::userHasRole('Super Admin')),
                Toggle::make('override_credit_limit')
                    ->label('Override credit limit')
                    ->visible(fn () => (bool) auth()->user()?->can('accounting.edit')),
            ])
            ->action(function (array $data, Invoice $record, Component $livewire) {
                try {
                    app(InvoiceService::class)->finalize(
                        $record,
                        allowNegative: ($data['allow_negative'] ?? false) && self::userHasRole('Super Admin'),
                        overrideCreditLimit: ($data['override_credit_limit'] ?? false) && auth()->user()?->can('accounting.edit'),
                    );
                } catch (DomainException $e) {
                    Notification::make()->title('Invoice not finalized')->body($e->getMessage())->danger()->persistent()->send();

                    return;
                }

                Notification::make()->title("{$record->invoice_number} finalized")->body('Stock deducted, receivable of '.MoneyMath::idr($record->grand_total).' opened.')->success()->send();
                $livewire->dispatch('kairos:celebrate');
            });
    }

    public static function recordPayment(): Action
    {
        return Action::make('recordPayment')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('payments.create'))
            ->label('Record payment')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->visible(fn (Invoice $record) => in_array($record->status, InvoiceStatus::open(), true))
            ->slideOver()
            ->extraModalWindowAttributes(['data-gsap' => 'drawer'])
            ->modalHeading(fn (Invoice $record) => "Payment for {$record->invoice_number}")
            ->modalDescription(fn (Invoice $record) => 'Balance due '.MoneyMath::idr($record->balanceDue()))
            ->fillForm(fn (Invoice $record) => [
                'amount' => $record->balanceDue(),
                'payment_date' => today()->toDateString(),
                'method' => 'bank_transfer',
            ])
            ->schema(self::paymentFields())
            ->action(function (array $data, Invoice $record, Component $livewire) {
                try {
                    app(InvoiceService::class)->recordPayment($record, (string) $data['amount'], $data['payment_date'], $data['method'], $data['bank_ref'] ?? null);
                } catch (DomainException|InvalidArgumentException $e) {
                    Notification::make()->title('Payment not recorded')->body($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()
                    ->title(MoneyMath::idr($data['amount']).' recorded')
                    ->body($record->status === InvoiceStatus::Paid ? "{$record->invoice_number} is fully paid." : 'Remaining '.MoneyMath::idr($record->balanceDue()).'.')
                    ->success()->send();
                if ($record->status === InvoiceStatus::Paid) {
                    $livewire->dispatch('kairos:celebrate');
                }
            });
    }

    /** @return list<Field> */
    public static function paymentFields(): array
    {
        return [
            TextInput::make('amount')->numeric()->minValue(0.01)->required()->prefix('Rp'),
            DatePicker::make('payment_date')->label('Payment date')->required()->maxDate(today()),
            Select::make('method')
                ->options(['bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'giro' => 'Giro / cheque', 'other' => 'Other'])
                ->required()->native(false),
            TextInput::make('bank_ref')->label('Bank reference')->maxLength(255),
        ];
    }

    public static function suratJalan(): Action
    {
        return Action::make('suratJalan')
                ->authorize(fn (): bool => (bool) (auth()->user()?->can('invoices.edit') || auth()->user()?->can('stock.edit')))
            ->label('Generate Surat Jalan')
            ->icon(Heroicon::OutlinedTruck)
            ->visible(fn (Invoice $record) => $record->isFinalized()
                && $record->status !== InvoiceStatus::Void
                && app(ModuleRegistryInterface::class)->isEnabled('surat_jalan'))
            ->fillForm(['delivery_date' => today()->toDateString()])
            ->schema([
                DatePicker::make('delivery_date')->label('Delivery date')->required(),
                TextInput::make('driver_name')->label('Driver'),
                TextInput::make('vehicle_plate')->label('Vehicle plate'),
                Textarea::make('notes')->rows(2),
            ])
            ->modalSubmitActionLabel(__('Create & print'))
            ->action(function (array $data, Invoice $record) {
                try {
                    $note = app(InvoiceService::class)->createDeliveryNote($record, $data);
                } catch (DomainException $e) {
                    Notification::make()->title('Surat Jalan not created')->body($e->getMessage())->danger()->send();

                    return null;
                }
                Notification::make()->title("Surat Jalan {$note->number} created")->success()->send();

                return Pdf::download('pdf.surat-jalan', [
                    'note' => $note->load(['invoice.customer', 'invoice.items.product', 'invoice.items.batch']),
                ], Pdf::filename($note->number, 'SuratJalan'));
            });
    }

    /** One A4 PDF: invoice, copy, surat jalan + copy. */
    public static function printPack(): Action
    {
        return Action::make('printPack')
            ->label('Print pack (one PDF)')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->url(fn (Invoice $record) => route('kairos.invoices.print', $record))
            ->openUrlInNewTab();
    }

    public static function pdf(): Action
    {
        return Action::make('pdf')
            ->label('Invoice PDF')
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->action(function (Invoice $record) {
                $bytes = app(\App\Services\DocumentRenderer::class)->invoicePack($record, ['invoice']);

                return response()->streamDownload(fn () => print ($bytes), Pdf::filename($record->invoice_number, 'Invoice'), ['Content-Type' => 'application/pdf']);
            });
    }

    public static function kwitansi(): Action
    {
        return Action::make('kwitansi')
            ->label('Kwitansi PDF')
            ->icon(Heroicon::OutlinedReceiptPercent)
            ->visible(fn (Invoice $record) => MoneyMath::gt($record->paid_amount, 0))
            ->action(fn (Invoice $record) => Pdf::download(
                'pdf.kwitansi',
                ['invoice' => $record->load('customer'), 'payment' => null, 'amount' => (string) $record->paid_amount],
                Pdf::filename($record->invoice_number, 'Kwitansi'),
            ));
    }

    public static function whatsapp(): Action
    {
        return Action::make('whatsapp')
            ->label('Share via WhatsApp')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->visible(fn (Invoice $record) => $record->isFinalized() && $record->status !== InvoiceStatus::Void)
            ->url(fn (Invoice $record) => app(InvoiceService::class)->whatsappUrl($record), shouldOpenInNewTab: true);
    }

    public static function duplicate(): Action
    {
        return Action::make('duplicate')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('invoices.create'))
            ->label('Duplicate')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->requiresConfirmation()
            ->modalDescription(__('Creates a new draft dated today with the same lines.'))
            ->action(function (Invoice $record, Component $livewire) {
                $copy = app(InvoiceService::class)->duplicate($record);
                Notification::make()->title("Draft {$copy->invoice_number} created")->success()->send();
                $livewire->redirect(InvoiceResource::getUrl('edit', ['record' => $copy]));
            });
    }

    public static function void(): Action
    {
        return Action::make('void')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('invoices.void'))
            ->label('Void')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('danger')
            ->visible(fn (Invoice $record) => $record->status !== InvoiceStatus::Void && MoneyMath::isZero($record->paid_amount))
            ->requiresConfirmation()
            ->modalHeading(fn (Invoice $record) => "Void {$record->invoice_number}?")
            ->modalDescription(__('Finalized stock is returned to the warehouse and the posting is reversed. This cannot be undone.'))
            ->schema([Textarea::make('reason')->required()->rows(2)])
            ->action(function (array $data, Invoice $record) {
                try {
                    app(InvoiceService::class)->void($record, $data['reason']);
                } catch (DomainException $e) {
                    Notification::make()->title('Invoice not voided')->body($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title("{$record->invoice_number} voided")->success()->send();
            });
    }

    private static function userHasRole(string ...$roles): bool
    {
        $user = auth()->user();

        return $user !== null && method_exists($user, 'hasAnyRole') && $user->hasAnyRole($roles);
    }
}
