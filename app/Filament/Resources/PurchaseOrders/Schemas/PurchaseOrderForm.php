<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Contracts\ModuleRegistryInterface;
use App\Enums\LandedCostType;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderActions;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\MoneyMath;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\FontWeight;

class PurchaseOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Purchase order')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('number')->hiddenOn('create')->fontFamily(FontFamily::Mono),
                        Select::make('supplier_id')
                            ->label('Supplier')
                            ->options(fn () => Supplier::query()->where('active', true)->orderBy('name')->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($state, Set $set) => $set('is_import', Supplier::query()->whereKey($state)->value('country') !== 'ID')),
                        Select::make('warehouse_id')
                            ->label('Receive into')
                            ->options(fn () => Warehouse::query()->where('active', true)->orderBy('code')->pluck('name', 'id'))
                            ->default(fn () => Warehouse::query()->where('is_default', true)->value('id'))
                            ->required(),
                        Toggle::make('is_import')->label('Import (no domestic PPN)')->live()->inline(false),
                        DatePicker::make('order_date')->default(now())->required(),
                        DatePicker::make('expected_date')->afterOrEqual('order_date'),
                        Textarea::make('notes')->rows(2)->columnSpanFull(),
                    ]),
                Section::make('Lines')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->table([
                                Repeater\TableColumn::make('Product')->width('40%'),
                                Repeater\TableColumn::make('Qty')->alignEnd(),
                                Repeater\TableColumn::make('Unit price')->alignEnd(),
                                Repeater\TableColumn::make('DOT'),
                                Repeater\TableColumn::make('Line total')->alignEnd(),
                            ])
                            ->schema([
                                Select::make('product_id')
                                    ->hiddenLabel()
                                    ->searchable()
                                    ->getSearchResultsUsing(fn (string $search) => Product::query()
                                        ->where(fn ($q) => $q->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('tire_size', 'like', "%{$search}%"))
                                        ->where('active', true)->orderBy('sku')->limit(50)->get(['id', 'sku', 'name'])
                                        ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->sku} — {$p->name}"]))
                                    ->getOptionLabelUsing(fn ($value) => ($p = Product::query()->find($value, ['sku', 'name'])) ? "{$p->sku} — {$p->name}" : null)
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                        if ($state && MoneyMath::isZero(self::num($get('unit_price')))) {
                                            $set('unit_price', MoneyMath::round(Product::query()->whereKey($state)->value('buy_price_wac')));
                                        }
                                    }),
                                TextInput::make('qty')->hiddenLabel()->numeric()->integer()->minValue(1)->default(1)->required()
                                    ->live(onBlur: true)->extraInputAttributes(['class' => 'kairos-num text-end']),
                                TextInput::make('unit_price')->hiddenLabel()->numeric()->minValue(0)->default(0)->required()
                                    ->live(onBlur: true)->extraInputAttributes(['class' => 'kairos-num text-end']),
                                TextInput::make('dot_code')->hiddenLabel()->placeholder(__('WWYY'))->regex('/^(0[1-9]|[1-4]\d|5[0-3])\d{2}$/')
                                    ->validationMessages(['regex' => 'DOT is the week and year, e.g. 2524 for week 25 of 2024.'])
                                    ->extraInputAttributes(['class' => 'font-mono']),
                                TextEntry::make('line_total_preview')
                                    ->hiddenLabel()
                                    ->state(fn (Get $get) => MoneyMath::idr(MoneyMath::mul(self::num($get('unit_price')), (int) self::num($get('qty')))))
                                    ->alignEnd()
                                    ->extraAttributes(['class' => 'kairos-num']),
                            ])
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => self::withLineTotal($data))
                            ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => self::withLineTotal($data))
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Add line')
                            ->live(),
                    ]),
                Section::make('Landed costs')
                    ->description('Freight, Bea Masuk, port & trucking, PPh 22 import — allocated into unit cost when goods are received.')
                    ->columnSpanFull()
                    ->visible(fn () => app(ModuleRegistryInterface::class)->isEnabled('import_landed_cost'))
                    ->collapsible()
                    ->schema([
                        Repeater::make('landedCosts')
                            ->hiddenLabel()
                            ->relationship()
                            ->table([
                                Repeater\TableColumn::make('Type'),
                                Repeater\TableColumn::make('Description'),
                                Repeater\TableColumn::make('Amount')->alignEnd(),
                                Repeater\TableColumn::make('Allocate by'),
                            ])
                            ->schema([
                                Select::make('type')->hiddenLabel()->options(LandedCostType::class)->required(),
                                TextInput::make('description')->hiddenLabel(),
                                TextInput::make('amount')->hiddenLabel()->numeric()->minValue(0)->required()->live(onBlur: true)
                                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                                Select::make('allocation_method')->hiddenLabel()->options(['value' => 'Value', 'qty' => 'Quantity', 'weight' => 'Weight'])
                                    ->default('value')->required(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('Add landed cost')
                            ->live(),
                    ]),
                Section::make('Totals')
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('subtotal_preview')->label('Subtotal')->state(fn (Get $get) => MoneyMath::idr(self::totals($get)['subtotal']))->extraAttributes(['class' => 'kairos-num']),
                        TextEntry::make('vat_preview')->label('PPN (11% effective)')->state(fn (Get $get) => MoneyMath::idr(self::totals($get)['vat_amount']))->extraAttributes(['class' => 'kairos-num']),
                        TextEntry::make('landed_preview')->label('Landed costs')->state(fn (Get $get) => MoneyMath::idr(self::totals($get)['landed_cost_total']))->extraAttributes(['class' => 'kairos-num']),
                        TextEntry::make('grand_total_preview')->label('Grand total')->state(fn (Get $get) => MoneyMath::idr(self::totals($get)['grand_total']))
                            ->weight(FontWeight::SemiBold)->extraAttributes(['class' => 'kairos-num kairos-ledger-total']),
                    ]),
            ]);
    }

    /** @return array{subtotal: string, vat_amount: string, landed_cost_total: string, grand_total: string} */
    private static function totals(Get $get): array
    {
        return PurchaseOrderActions::totals(
            array_values($get('items') ?? []),
            collect($get('landedCosts') ?? [])->pluck('amount'),
            (bool) $get('is_import'),
        );
    }

    private static function withLineTotal(array $data): array
    {
        $data['line_total'] = MoneyMath::mul(self::num($data['unit_price'] ?? 0), (int) self::num($data['qty'] ?? 0));
        $data['dot_code'] = ($data['dot_code'] ?? '') ?: null;

        return $data;
    }

    private static function num(mixed $value): string
    {
        return is_numeric($value) ? (string) $value : '0';
    }
}
