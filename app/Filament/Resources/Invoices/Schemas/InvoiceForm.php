<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Contracts\CustomFieldRendererInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Enums\TrxCode;
use App\Models\CompanySetting;
use App\Models\DocumentTemplate;
use App\Services\InvoiceAdvisor;
use App\Services\PricingEngine;
use App\Models\Customer;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use App\Support\InvoiceNumber;
use App\Models\Invoice;
use Filament\Forms\Components\Hidden;
use App\Support\MoneyMath;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Support\Icons\Heroicon;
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
                        ->default(fn () => InvoiceNumber::preview(today()))
                        ->required()->maxLength(50)->unique(ignoreRecord: true)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set) => $set('number_auto', false))
                        ->hint(fn (Get $get, ?Invoice $record) => implode(' ', InvoiceNumber::warnings($get('invoice_number'), $get('issue_date'), $record?->getKey())) ?: null)
                        ->hintColor('warning')
                        ->hintIcon(fn (Get $get, ?Invoice $record) => InvoiceNumber::warnings($get('invoice_number'), $get('issue_date'), $record?->getKey()) ? Heroicon::OutlinedExclamationTriangle : null)
                        ->extraFieldWrapperAttributes(['class' => 'kairos-code']),
                    Hidden::make('number_auto')->default(true)->dehydrated(false),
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
                        ->default(fn () => today())
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, Get $get, Set $set, ?Invoice $record) {
                            // A number the user didn't type follows the date (month tokens like VI change with it).
                            if (! $record && $get('number_auto') && filled($state)) {
                                $set('invoice_number', InvoiceNumber::preview(Carbon::parse($state)));
                            }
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
                        ->mutateRelationshipDataBeforeFillUsing(function (array $data) {
                            if (filled($data['entered_unit_price'] ?? null)) {
                                $data['unit_price'] = $data['entered_unit_price'];
                            }

                            return $data;
                        })
                        ->mutateRelationshipDataBeforeSaveUsing(fn (array $data) => ['entered_unit_price' => null, 'line_discount' => $data['line_discount'] ?? 0] + $data)
                        ->mutateRelationshipDataBeforeCreateUsing(fn (array $data) => ['entered_unit_price' => null, 'line_discount' => $data['line_discount'] ?? 0, 'discount' => 0, 'tax_base' => 0, 'other_tax_base' => 0, 'vat_amount' => 0, 'line_total' => 0] + $data)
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
                                ->placeholder(__('Oldest first'))
                                ->options(fn (Get $get) => self::batchOptions($get('product_id'), $get('../../warehouse_id')))
                                ->visible(fn () => $modules->isEnabled('dot_batch_tracking'))
                                ->native(false)
                                ->columnSpan(2),
                            TextInput::make('qty')
                                ->numeric()->integer()->minValue(1)->default(1)->required()
                                ->live(debounce: 400)
                                ->columnSpan(1),
                            TextInput::make('unit_price')
                                ->label(fn (Get $get) => $get('../../price_includes_tax') ? 'Price incl. PPN' : 'Unit price')
                                ->numeric()->minValue(0)->required()->prefix('Rp')
                                ->live(debounce: 400)
                                ->columnSpan(2),
                            TextInput::make('discount_percent')
                                ->label('Disc %')
                                ->numeric()->minValue(0)->maxValue(100)->suffix('%')
                                ->live(debounce: 400)
                                ->afterStateUpdated(fn ($state, Set $set) => filled($state) ? $set('line_discount', null) : null)
                                ->columnSpan(1),
                            TextInput::make('line_discount')
                                ->label('Disc Rp')
                                ->numeric()->minValue(0)->prefix('Rp')
                                ->live(debounce: 400)
                                ->disabled(fn (Get $get) => filled($get('discount_percent')))
                                ->dehydrated()
                                ->columnSpan(1),
                        ]),
                ]),

            Section::make('Price & print')
                ->icon(Heroicon::OutlinedCalculator)
                ->description('Type the price the customer pays and the discount follows. The list price stays as it is.')
                ->columns(4)
                ->schema([
                    ToggleButtons::make('invoice_discount_type')
                        ->label('Invoice discount')
                        ->options(['percent' => '%', 'amount' => 'Rp'])
                        ->inline()->grouped()->live(),
                    TextInput::make('invoice_discount_value')
                        ->label('Discount')
                        ->numeric()->minValue(0)
                        ->prefix(fn (Get $get) => $get('invoice_discount_type') === 'amount' ? 'Rp' : null)
                        ->suffix(fn (Get $get) => $get('invoice_discount_type') === 'percent' ? '%' : null)
                        ->disabled(fn (Get $get) => blank($get('invoice_discount_type')) || filled($get('target_total')))
                        ->dehydrated()
                        ->live(debounce: 400),
                    TextInput::make('target_total')
                        ->label('Final price (payable)')
                        ->helperText(__('Optional. Overrides the invoice discount.'))
                        ->numeric()->minValue(0)->prefix('Rp')
                        ->live(debounce: 500),
                    Toggle::make('price_includes_tax')
                        ->label('Prices include PPN')
                        ->inline(false)
                        ->live(),
                    Select::make('document_template_id')
                        ->label('Print template')
                        ->options(fn () => DocumentTemplate::query()->where('type', 'invoice')->orderByDesc('is_default')->pluck('name', 'id'))
                        ->placeholder(__('Default template'))
                        ->native(false)
                        ->columnSpan(2),
                ]),

            Grid::make(2)->schema([
                Textarea::make('notes')->rows(4)->helperText(__('Prints under Notes, one bullet per line.')),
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

    public static function dueDate(mixed $issueDate, Customer $customer): string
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
        $items = collect($get('items') ?? [])->filter(fn ($i) => filled($i['product_id'] ?? null))->values();
        $customer = $get('customer_id') ? Customer::query()->find($get('customer_id')) : null;
        $customerTaxable = $customer?->is_taxable ?? true;
        $products = Product::query()->whereIn('id', $items->pluck('product_id')->all())->get(['id', 'is_taxable', 'buy_price_wac'])->keyBy('id');
        $num = fn ($v) => is_numeric($v) ? (string) $v : null;
        $company = CompanySetting::current();
        $code = $get('trx_code') instanceof TrxCode ? $get('trx_code') : (TrxCode::tryFrom((string) $get('trx_code')) ?? TrxCode::Standard);

        $p = app(PricingEngine::class)->price(
            $items->map(fn ($i) => [
                'qty' => (int) ($num($i['qty'] ?? 0) ?? 0),
                'unit_price' => $num($i['unit_price'] ?? 0) ?? '0',
                'discount_percent' => $num($i['discount_percent'] ?? null),
                'line_discount' => $num($i['line_discount'] ?? null),
                'taxable' => $customerTaxable && (bool) ($products[$i['product_id']]->is_taxable ?? true),
                'cost' => ($products[$i['product_id']]->buy_price_wac ?? 0) > 0 ? (string) $products[$i['product_id']]->buy_price_wac : null,
            ])->all(),
            [
                'trx_code' => $code,
                'invoice_discount_type' => $get('invoice_discount_type') ?: null,
                'invoice_discount_value' => $num($get('invoice_discount_value')),
                'target_total' => $num($get('target_total')),
                'price_includes_tax' => (bool) $get('price_includes_tax'),
                'rounding_step' => $company->rounding_step,
                'rounding_mode' => $company->rounding_mode,
                'max_discount_percent' => $company->max_discount_percent,
            ],
        );
        $warnings = [...$p['warnings'], ...app(InvoiceAdvisor::class)->check(
            $customer, $get('warehouse_id'),
            $items->map(fn ($i) => ['product_id' => $i['product_id'], 'qty' => (int) ($i['qty'] ?? 0)])->all(),
            $p['grand_total'], $code,
        )];

        $rows = [
            ['Subtotal', $p['subtotal']],
            ['Discount'.(MoneyMath::isZero($p['discount_total']) ? '' : ' ('.rtrim(rtrim($p['discount_percent'], '0'), '.').'%)'), MoneyMath::neg($p['discount_total'])],
            ['DPP', $p['dpp_tax_base']],
            [$code === TrxCode::Full ? 'DPP (full base)' : 'DPP Nilai Lain 11/12', $p['other_tax_base']],
            ['PPN '.rtrim(rtrim($p['vat_rate'], '0'), '.').'%', $p['vat_amount']],
        ];
        if (! MoneyMath::isZero($p['rounding_adjustment'])) {
            $rows[] = ['Rounding', $p['rounding_adjustment']];
        }

        $cell = 'padding:6px 0;';
        $html = '<div class="kairos-totals">';
        foreach ($warnings as $w) {
            $html .= '<div class="kairos-chip kairos-chip--'.e($w['level']).'">'.e($w['message']).'</div>';
        }
        $html .= '<table style="width:100%;max-width:26rem;margin-left:auto;border-collapse:collapse;font-size:0.875rem">';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr><td style="'.$cell.'color:var(--k-muted)">'.e($label).'</td>'
                .'<td class="kairos-num" style="'.$cell.'text-align:right">'.e(MoneyMath::idr($value, ! MoneyMath::eq(MoneyMath::round($value, 0), $value))).'</td></tr>';
        }
        $html .= '<tr class="kairos-ledger-total"><td style="'.$cell.'font-weight:600">Grand Total</td>'
            .'<td class="kairos-num" style="'.$cell.'text-align:right;font-weight:600;font-size:1.125rem">'.e(MoneyMath::idr($p['grand_total'], ! MoneyMath::eq(MoneyMath::round($p['grand_total'], 0), $p['grand_total']))).'</td></tr>';

        return new HtmlString($html.'</table></div>');
    }
}
