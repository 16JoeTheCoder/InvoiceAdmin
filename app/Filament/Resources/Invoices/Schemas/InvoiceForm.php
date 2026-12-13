<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Contracts\CustomFieldRendererInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Enums\TrxCode;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use App\Support\DocumentNumber;
use App\Support\MoneyMath;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class InvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        $modules = app(ModuleRegistryInterface::class);

        return $schema->columns(1)->components([
            Section::make('Invoice')
                ->columns(4)
                ->schema([
                    TextInput::make('invoice_number')
                        ->label('Invoice no.')
                        ->default(fn () => DocumentNumber::next('invoice'))
                        ->required()->maxLength(50)->unique(ignoreRecord: true)
                        ->extraFieldWrapperAttributes(['class' => 'kairos-code']),
                    Select::make('customer_id')
                        ->label('Customer')
                        ->relationship('customer', 'name')
                        ->searchable(['name', 'code'])
                        ->preload()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                            $customer = $state ? Customer::query()->find($state) : null;
                            if (! $customer) {
                                return;
                            }
                            $set('due_date', self::dueDate($get('issue_date'), $customer));
                            $set('sales_rep_id', $customer->sales_rep_id);
                            if (! $get('warehouse_id')) {
                                $set('warehouse_id', self::defaultWarehouseId());
                            }
                        })
                        ->columnSpan(2),
                    Select::make('warehouse_id')
                        ->label('Warehouse')
                        ->relationship('warehouse', 'name', fn (Builder $query) => $query->where('active', true))
                        ->default(fn () => self::defaultWarehouseId())
                        ->preload()
                        ->required()
                        ->live(),
                    DatePicker::make('issue_date')
                        ->label('Issue date')
                        ->default(now())
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, Get $get, Set $set) {
                            $customer = $get('customer_id') ? Customer::query()->find($get('customer_id')) : null;
                            if ($customer) {
                                $set('due_date', self::dueDate($state, $customer));
                            }
                        }),
                    DatePicker::make('due_date')->label('Due date')->default(now()->addDays(30))->required()->afterOrEqual('issue_date'),
                    Select::make('trx_code')
                        ->label('Kode transaksi')
                        ->options(TrxCode::class)
                        ->default(fn () => CompanySetting::current()->default_trx_code ?: TrxCode::Standard->value)
                        ->required()
                        ->native(false)
                        ->live(),
                    Select::make('sales_rep_id')->label('Sales rep')->relationship('salesRep', 'name')->searchable()->preload(),
                ]),

            Section::make('Lines')
                ->schema([
                    Repeater::make('items')
                        ->hiddenLabel()
                        ->relationship()
                        ->live()
                        ->minItems(1)
                        ->defaultItems(1)
                        ->reorderable(false)
                        ->addActionLabel('Add line')
                        ->columns(12)
                        ->schema([
                            Select::make('product_id')
                                ->label('Product')
                                ->relationship('product', 'name', fn (Builder $query) => $query->where('active', true))
                                ->getOptionLabelFromRecordUsing(fn (Product $p) => "{$p->sku} · {$p->name}")
                                ->searchable(['sku', 'name', 'tire_size'])
                                ->required()
                                ->live()
                                ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                    $set('batch_id', null);
                                    $product = $state ? Product::query()->find($state) : null;
                                    if ($product) {
                                        $set('unit_price', self::priceFor($product, $get('../../customer_id')));
                                    }
                                })
                                ->helperText(fn (Get $get) => self::stockHint($get('product_id'), $get('../../warehouse_id')))
                                ->columnSpan(5),
                            Select::make('batch_id')
                                ->label('DOT batch')
                                ->placeholder('Oldest first')
                                ->options(fn (Get $get) => self::batchOptions($get('product_id'), $get('../../warehouse_id')))
                                ->visible(fn () => $modules->isEnabled('dot_batch_tracking'))
                                ->native(false)
                                ->columnSpan(2),
                            TextInput::make('qty')
                                ->numeric()->integer()->minValue(1)->default(1)->required()
                                ->live(debounce: 400)
                                ->columnSpan(1),
                            TextInput::make('unit_price')
                                ->label('Unit price')
                                ->numeric()->minValue(0)->required()->prefix('Rp')
                                ->live(debounce: 400)
                                ->columnSpan(2),
                            TextInput::make('discount')
                                ->label('Diskon')
                                ->numeric()->minValue(0)->default(0)->prefix('Rp')
                                ->live(debounce: 400)
                                ->columnSpan(2),
                        ]),
                ]),

            Grid::make(2)->schema([
                Textarea::make('notes')->rows(4),
                Html::make(fn (Get $get) => self::totalsHtml($get)),
            ]),

            ...app(CustomFieldRendererInterface::class)->getFormComponentsForEntity('invoice'),
        ]);
    }

    public static function defaultWarehouseId(): ?int
    {
        return Warehouse::query()->where('active', true)->orderByDesc('is_default')->orderBy('id')->value('id');
    }

    /** Customer price list item, else the B2B / B2C list price by customer type. */
    public static function priceFor(Product $product, mixed $customerId): string
    {
        $customer = $customerId ? Customer::query()->find($customerId) : null;

        if ($customer?->price_list_id && app(ModuleRegistryInterface::class)->isEnabled('price_lists')) {
            $price = PriceListItem::query()
                ->where('price_list_id', $customer->price_list_id)
                ->where('product_id', $product->id)
                ->value('price');
            if ($price !== null) {
                return MoneyMath::round((string) $price);
            }
        }

        return MoneyMath::round($customer?->type === 'b2c' ? $product->sell_price_b2c : $product->sell_price_b2b);
    }

    private static function dueDate(mixed $issueDate, Customer $customer): string
    {
        return Carbon::parse($issueDate ?: today())->addDays((int) $customer->payment_terms_days)->toDateString();
    }

    private static function stockHint(mixed $productId, mixed $warehouseId): ?string
    {
        if (! $productId || ! $warehouseId) {
            return null;
        }

        return 'Available: '.app(StockLedgerInterface::class)->getAvailableStock((int) $productId, (int) $warehouseId).' pcs';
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
            ->orderBy('mfg_date')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (ProductBatch $b) => [$b->id => 'DOT '.($b->dot_code ?? '-').' · '.$b->qty_on_hand.' pcs'])
            ->all();
    }

    private static function totalsHtml(Get $get): HtmlString
    {
        $items = collect($get('items') ?? [])->filter(fn ($i) => filled($i['product_id'] ?? null));
        $customer = $get('customer_id') ? Customer::query()->find($get('customer_id')) : null;
        $customerTaxable = $customer?->is_taxable ?? true;
        $productTaxable = Product::query()->whereIn('id', $items->pluck('product_id')->all())->pluck('is_taxable', 'id');
        $num = fn ($v) => is_numeric($v) ? (string) $v : '0';

        $totals = app(TaxCalculatorInterface::class)->calculateInvoiceTotals(
            $items->map(fn ($i) => [
                'qty' => (int) $num($i['qty'] ?? 0),
                'unit_price' => $num($i['unit_price'] ?? 0),
                'discount' => $num($i['discount'] ?? 0),
                'taxable' => $customerTaxable && (bool) ($productTaxable[$i['product_id']] ?? true),
            ])->values()->all(),
            $get('trx_code') ?: TrxCode::Standard->value,
        );

        $isFull = ($get('trx_code') instanceof TrxCode ? $get('trx_code')->value : $get('trx_code')) === TrxCode::Full->value;
        $rows = [
            ['Subtotal', $totals['subtotal']],
            ['Diskon', MoneyMath::neg($totals['discount_total'])],
            ['DPP', $totals['dpp_tax_base']],
            [$isFull ? 'DPP (full base)' : 'DPP Nilai Lain 11/12', $totals['other_tax_base']],
            ['PPN '.rtrim(rtrim($totals['vat_rate'], '0'), '.').'%', $totals['vat_amount']],
        ];

        $cell = 'padding:6px 0;';
        $html = '<table style="width:100%;max-width:26rem;margin-left:auto;border-collapse:collapse;font-size:0.875rem">';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr><td style="'.$cell.'color:var(--k-muted)">'.e($label).'</td>'
                .'<td class="kairos-num" style="'.$cell.'text-align:right">'.e(MoneyMath::idr($value)).'</td></tr>';
        }
        $html .= '<tr class="kairos-ledger-total"><td style="'.$cell.'font-weight:600">Grand Total</td>'
            .'<td class="kairos-num" style="'.$cell.'text-align:right;font-weight:600;font-size:1rem">'.e(MoneyMath::idr($totals['grand_total'])).'</td></tr>';

        return new HtmlString($html.'</table>');
    }
}
