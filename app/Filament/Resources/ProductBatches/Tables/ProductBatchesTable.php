<?php

namespace App\Filament\Resources\ProductBatches\Tables;

use App\Filament\Resources\ProductBatches\ProductBatchResource;
use App\Models\Product;
use App\Models\ProductBatch;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductBatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'warehouse']))
            ->defaultSort('mfg_date')
            ->extraAttributes(['data-gsap' => 'flip-grid'])
            ->columns([
                TextColumn::make('product.sku')
                    ->label('SKU')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable(),
                TextColumn::make('product.name')
                    ->label('Product')
                    ->searchable()
                    ->description(fn (ProductBatch $record) => $record->product?->tire_size),
                TextColumn::make('warehouse.name')
                    ->label('Warehouse')
                    ->sortable(),
                TextColumn::make('dot_code')
                    ->label('DOT')
                    ->fontFamily(FontFamily::Mono)
                    ->searchable()
                    ->placeholder(__('—')),
                TextColumn::make('mfg_week')
                    ->label('Mfg week')
                    ->state(fn (ProductBatch $record) => $record->mfg_week && $record->mfg_year
                        ? sprintf('W%02d / %d', $record->mfg_week, $record->mfg_year)
                        : null)
                    ->placeholder(__('—'))
                    ->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('age')
                    ->label('Age')
                    ->state(fn (ProductBatch $record) => ProductBatchResource::ageMonths($record->mfg_date))
                    ->formatStateUsing(fn (?int $state) => $state === null ? '—' : $state.' mo')
                    ->badge()
                    ->color(fn (?int $state) => ProductBatchResource::ageColor($state))
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('mfg_date', $direction === 'asc' ? 'desc' : 'asc')),
                TextColumn::make('qty_on_hand')
                    ->label('Qty')
                    ->numeric()
                    ->alignEnd()
                    ->sortable()
                    ->extraAttributes(['class' => 'kairos-num']),
            ])
            ->filters([
                SelectFilter::make('aging')
                    ->label('Aging bucket')
                    ->options([
                        'fresh' => 'Under 18 months',
                        'warning' => '18–24 months',
                        'danger' => '24 months and older',
                        'undated' => 'No DOT date',
                    ])
                    ->query(function (Builder $query, array $data) {
                        $warn = now()->subMonths(ProductBatchResource::AGE_WARNING)->toDateString();
                        $danger = now()->subMonths(ProductBatchResource::AGE_DANGER)->toDateString();

                        return match ($data['value'] ?? null) {
                            'fresh' => $query->whereDate('mfg_date', '>', $warn),
                            'warning' => $query->whereDate('mfg_date', '<=', $warn)->whereDate('mfg_date', '>', $danger),
                            'danger' => $query->whereDate('mfg_date', '<=', $danger),
                            'undated' => $query->whereNull('mfg_date'),
                            default => $query,
                        };
                    }),
                SelectFilter::make('warehouse_id')
                    ->label('Warehouse')
                    ->relationship('warehouse', 'name'),
                SelectFilter::make('brand')
                    ->label('Brand')
                    ->options(fn () => Product::query()->whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand', 'brand')->all())
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null)
                        ? $query->whereHas('product', fn (Builder $p) => $p->where('brand', $data['value']))
                        : $query),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->emptyStateHeading(__('No DOT batches yet'))
            ->emptyStateDescription(__('Batches are created when a purchase order line with a DOT code is received.'))
            ->emptyStateActions([
                Action::make('purchaseOrders')
                    ->label('Receive a purchase order')
                    ->icon(Heroicon::OutlinedTruck)
                    ->url(fn () => class_exists($resource = 'App\\Filament\\Resources\\PurchaseOrders\\PurchaseOrderResource')
                        ? $resource::getUrl('index')
                        : null)
                    ->visible(fn () => class_exists('App\\Filament\\Resources\\PurchaseOrders\\PurchaseOrderResource')),
            ]);
    }
}
