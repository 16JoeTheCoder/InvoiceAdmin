<?php

namespace App\Filament\Resources\SalesOrders\Pages;

use App\Filament\Resources\SalesOrders\SalesOrderActions;
use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Services\CommercialFlowService;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\EditRecord;

class EditSalesOrder extends EditRecord
{
    protected static string $resource = SalesOrderResource::class;

    public function getSubheading(): ?string
    {
        return $this->record->number.' · '.ucfirst($this->record->status);
    }

    protected function getHeaderActions(): array
    {
        return [
            SalesOrderActions::convertToInvoice()->button(),
            ActionGroup::make([
                SalesOrderActions::pdf(),
                SalesOrderActions::whatsApp(),
                SalesOrderActions::cancel(),
            ])->label('More')->button(),
        ];
    }

    protected function afterSave(): void
    {
        app(CommercialFlowService::class)->recalculate($this->record);
    }
}
