<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Contracts\CustomFieldRendererInterface;
use App\Filament\Support\Money;
use App\Models\Product;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProductForm
{
    public const BRANDS = ['Kumho', 'Marshal', 'Hankook', 'Bridgestone', 'Michelin', 'Dunlop', 'GT Radial', 'Achilles'];

    public static function configure(Schema $schema): Schema
    {
        $customFields = app(CustomFieldRendererInterface::class)->getFormComponentsForEntity('product');

        return $schema
            ->columns(2)
            ->components(array_filter([
                Section::make('Identity')
                    ->columns(2)
                    ->schema([
                        TextInput::make('sku')
                            ->label('SKU')
                            ->required()
                            ->maxLength(64)
                            ->unique(ignoreRecord: true)
                            ->extraInputAttributes(['class' => 'font-mono']),
                        TextInput::make('name')->required()->maxLength(255),
                        Select::make('brand')
                            ->options(fn () => self::brandOptions())
                            ->default('Kumho')
                            ->searchable(),
                        Select::make('product_category_id')
                            ->label('Category')
                            ->relationship('category', 'name')
                            ->searchable()
                            ->preload()
                            ->createOptionForm([TextInput::make('name')->required()]),
                    ]),
                Section::make('Tire spec')
                    ->columns(2)
                    ->schema([
                        TextInput::make('tire_size')
                            ->placeholder(__('205/55R16'))
                            ->regex('/^\d{3}\/\d{2}Z?R\d{2}(\.\d)?C?$/i')
                            ->validationMessages(['regex' => 'Use the sidewall format, e.g. 205/55R16.']),
                        TextInput::make('load_speed_index')->label('Load / speed index')->placeholder(__('91V'))->maxLength(8),
                        TextInput::make('hs_code')->label('HS code')->placeholder(__('4011.10.00')),
                        TextInput::make('weight_kg')->label('Weight')->numeric()->suffix('kg')->default(0),
                    ]),
                Section::make('Pricing')
                    ->columns(2)
                    ->schema([
                        Money::entry('buy_price_wac', 'Buy price (WAC)')
                            ->hint('Moves only through goods receipts'),
                        TextInput::make('unit_code_um')->label('Unit code (Coretax)')->default('UM.0018')->required(),
                        TextInput::make('sell_price_b2b')->label('Sell price B2B')->numeric()->prefix('Rp')->default(0)->required()
                            ->extraInputAttributes(['class' => 'kairos-num']),
                        TextInput::make('sell_price_b2c')->label('Sell price B2C')->numeric()->prefix('Rp')->default(0)->required()
                            ->extraInputAttributes(['class' => 'kairos-num']),
                        Toggle::make('is_taxable')->label('Subject to PPN')->default(true),
                    ]),
                Section::make('Stock')
                    ->columns(2)
                    ->schema([
                        TextInput::make('min_stock_alert')->label('Low-stock alert at')->numeric()->integer()->minValue(0)->default(0)
                            ->extraInputAttributes(['class' => 'kairos-num']),
                        Toggle::make('active')->default(true)->inline(false),
                    ]),
                $customFields === [] ? null : Section::make('Custom fields')->columns(2)->schema($customFields)->columnSpanFull(),
            ]));
    }

    /** @return array<string, string> */
    public static function brandOptions(): array
    {
        $brands = Product::query()->whereNotNull('brand')->distinct()->pluck('brand')->all();

        return collect([...self::BRANDS, ...$brands])->unique()->mapWithKeys(fn ($b) => [$b => $b])->all();
    }
}
