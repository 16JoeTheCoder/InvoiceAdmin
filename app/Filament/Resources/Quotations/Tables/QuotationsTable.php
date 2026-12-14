<?php

namespace App\Filament\Resources\Quotations\Tables;

use App\Filament\Resources\Quotations\QuotationActions;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Filament\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class QuotationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'salesRep']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('customer.name')->label('Customer')->searchable(),
                TextColumn::make('salesRep.name')->label('Sales rep')->toggleable(),
                TextColumn::make('issue_date')->label('Date')->date('d M Y')->sortable(),
                TextColumn::make('valid_until')->label('Valid until')->date('d M Y')->sortable()
                    ->color(fn ($record) => $record->valid_until?->isPast() && in_array($record->status, ['draft', 'sent'], true) ? 'danger' : null),
                TextColumn::make('status')->badge()->color(fn (string $state) => QuotationResource::STATUS_COLORS[$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                Money::column('grand_total', 'Total'),
            ])
            ->filters([
                SelectFilter::make('status')->options(array_combine(
                    array_keys(QuotationResource::STATUS_COLORS),
                    array_map('ucfirst', array_keys(QuotationResource::STATUS_COLORS)),
                )),
            ])
            ->recordActions([
                ActionGroup::make([EditAction::make(), ...QuotationActions::all()]),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No quotations yet</span>'))
            ->emptyStateDescription(__('Send a Penawaran Harga, then convert it to a sales order and invoice in one click each.'))
            ->emptyStateActions([CreateAction::make()->label('Create first quotation')]);
    }
}
