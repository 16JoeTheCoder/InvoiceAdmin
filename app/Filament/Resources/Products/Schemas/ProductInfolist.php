<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Filament\Support\Money;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class ProductInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Identity')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('sku')->label('SKU')->fontFamily(FontFamily::Mono)->copyable(),
                        TextEntry::make('name'),
                        TextEntry::make('brand')->placeholder(__('-')),
                        TextEntry::make('category.name')->label('Category')->placeholder(__('-')),
                        TextEntry::make('tire_size')->placeholder(__('-')),
                        TextEntry::make('load_speed_index')->label('Load / speed index')->placeholder(__('-')),
                    ]),
                Section::make('Pricing')
                    ->columns(2)
                    ->schema([
                        Money::entry('buy_price_wac', 'Buy price (WAC)'),
                        TextEntry::make('unit_code_um')->label('Unit code'),
                        Money::entry('sell_price_b2b', 'Sell price B2B'),
                        Money::entry('sell_price_b2c', 'Sell price B2C'),
                        IconEntry::make('is_taxable')->label('Subject to PPN')->boolean(),
                        TextEntry::make('min_stock_alert')->label('Low-stock alert at')->extraAttributes(['class' => 'kairos-num']),
                    ]),
                Section::make('Stock by warehouse')
                    ->columnSpanFull()
                    ->schema([
                        RepeatableEntry::make('stockLevels')
                            ->hiddenLabel()
                            ->table([
                                RepeatableEntry\TableColumn::make('Warehouse'),
                                RepeatableEntry\TableColumn::make('On hand')->alignEnd(),
                                RepeatableEntry\TableColumn::make('Reserved')->alignEnd(),
                            ])
                            ->schema([
                                TextEntry::make('warehouse.name'),
                                TextEntry::make('qty_on_hand')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                                TextEntry::make('qty_reserved')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                            ])
                            ->placeholder(__('No stock recorded yet — receive a purchase order or run a stock opname.')),
                    ]),
            ]);
    }
}
