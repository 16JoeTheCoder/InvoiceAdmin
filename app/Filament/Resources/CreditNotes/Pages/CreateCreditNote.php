<?php

namespace App\Filament\Resources\CreditNotes\Pages;

use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Models\Invoice;
use App\Services\CommercialFlowService;
use App\Support\DocumentNumber;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateCreditNote extends CreateRecord
{
    protected static string $resource = CreditNoteResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $invoice = Invoice::findOrFail($data['invoice_id']);

        return [
            ...$data,
            'number' => DocumentNumber::next('credit_note', Carbon::parse($data['issue_date'] ?? now())),
            'customer_id' => $invoice->customer_id,
            'warehouse_id' => $invoice->warehouse_id,
            'status' => 'draft',
        ];
    }

    protected function afterCreate(): void
    {
        app(CommercialFlowService::class)->refreshCreditNoteTotals($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
