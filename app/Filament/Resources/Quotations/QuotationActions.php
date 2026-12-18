<?php

namespace App\Filament\Resources\Quotations;

use App\Filament\Resources\SalesOrders\SalesOrderActions;
use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Models\Quotation;
use App\Services\CommercialFlowService;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

final class QuotationActions
{
    private const OPEN = ['draft', 'sent', 'accepted'];

    /** @return list<Action> */
    public static function all(): array
    {
        return [self::send(), self::convertToSalesOrder(), self::convertToInvoice(), self::pdf(), self::whatsApp()];
    }

    public static function send(): Action
    {
        return Action::make('send')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('quotations.edit'))
            ->label('Mark as sent')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (Quotation $record) => $record->status === 'draft')
            ->action(function (Quotation $record) {
                $record->update(['status' => 'sent']);
                Notification::make()->title("{$record->number} marked as sent")->success()->send();
            });
    }

    public static function convertToSalesOrder(): Action
    {
        return Action::make('convertToSalesOrder')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('quotations.create'))
            ->label('Convert to sales order')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->visible(fn (Quotation $record) => in_array($record->status, self::OPEN, true))
            ->requiresConfirmation()
            ->modalDescription(__('Copies every line into a new open sales order and marks this quotation converted.'))
            ->action(function (Quotation $record, Action $action) {
                try {
                    $so = app(CommercialFlowService::class)->convertQuotationToSalesOrder($record);
                } catch (ValidationException $e) {
                    Notification::make()->title('Conversion stopped')->body(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }
                Notification::make()->title("Sales order {$so->number} created")->success()->send();
                $action->redirect(SalesOrderResource::getUrl('edit', ['record' => $so]));
            });
    }

    public static function convertToInvoice(): Action
    {
        return Action::make('convertToInvoice')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('invoices.create'))
            ->label('Convert to invoice')
            ->icon(Heroicon::OutlinedDocumentCurrencyDollar)
            ->visible(fn (Quotation $record) => in_array($record->status, self::OPEN, true))
            ->schema([SalesOrderActions::modeField()])
            ->modalDescription(__('Creates a sales order and an invoice from this quotation in one step.'))
            ->modalSubmitActionLabel(__('Convert'))
            ->action(function (Quotation $record, array $data, $livewire) {
                try {
                    $so = app(CommercialFlowService::class)->convertQuotationToSalesOrder($record);
                } catch (ValidationException $e) {
                    Notification::make()->title('Conversion stopped')->body(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }
                SalesOrderActions::invoice($so, $data['mode'] === 'finalize', $livewire);
            });
    }

    public static function pdf(): Action
    {
        return Action::make('pdf')
            ->label('PDF (Penawaran)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(fn (Quotation $record) => Pdf::download(
                'pdf.quotation',
                ['doc' => $record->load(['items.product', 'customer', 'salesRep'])],
                Pdf::filename($record->number, 'Penawaran'),
            ));
    }

    public static function whatsApp(): Action
    {
        return Action::make('whatsapp')
            ->label('Share on WhatsApp')
            ->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->visible(fn (Quotation $record) => filled($record->loadMissing('customer')->customer->phone))
            ->url(fn (Quotation $record) => app(CommercialFlowService::class)->whatsAppUrl($record), shouldOpenInNewTab: true);
    }
}
