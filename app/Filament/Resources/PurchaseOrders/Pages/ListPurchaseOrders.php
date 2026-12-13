<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListPurchaseOrders extends ListRecords
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('All'),
            'open' => Tab::make('Awaiting goods')->modifyQueryUsing(fn ($q) => $q->whereIn('status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Ordered])),
            'received' => Tab::make('Received')->modifyQueryUsing(fn ($q) => $q->where('status', PurchaseOrderStatus::Received)),
        ];
    }
}
