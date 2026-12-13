<?php

namespace App\Filament\Resources\CreditNotes\Pages;

use App\Filament\Resources\CreditNotes\CreditNoteActions;
use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Services\CommercialFlowService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCreditNote extends EditRecord
{
    protected static string $resource = CreditNoteResource::class;

    public function getSubheading(): ?string
    {
        return $this->record->number.' · Draft';
    }

    protected function getHeaderActions(): array
    {
        return [CreditNoteActions::post(), CreditNoteActions::pdf(), DeleteAction::make()];
    }

    protected function afterSave(): void
    {
        app(CommercialFlowService::class)->refreshCreditNoteTotals($this->record);
    }
}
