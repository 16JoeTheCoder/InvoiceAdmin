<?php

namespace App\Filament\Resources\CreditNotes;

use App\Models\CreditNote;
use App\Services\CommercialFlowService;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Throwable;

final class CreditNoteActions
{
    public static function post(): Action
    {
        return Action::make('post')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('invoices.void'))
            ->label('Post credit note')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('primary')
            ->visible(fn (CreditNote $record) => $record->status === 'draft')
            ->requiresConfirmation()
            ->modalDescription(__('Restocks the returned goods, posts the reversal journal and credits the invoice balance. This cannot be edited afterwards.'))
            ->action(function (CreditNote $record, Action $action) {
                try {
                    $cn = app(CommercialFlowService::class)->postCreditNote($record);
                } catch (ValidationException $e) {
                    Notification::make()->title('Credit note not posted')->body(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                } catch (Throwable $e) {
                    Notification::make()->title('Credit note not posted')->body($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title("{$cn->number} posted")->body('Invoice balance reduced and stock returned.')->success()->send();
                $action->redirect(CreditNoteResource::getUrl('index'));
            });
    }

    public static function pdf(): Action
    {
        return Action::make('pdf')
            ->label('PDF (Nota Retur)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(fn (CreditNote $record) => Pdf::download(
                'pdf.credit-note',
                ['creditNote' => $record->load(['items.product', 'customer', 'invoice'])],
                Pdf::filename($record->number, 'NotaRetur'),
            ));
    }
}
