<?php

namespace App\Filament\Resources\SalesOrders\Tables;

use App\Filament\Resources\SalesOrders\SalesOrderActions;
use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Filament\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class SalesOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'salesRep', 'quotation']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('quotation.number')->label('From quotation')->fontFamily('mono')->toggleable(),
                TextColumn::make('customer.name')->label('Customer')->searchable(),
                TextColumn::make('salesRep.name')->label('Sales rep')->toggleable(),
                TextColumn::make('order_date')->label('Date')->date('d M Y')->sortable(),
                TextColumn::make('status')->badge()->color(fn (string $state) => SalesOrderResource::STATUS_COLORS[$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                Money::column('grand_total', 'Total'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['open' => 'Open', 'invoiced' => 'Invoiced', 'cancelled' => 'Cancelled']),
            ])
            ->recordActions([
                ActionGroup::make([EditAction::make(), ...SalesOrderActions::all()]),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No sales orders yet</span>'))
            ->emptyStateDescription(__('Convert an accepted quotation, or enter an order directly.'))
            ->emptyStateActions([CreateAction::make()->label('Create first sales order')]);
    }
}
