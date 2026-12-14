<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Filament\Support\Money;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;

class PurchaseOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Purchase order')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('number')->fontFamily(FontFamily::Mono)->copyable(),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('supplier.name')->label('Supplier'),
                        TextEntry::make('warehouse.name')->label('Receive into'),
                        TextEntry::make('order_date')->date('d M Y'),
                        TextEntry::make('expected_date')->date('d M Y')->placeholder(__('-')),
                        TextEntry::make('received_at')->dateTime('d M Y H:i')->placeholder(__('Not received')),
                        IconEntry::make('is_import')->label('Import')->boolean(),
                        TextEntry::make('notes')->placeholder(__('-'))->columnSpanFull(),
                    ]),
                Section::make('Lines')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('items')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('SKU'),
                                TableColumn::make('Product'),
                                TableColumn::make('DOT'),
                                TableColumn::make('Qty')->alignEnd(),
                                TableColumn::make('Received')->alignEnd(),
                                TableColumn::make('Unit price')->alignEnd(),
                                TableColumn::make('Landed unit cost')->alignEnd(),
                                TableColumn::make('Line total')->alignEnd(),
                            ])
                            ->schema([
                                TextEntry::make('product.sku')->fontFamily(FontFamily::Mono),
                                TextEntry::make('product.name'),
                                TextEntry::make('dot_code')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                                TextEntry::make('qty')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                                TextEntry::make('qty_received')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                                Money::entry('unit_price')->alignEnd(),
                                Money::entry('landed_unit_cost')->alignEnd(),
                                Money::entry('line_total')->alignEnd(),
                            ]),
                    ]),
                Section::make('Landed costs')
                    ->columnSpanFull()
                    ->visible(fn ($record) => $record->landedCosts->isNotEmpty())
                    ->schema([
                        RepeatableEntry::make('landedCosts')
                            ->hiddenLabel()
                            ->table([
                                TableColumn::make('Type'),
                                TableColumn::make('Description'),
                                TableColumn::make('Allocate by'),
                                TableColumn::make('Amount')->alignEnd(),
                            ])
                            ->schema([
                                TextEntry::make('type'),
                                TextEntry::make('description')->placeholder(__('-')),
                                TextEntry::make('allocation_method')->formatStateUsing(fn (string $state) => ucfirst($state)),
                                Money::entry('amount')->alignEnd(),
                            ]),
                    ]),
                Section::make('Totals')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        Money::entry('subtotal', 'Subtotal'),
                        Money::entry('vat_amount', 'PPN'),
                        Money::entry('landed_cost_total', 'Landed costs'),
                        Money::entry('grand_total', 'Grand total')->weight(FontWeight::SemiBold)
                            ->extraAttributes(['class' => 'kairos-num kairos-ledger-total']),
                    ]),
            ]);
    }
}
