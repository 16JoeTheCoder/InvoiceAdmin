<?php

namespace App\Filament\Resources\Quotations\Pages;

use App\Filament\Resources\Quotations\QuotationResource;
use App\Services\CommercialFlowService;
use App\Support\DocumentNumber;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateQuotation extends CreateRecord
{
    protected static string $resource = QuotationResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + [
            'number' => DocumentNumber::next('quotation', Carbon::parse($data['issue_date'] ?? now())),
            'status' => 'draft',
        ];
    }

    protected function afterCreate(): void
    {
        app(CommercialFlowService::class)->recalculate($this->record);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->record]);
    }
}
