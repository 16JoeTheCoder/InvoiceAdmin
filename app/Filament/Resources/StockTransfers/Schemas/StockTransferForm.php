<?php

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Models\Product;
use App\Models\ProductBatch;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class StockTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Transfer')
                    ->columns(4)
                    ->schema([
                        TextInput::make('number')
                            ->label('Number')
                            ->placeholder(__('Assigned on save'))
                            ->disabled()
                            ->dehydrated(false),
                        Select::make('from_warehouse_id')
                            ->label('From warehouse')
                            ->relationship('fromWarehouse', 'name', fn (Builder $query) => $query->where('active', true))
                            ->required()
                            ->live()
                            ->different('to_warehouse_id')
                            ->validationMessages(['different' => 'Pick two different warehouses.']),
                        Select::make('to_warehouse_id')
                            ->label('To warehouse')
                            ->relationship('toWarehouse', 'name', fn (Builder $query) => $query->where('active', true))
                            ->required()
                            ->live()
                            ->different('from_warehouse_id')
                            ->validationMessages(['different' => 'Pick two different warehouses.']),
                        DatePicker::make('transfer_date')
                            ->label('Date')
                            ->default(now())
                            ->required(),
                        Textarea::make('notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
                Section::make('Lines')
                    ->schema([
                        Repeater::make('items')
                            ->hiddenLabel()
                            ->relationship()
                            ->minItems(1)
                            ->defaultItems(1)
                            ->addActionLabel('Add line')
                            ->schema([
                                Grid::make(6)->schema([
                                    Select::make('product_id')
                                        ->label('Product')
                                        ->relationship('product', 'name', fn (Builder $query) => $query->where('active', true))
                                        ->getOptionLabelFromRecordUsing(fn (Product $p) => "{$p->sku} — {$p->name}")
                                        ->searchable(['sku', 'name'])
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(fn (Set $set) => $set('batch_id', null))
                                        ->columnSpan(3),
                                    Select::make('batch_id')
                                        ->label('DOT batch')
                                        ->placeholder(__('Any'))
                                        ->options(fn (Get $get) => self::batchOptions($get('product_id'), $get('../../from_warehouse_id')))
                                        ->visible(fn () => app(ModuleRegistryInterface::class)->isEnabled('dot_batch_tracking'))
                                        ->live()
                                        ->columnSpan(2),
                                    TextInput::make('qty')
                                        ->label('Qty')
                                        ->integer()
                                        ->minValue(1)
                                        ->maxValue(fn (Get $get) => $get('batch_id') ? ProductBatch::query()->whereKey($get('batch_id'))->value('qty_on_hand') : null)
                                        ->required()
                                        ->extraInputAttributes(['class' => 'kairos-num'])
                                        ->hint(fn (Get $get) => self::availableHint($get('product_id'), $get('../../from_warehouse_id')))
                                        ->columnSpan(1),
                                ]),
                            ]),
                    ]),
            ]);
    }

    /** @return array<int, string> */
    private static function batchOptions(mixed $productId, mixed $warehouseId): array
    {
        if (! $productId || ! $warehouseId) {
            return [];
        }

        return ProductBatch::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('qty_on_hand', '>', 0)
            ->orderByRaw('mfg_date is null')
            ->orderBy('mfg_date')
            ->get()
            ->mapWithKeys(fn (ProductBatch $b) => [$b->id => sprintf('DOT %s · %d pcs', $b->dot_code ?: '—', $b->qty_on_hand)])
            ->all();
    }

    private static function availableHint(mixed $productId, mixed $warehouseId): ?string
    {
        if (! $productId || ! $warehouseId) {
            return null;
        }

        return 'Available: '.number_format(app(StockLedgerInterface::class)->getAvailableStock((int) $productId, (int) $warehouseId), 0, ',', '.');
    }
}
