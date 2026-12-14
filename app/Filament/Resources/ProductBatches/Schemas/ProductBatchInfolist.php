<?php

namespace App\Filament\Resources\ProductBatches\Schemas;

use App\Filament\Resources\ProductBatches\ProductBatchResource;
use App\Models\ProductBatch;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class ProductBatchInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextEntry::make('product.sku')->label('SKU')->fontFamily(FontFamily::Mono),
                TextEntry::make('product.name')->label('Product'),
                TextEntry::make('warehouse.name')->label('Warehouse'),
                TextEntry::make('dot_code')->label('DOT code')->fontFamily(FontFamily::Mono)->placeholder(__('—')),
                TextEntry::make('mfg_date')->label('Manufactured')->date('d M Y')->placeholder(__('Unknown')),
                TextEntry::make('age')
                    ->label('Age')
                    ->state(fn (ProductBatch $record) => ProductBatchResource::ageMonths($record->mfg_date))
                    ->formatStateUsing(fn (?int $state) => $state === null ? '—' : $state.' mo')
                    ->badge()
                    ->color(fn (?int $state) => ProductBatchResource::ageColor($state)),
                TextEntry::make('qty_on_hand')->label('Qty on hand')->numeric()->extraAttributes(['class' => 'kairos-num']),
            ]);
    }
}
