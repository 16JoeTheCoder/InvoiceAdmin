<?php

namespace App\Filament\Resources\Suppliers\Tables;

use App\Filament\Resources\Suppliers\SupplierResource;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class SuppliersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('purchaseOrders'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->fontFamily(FontFamily::Mono)->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('country')->sortable(),
                TextColumn::make('npwp_16')->label('NPWP')->fontFamily(FontFamily::Mono)->searchable()->placeholder(__('-'))->toggleable(),
                TextColumn::make('email')->label('Email address')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('phone')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('currency'),
                TextColumn::make('payment_terms_days')->label('Terms')->suffix(' d')->alignEnd()->sortable()->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('purchase_orders_count')->label('POs')->alignEnd()->sortable()->extraAttributes(['class' => 'kairos-num']),
                IconColumn::make('active')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('active')->default(true),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No suppliers yet</span>'))
            ->emptyStateDescription(__('Add Kumho and your local vendors before raising a purchase order.'))
            ->emptyStateActions([
                Action::make('createFirst')->label('Create first supplier')->url(fn () => SupplierResource::getUrl('create'))->icon(Heroicon::OutlinedPlus),
            ]);
    }
}
