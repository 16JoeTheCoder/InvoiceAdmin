<?php

namespace App\Filament\Resources\CreditNotes\Schemas;

use App\Contracts\TaxCalculatorInterface;
use App\Enums\InvoiceStatus;
use App\Enums\TrxCode;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\CommercialFlowService;
use App\Support\MoneyMath as M;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class CreditNoteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Source invoice')
                ->columns(3)
                ->schema([
                    Select::make('invoice_id')
                        ->label('Finalized invoice')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search) => self::invoiceQuery()
                            ->where(fn ($q) => $q->where('invoice_number', 'like', "%{$search}%")
                                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%")))
                            ->limit(30)->get()->mapWithKeys(fn (Invoice $i) => [$i->id => self::invoiceLabel($i)]))
                        ->getOptionLabelUsing(fn ($value) => ($i = Invoice::with('customer')->find($value)) ? self::invoiceLabel($i) : null)
                        ->required()
                        ->live()
                        ->disabledOn('edit')
                        ->afterStateUpdated(fn (Set $set, $state) => $set('items', self::prefill($state))),
                    DatePicker::make('issue_date')->label('Credit note date')->default(now())->required(),
                    TextInput::make('reason')->label('Return reason')->required()->maxLength(255)
                        ->datalist(['Barang cacat produksi', 'Salah ukuran / salah kirim', 'Retur kelebihan stok dealer', 'Klaim garansi']),
                ]),

            Section::make('Lines to credit')
                ->description('Prefilled with what is still creditable on the invoice. Lower a quantity or remove a line to credit less.')
                ->schema([
                    Repeater::make('items')
                        ->hiddenLabel()
                        ->relationship('items')
                        ->table([
                            TableColumn::make('Product'),
                            TableColumn::make('Qty')->markAsRequired(),
                            TableColumn::make('Unit price (net)'),
                            TableColumn::make('Amount'),
                        ])
                        ->schema([
                            Hidden::make('invoice_item_id'),
                            Select::make('product_id')
                                ->relationship('product', 'name')
                                ->getOptionLabelFromRecordUsing(fn (Product $p) => "{$p->sku} · {$p->name}")
                                ->disabled()
                                ->dehydrated()
                                ->required(),
                            TextInput::make('qty')
                                ->integer()
                                ->minValue(1)
                                ->maxValue(fn (Get $get) => self::remaining($get('../../invoice_id'), $get('product_id')))
                                ->required()
                                ->live(onBlur: true)
                                ->extraInputAttributes(['class' => 'kairos-num']),
                            TextInput::make('unit_price')->numeric()->readOnly()->required()
                                ->extraInputAttributes(['class' => 'kairos-num']),
                            Text::make(fn (Get $get) => new HtmlString('<span class="kairos-num">'.e(M::idr(M::mul((string) ($get('unit_price') ?: '0'), (string) ((int) $get('qty'))))).'</span>')),
                        ])
                        ->addable(false)
                        ->minItems(1)
                        ->live(),
                    Text::make(fn (Get $get) => self::totalsHtml($get)),
                ]),
        ]);
    }

    public static function invoiceQuery()
    {
        return Invoice::query()->with('customer')
            ->whereNotNull('finalized_at')
            ->where('status', '!=', InvoiceStatus::Void->value)
            ->orderByDesc('id');
    }

    private static function invoiceLabel(Invoice $i): string
    {
        return "{$i->invoice_number} · {$i->customer->name} · ".M::idr($i->grand_total);
    }

    private static function remaining($invoiceId, $productId): ?int
    {
        $invoice = $invoiceId ? Invoice::find($invoiceId) : null;

        return $invoice && $productId ? (int) (app(CommercialFlowService::class)->creditableQuantities($invoice)[$productId] ?? 0) : null;
    }

    /** @return array<string, array<string, mixed>> */
    private static function prefill($invoiceId): array
    {
        $invoice = $invoiceId ? Invoice::with('items')->find($invoiceId) : null;
        if (! $invoice) {
            return [];
        }

        $left = app(CommercialFlowService::class)->creditableQuantities($invoice)->all();
        $rows = [];
        foreach ($invoice->items as $item) {
            $qty = min($item->qty, $left[$item->product_id] ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $left[$item->product_id] -= $qty;
            $net = M::isZero($item->tax_base)
                ? M::sub(M::mul($item->unit_price, (string) $item->qty), $item->discount)
                : $item->tax_base;
            $rows[(string) Str::uuid()] = [
                'invoice_item_id' => $item->id,
                'product_id' => $item->product_id,
                'qty' => $qty,
                'unit_price' => M::div($net, (string) $item->qty),
            ];
        }

        return $rows;
    }

    private static function totalsHtml(Get $get): HtmlString
    {
        $invoice = $get('invoice_id') ? Invoice::find($get('invoice_id')) : null;
        $items = collect($get('items') ?? [])->filter(fn ($i) => filled($i['product_id'] ?? null));
        $taxable = Product::query()->whereIn('id', $items->pluck('product_id'))->pluck('is_taxable', 'id');
        $totals = app(TaxCalculatorInterface::class)->calculateInvoiceTotals(
            $items->map(fn ($i) => [
                'qty' => (int) ($i['qty'] ?? 0),
                'unit_price' => (string) ($i['unit_price'] ?? '0'),
                'taxable' => (bool) ($taxable[$i['product_id']] ?? true),
            ])->values()->all(),
            $invoice?->trx_code ?? TrxCode::Standard,
        );

        $row = fn (string $label, string $value, string $class = '') => '<tr class="'.$class.'"><td style="padding:4px 0">'.$label.'</td><td class="kairos-num" style="text-align:right;padding:4px 0">'.e(M::idr($value)).'</td></tr>';

        return new HtmlString('<table data-gsap="stagger" style="width:100%;max-width:24rem;margin-left:auto;font-size:.875rem">'
            .$row('DPP', $totals['dpp_tax_base'])
            .$row('PPN', $totals['vat_amount'])
            .$row('<strong>Total credit</strong>', $totals['grand_total'], 'kairos-ledger-total')
            .'</table>');
    }
}
