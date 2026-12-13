<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use App\Support\DocumentNumber;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (Invoice::query()->where('invoice_number', $data['invoice_number'])->exists()) {
            $data['invoice_number'] = DocumentNumber::next('invoice', Carbon::parse($data['issue_date']));
        }

        return $data + ['status' => 'draft', 'created_by' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        app(InvoiceService::class)->recalculate($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
