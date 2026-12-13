<?php

namespace App\Filament\Resources\ProductBatches\Pages;

use App\Filament\Resources\ProductBatches\ProductBatchResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProductBatches extends ListRecords
{
    protected static string $resource = ProductBatchResource::class;

    public function getTabs(): array
    {
        return [
            'in_stock' => Tab::make('In stock')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('qty_on_hand', '>', 0)),
            'aging' => Tab::make('Aging (18 mo+)')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('qty_on_hand', '>', 0)
                    ->whereDate('mfg_date', '<=', now()->subMonths(ProductBatchResource::AGE_WARNING))),
            'all' => Tab::make('All'),
        ];
    }
}
