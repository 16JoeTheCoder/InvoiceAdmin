<?php

namespace App\Filament\Resources\StockTransfers\Tables;

use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\StockTransfer;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockTransfersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fromWarehouse', 'toWarehouse'])->withSum('items', 'qty'))
            ->defaultSort('transfer_date', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('transfer_date')
                    ->label('Date')
                    ->date('d M Y')
                    ->sortable(),
                TextColumn::make('fromWarehouse.name')
                    ->label('From'),
                TextColumn::make('toWarehouse.name')
                    ->label('To'),
                TextColumn::make('items_sum_qty')
                    ->label('Units')
                    ->numeric()
                    ->alignEnd()
                    ->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => StockTransferResource::statusLabel($state))
                    ->color(fn (?string $state) => StockTransferResource::statusColor($state)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(StockTransferResource::STATUSES)->map(fn (array $s) => $s[0])->all()),
                SelectFilter::make('from_warehouse_id')
                    ->label('From warehouse')
                    ->relationship('fromWarehouse', 'name'),
                SelectFilter::make('to_warehouse_id')
                    ->label('To warehouse')
                    ->relationship('toWarehouse', 'name'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make(StockTransferResource::lifecycleActions()),
            ])
            ->recordUrl(fn (StockTransfer $record) => StockTransferResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('No stock transfers yet'))
            ->emptyStateDescription(__('Move tires between warehouses with a transfer slip that tracks stock in transit.'))
            ->emptyStateActions([
                CreateAction::make()->label('Create first transfer'),
            ]);
    }
}
