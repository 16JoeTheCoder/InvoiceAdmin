<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceActions;
use App\Filament\Resources\Invoices\InvoiceResource;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Database\Eloquent\Model;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            InvoiceActions::finalize(),
            InvoiceActions::recordPayment(),
            InvoiceActions::printPack(),
            EditAction::make(),
            ActionGroup::make([
                InvoiceActions::suratJalan(),
                InvoiceActions::pdf(),
                InvoiceActions::kwitansi(),
                InvoiceActions::whatsapp(),
                InvoiceActions::duplicate(),
                InvoiceActions::void(),
            ]),
        ];
    }

    protected function resolveRecord(int|string $key): Model
    {
        return parent::resolveRecord($key)->load(['customer', 'warehouse', 'salesRep', 'items.product', 'items.batch']);
    }
}
