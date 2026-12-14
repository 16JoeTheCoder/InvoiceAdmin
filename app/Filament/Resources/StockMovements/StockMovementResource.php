<?php

namespace App\Filament\Resources\StockMovements;

use App\Enums\StockMovementType;
use App\Filament\Pages\StockOpnamePage;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Support\Money;
use App\Models\StockMovement;
use App\Support\NavGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class StockMovementResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::INVENTORY;

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Stock movements';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['product', 'warehouse', 'batch', 'creator', 'reference']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Date')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->fontFamily(FontFamily::Mono)->searchable()
                    ->description(fn (StockMovement $record) => $record->product->name),
                TextColumn::make('warehouse.code')->label('Warehouse')->fontFamily(FontFamily::Mono),
                TextColumn::make('type')->badge(),
                TextColumn::make('qty_delta')
                    ->label('Qty')
                    ->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state) => $state < 0 ? 'danger' : 'success')
                    ->alignEnd()
                    ->sortable()
                    ->extraAttributes(['class' => 'kairos-num']),
                Money::column('unit_cost', 'Unit cost'),
                TextColumn::make('reference_id')
                    ->label('Reference')
                    ->state(fn (StockMovement $record) => self::referenceLabel($record))
                    ->placeholder(__('-')),
                TextColumn::make('batch.dot_code')->label('DOT')->fontFamily(FontFamily::Mono)->placeholder(__('-'))->toggleable(),
                TextColumn::make('note')->limit(40)->toggleable(),
                TextColumn::make('creator.name')->label('By')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options(StockMovementType::class)->multiple(),
                SelectFilter::make('warehouse_id')->label('Warehouse')->relationship('warehouse', 'name'),
            ])
            ->emptyStateHeading(__('No stock movements yet'))
            ->emptyStateDescription(__('Movements appear here when goods are received, invoiced, transferred or counted.'))
            ->emptyStateActions([
                Action::make('receiveFirst')->label('Raise a purchase order')->icon(Heroicon::OutlinedPlus)
                    ->url(fn () => PurchaseOrderResource::getUrl('create'))
                    ->visible(fn () => PurchaseOrderResource::canAccess()),
                Action::make('countFirst')->label('Start a stock opname')->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')
                    ->url(fn () => StockOpnamePage::getUrl())
                    ->visible(fn () => StockOpnamePage::canAccess()),
            ]);
    }

    private static function referenceLabel(StockMovement $record): ?string
    {
        $reference = $record->reference;
        if ($reference === null) {
            return null;
        }

        return $reference->getAttribute('number') ?? $reference->getAttribute('invoice_number') ?? class_basename($reference).' #'.$reference->getKey();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockMovements::route('/'),
        ];
    }
}
