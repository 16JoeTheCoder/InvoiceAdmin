<?php

namespace App\Filament\Resources\PurchaseOrders\Tables;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderActions;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class PurchaseOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['supplier', 'warehouse']))
            ->defaultSort('order_date', 'desc')
            ->columns([
                TextColumn::make('number')->fontFamily(FontFamily::Mono)->searchable()->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable()->sortable(),
                TextColumn::make('warehouse.code')->label('Warehouse')->fontFamily(FontFamily::Mono)->toggleable(),
                TextColumn::make('status')->badge()->sortable(),
                IconColumn::make('is_import')->label('Import')->boolean()->toggleable(),
                TextColumn::make('order_date')->date('d M Y')->sortable(),
                TextColumn::make('expected_date')->date('d M Y')->sortable()->placeholder(__('-'))->toggleable(),
                Money::column('grand_total', 'Total'),
                TextColumn::make('received_at')->dateTime('d M Y')->placeholder(__('-'))->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(PurchaseOrderStatus::class),
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->searchable()->preload(),
                TernaryFilter::make('is_import')->label('Import'),
            ])
            ->recordActions([
                ViewAction::make('quickView')->label('Quick view')->icon(Heroicon::OutlinedEye)->slideOver()->url(null),
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make([
                    PurchaseOrderActions::markOrdered(),
                    PurchaseOrderActions::receiveGoods(),
                    PurchaseOrderActions::cancel(),
                ]),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No purchase orders yet</span>'))
            ->emptyStateDescription(__('Raise a PO to Kumho or a local vendor; receiving it puts stock on the shelf and updates cost.'))
            ->emptyStateActions([
                Action::make('createFirst')->label('Create first purchase order')->url(fn () => PurchaseOrderResource::getUrl('create'))->icon(Heroicon::OutlinedPlus),
            ]);
    }
}
