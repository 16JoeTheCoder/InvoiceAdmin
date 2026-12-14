<?php

namespace App\Filament\Resources\Products\Tables;

use App\Contracts\CustomFieldRendererInterface;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Support\Money;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('stockLevels.warehouse')
                ->withSum('stockLevels as stock_total', 'qty_on_hand'))
            ->defaultSort('sku')
            ->columns([
                TextColumn::make('sku')->label('SKU')->fontFamily(FontFamily::Mono)->searchable()->sortable()->copyable(),
                TextColumn::make('name')->searchable()->sortable()->wrap(),
                TextColumn::make('brand')->sortable()->toggleable(),
                TextColumn::make('tire_size')->label('Size')->searchable()->sortable(),
                TextColumn::make('load_speed_index')->label('LI/SI')->toggleable(isToggledHiddenByDefault: true),
                Money::column('sell_price_b2b', 'B2B'),
                Money::column('sell_price_b2c', 'B2C'),
                Money::column('buy_price_wac', 'WAC')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('stock_total')
                    ->label('Stock')
                    ->badge()
                    ->state(fn (Product $record) => (int) $record->stock_total)
                    ->color(fn (Product $record) => (int) $record->stock_total <= $record->min_stock_alert ? 'danger' : 'success')
                    ->tooltip(fn (Product $record) => $record->stockLevels->map(fn ($l) => "{$l->warehouse->code}: {$l->qty_on_hand}")->join(' · ') ?: null)
                    ->alignEnd()
                    ->sortable()
                    ->extraAttributes(['class' => 'kairos-num']),
                ...app(CustomFieldRendererInterface::class)->getTableColumnsForEntity('product'),
            ])
            ->filters([
                SelectFilter::make('brand')->options(fn () => ProductForm::brandOptions()),
                SelectFilter::make('product_category_id')->label('Category')->relationship('category', 'name'),
                Filter::make('low_stock')
                    ->label('Low stock only')
                    ->query(fn (Builder $query) => $query->whereRaw(
                        '(select coalesce(sum(qty_on_hand), 0) from stock_levels where stock_levels.product_id = products.id) <= products.min_stock_alert'
                    )),
                TernaryFilter::make('active')->default(true),
            ])
            ->recordActions([
                ViewAction::make('quickView')->label('Quick view')->icon(Heroicon::OutlinedEye)->slideOver()->url(null),
                ViewAction::make(),
                EditAction::make(),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No products in the catalog yet</span>'))
            ->emptyStateDescription(__('Add your first SKU, or import a spreadsheet of the Kumho range.'))
            ->emptyStateIcon(Heroicon::OutlinedCube)
            ->emptyStateActions([
                Action::make('createFirst')->label('Create first product')->url(fn () => ProductResource::getUrl('create'))->icon(Heroicon::OutlinedPlus),
            ]);
    }
}
