<?php

namespace App\Filament\Resources\Quotations\Schemas;

use App\Contracts\TaxCalculatorInterface;
use App\Enums\TrxCode;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CommercialFlowService;
use App\Support\MoneyMath as M;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;

/** Shared invoice-style builder for quotations and sales orders (customer, priced lines, live totals). */
final class SalesDocumentBuilder
{
    /** @param array<int, \Filament\Schemas\Components\Component> $headerFields */
    public static function components(array $headerFields): array
    {
        return [
            Section::make('Customer')
                ->columns(3)
                ->schema([
                    Select::make('customer_id')
                        ->label('Customer')
                        ->relationship('customer', 'name')
                        ->searchable(['name', 'code'])
                        ->preload()
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set, $state) => self::repriceForCustomer($get, $set, $state)),
                    Select::make('sales_rep_id')
                        ->label('Sales rep')
                        ->relationship('salesRep', 'name', fn ($query) => $query->where('active', true))
                        ->searchable()
                        ->preload(),
                    Select::make('warehouse_id')
                        ->label('Ship from')
                        ->relationship('warehouse', 'name', fn ($query) => $query->where('active', true))
                        ->preload()
                        ->helperText(__('Leave empty to use the default warehouse.')),
                    ...$headerFields,
                    Select::make('trx_code')
                        ->label('Transaction code')
                        ->options(TrxCode::class)
                        ->default(TrxCode::Standard->value)
                        ->required()
                        ->live(),
                ]),

            Section::make('Items')
                ->schema([
                    Repeater::make('items')
                        ->hiddenLabel()
                        ->relationship('items')
                        ->table([
                            TableColumn::make('Product')->markAsRequired(),
                            TableColumn::make('Description'),
                            TableColumn::make('Qty')->markAsRequired(),
                            TableColumn::make('Unit price')->markAsRequired(),
                            TableColumn::make('Discount'),
                            TableColumn::make('Amount'),
                        ])
                        ->schema([
                            Select::make('product_id')
                                ->relationship('product', 'name', fn ($query) => $query->where('active', true))
                                ->getOptionLabelFromRecordUsing(fn (Product $p) => "{$p->sku} · {$p->name}")
                                ->searchable(['sku', 'name', 'tire_size'])
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (Get $get, Set $set, $state) {
                                    $product = $state ? Product::find($state) : null;
                                    $customer = $get('../../customer_id') ? Customer::find($get('../../customer_id')) : null;
                                    if ($product) {
                                        $set('description', $product->name);
                                        $set('unit_price', $customer
                                            ? app(CommercialFlowService::class)->priceFor($customer, $product)
                                            : M::round($product->sell_price_b2b));
                                    }
                                }),
                            TextInput::make('description')->maxLength(255),
                            TextInput::make('qty')->integer()->minValue(1)->default(1)->required()->live(onBlur: true)
                                ->extraInputAttributes(['class' => 'kairos-num']),
                            TextInput::make('unit_price')->numeric()->minValue(0)->required()->live(onBlur: true)
                                ->extraInputAttributes(['class' => 'kairos-num']),
                            TextInput::make('discount')->numeric()->minValue(0)->default('0')->live(onBlur: true)
                                ->extraInputAttributes(['class' => 'kairos-num']),
                            Text::make(fn (Get $get) => new HtmlString('<span class="kairos-num">'.e(M::idr(
                                M::sub(M::mul((string) ($get('unit_price') ?: '0'), (string) ((int) $get('qty'))), (string) ($get('discount') ?: '0'))
                            )).'</span>')),
                        ])
                        ->defaultItems(1)
                        ->minItems(1)
                        ->addActionLabel('Add line')
                        ->live(),

                    Grid::make(2)->schema([
                        Textarea::make('notes')->rows(4),
                        Text::make(fn (Get $get) => self::totalsHtml($get)),
                    ]),
                ]),
        ];
    }

    public static function totalsHtml(Get $get): HtmlString
    {
        $items = collect($get('items') ?? [])->filter(fn ($i) => filled($i['product_id'] ?? null) && filled($i['unit_price'] ?? null));
        $taxable = Product::query()->whereIn('id', $items->pluck('product_id'))->pluck('is_taxable', 'id');
        $trx = $get('trx_code');
        $totals = app(TaxCalculatorInterface::class)->calculateInvoiceTotals(
            $items->map(fn ($i) => [
                'qty' => (int) ($i['qty'] ?? 0),
                'unit_price' => (string) $i['unit_price'],
                'discount' => (string) (($i['discount'] ?? '0') ?: '0'),
                'taxable' => (bool) ($taxable[$i['product_id']] ?? true),
            ])->values()->all(),
            $trx instanceof TrxCode ? $trx : (TrxCode::tryFrom((string) $trx) ?? TrxCode::Standard),
        );

        $row = fn (string $label, string $value, string $class = '') => '<tr class="'.$class.'"><td style="padding:4px 0">'.$label.'</td><td class="kairos-num" style="text-align:right;padding:4px 0">'.e(M::idr($value)).'</td></tr>';

        return new HtmlString('<table data-gsap="stagger" style="width:100%;font-size:.875rem">'
            .$row('Subtotal', $totals['subtotal'])
            .$row('Discount', M::neg($totals['discount_total']))
            .$row('DPP', $totals['dpp_tax_base'])
            .$row('PPN', $totals['vat_amount'])
            .$row('<strong>Grand total</strong>', $totals['grand_total'], 'kairos-ledger-total')
            .'</table>');
    }

    private static function repriceForCustomer(Get $get, Set $set, $customerId): void
    {
        $customer = $customerId ? Customer::find($customerId) : null;
        if (! $customer) {
            return;
        }
        if (! $get('sales_rep_id') && $customer->sales_rep_id) {
            $set('sales_rep_id', $customer->sales_rep_id);
        }

        $items = $get('items') ?? [];
        $products = Product::query()->whereIn('id', collect($items)->pluck('product_id')->filter())->get()->keyBy('id');
        foreach ($items as $key => $item) {
            if ($product = $products->get($item['product_id'] ?? null)) {
                $items[$key]['unit_price'] = app(CommercialFlowService::class)->priceFor($customer, $product);
            }
        }
        $set('items', $items);
    }
}
