<?php

namespace App\Filament\Resources\SalesOrders\Pages;

use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Services\CommercialFlowService;
use App\Support\DocumentNumber;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateSalesOrder extends CreateRecord
{
    protected static string $resource = SalesOrderResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + [
            'number' => DocumentNumber::next('sales_order', Carbon::parse($data['order_date'] ?? now())),
            'status' => 'open',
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
