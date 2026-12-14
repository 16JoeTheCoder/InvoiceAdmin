<?php

namespace App\Filament\Resources\PriceLists\Tables;

use App\Filament\Resources\PriceLists\PriceListActions;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class PriceListsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['items', 'customers']))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('name')->label('Tier')->searchable(),
                TextColumn::make('default_discount_pct')->label('Default discount')->suffix('%')->alignEnd()
                    ->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('items_count')->label('Products')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('customers_count')->label('Customers')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                IconColumn::make('active')->boolean(),
            ])
            ->recordActions([
                ActionGroup::make([EditAction::make(), PriceListActions::fill(), PriceListActions::pdf()]),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No price lists yet</span>'))
            ->emptyStateDescription(__('Create OEM, Distributor, Gold Dealer and Retail tiers, then assign them to customers.'))
            ->emptyStateActions([CreateAction::make()->label('Create first price list')]);
    }
}
