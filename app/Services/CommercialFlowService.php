<?php

namespace App\Services;

use App\Contracts\JournalEngineInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Enums\InvoiceStatus;
use App\Enums\TrxCode;
use App\Models\CommissionLedger;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesRep;
use App\Models\Warehouse;
use App\Support\DocumentNumber;
use App\Support\InvoiceNumber;
use App\Support\MoneyMath as M;
use App\Support\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CommercialFlowService
{
    public function __construct(
        private TaxCalculatorInterface $tax,
        private ModuleRegistryInterface $modules,
    ) {}

    public function recalculate(Quotation|SalesOrder $doc): Quotation|SalesOrder
    {
        $doc->load('items.product');
        $trx = $doc->trx_code ?? TrxCode::Standard;
        $lines = $doc->items->map(fn ($item) => [
            'qty' => $item->qty,
            'unit_price' => (string) $item->unit_price,
            'discount' => (string) ($item->discount ?? '0'),
            'taxable' => (bool) $item->product->is_taxable,
        ])->all();

        $totals = $this->tax->calculateInvoiceTotals($lines, $trx);

        DB::transaction(function () use ($doc, $totals) {
            foreach ($doc->items->values() as $i => $item) {
                $item->update(['line_total' => $totals['lines'][$i]['line_total']]);
            }
            $doc->update([
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'vat_amount' => $totals['vat_amount'],
                'grand_total' => $totals['grand_total'],
            ]);
        });

        return $doc;
    }

    public function convertQuotationToSalesOrder(Quotation $q): SalesOrder
    {
        if ($q->status === 'converted') {
            throw ValidationException::withMessages(['status' => "Quotation {$q->number} is already converted to a sales order."]);
        }

        $so = DB::transaction(function () use ($q) {
            $q->loadMissing('items');
            $so = SalesOrder::create([
                'number' => DocumentNumber::next('sales_order'),
                'quotation_id' => $q->id,
                'customer_id' => $q->customer_id,
                'sales_rep_id' => $q->sales_rep_id,
                'warehouse_id' => $q->warehouse_id,
                'status' => 'open',
                'order_date' => now()->toDateString(),
                'trx_code' => $q->trx_code ?? TrxCode::Standard,
                'notes' => $q->notes,
            ]);
            foreach ($q->items as $item) {
                $so->items()->create($item->only(['product_id', 'description', 'qty', 'unit_price', 'discount', 'line_total']));
            }
            $q->update(['status' => 'converted']);

            return $so;
        });

        return $this->recalculate($so);
    }

    public function convertSalesOrderToInvoice(SalesOrder $so, bool $finalize = false): Invoice
    {
        if (($so->status ?? 'open') !== 'open') {
            throw ValidationException::withMessages(['status' => "Sales order {$so->number} is {$so->status}; only open orders can be invoiced."]);
        }

        $invoice = DB::transaction(function () use ($so) {
            $so->loadMissing(['items.product', 'customer', 'quotation']);
            $warehouseId = $so->warehouse_id
                ?? $so->quotation?->warehouse_id
                ?? Warehouse::query()->where('is_default', true)->value('id')
                ?? Warehouse::query()->where('active', true)->orderBy('id')->value('id');
            if ($warehouseId === null) {
                throw ValidationException::withMessages(['warehouse_id' => 'No warehouse found. Create a warehouse first, then convert again.']);
            }

            $trx = $so->trx_code ?? TrxCode::Standard;
            $issue = now();
            $lines = $so->items->map(fn ($i) => [
                'qty' => $i->qty,
                'unit_price' => (string) $i->unit_price,
                'discount' => (string) ($i->discount ?? '0'),
                'taxable' => (bool) $i->product->is_taxable,
            ])->all();
            $totals = $this->tax->calculateInvoiceTotals($lines, $trx);

            $invoice = InvoiceNumber::claim(null, $issue, fn (string $number) => Invoice::create([
                'invoice_number' => $number,
                'customer_id' => $so->customer_id,
                'warehouse_id' => $warehouseId,
                'sales_rep_id' => $so->sales_rep_id ?? $so->customer->sales_rep_id,
                'sales_order_id' => $so->id,
                'status' => InvoiceStatus::Draft,
                'issue_date' => $issue->toDateString(),
                'due_date' => $issue->copy()->addDays((int) $so->customer->payment_terms_days)->toDateString(),
                'trx_code' => $trx,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'dpp_tax_base' => $totals['dpp_tax_base'],
                'other_tax_base' => $totals['other_tax_base'],
                'vat_rate' => $totals['vat_rate'],
                'vat_amount' => $totals['vat_amount'],
                'grand_total' => $totals['grand_total'],
                'notes' => $so->notes,
                'created_by' => auth()->id(),
            ]));

            foreach ($so->items->values() as $i => $item) {
                $line = $totals['lines'][$i];
                $invoice->items()->create([
                    'product_id' => $item->product_id,
                    'description' => $item->description ?? $item->product->name,
                    'qty' => $item->qty,
                    'unit_price' => $item->unit_price,
                    'discount' => $item->discount ?? '0',
                    'tax_base' => $line['tax_base'],
                    'other_tax_base' => $line['other_tax_base'],
                    'vat_amount' => $line['vat_amount'],
                    'line_total' => $line['line_total'],
                ]);
            }

            $so->update(['status' => 'invoiced']);

            return $invoice;
        });

        if (class_exists(InvoiceService::class)) {
            $service = app(InvoiceService::class);
            $invoice = $service->recalculate($invoice);
            if ($finalize) {
                $invoice = $service->finalize($invoice);
            }
        }

        return $invoice;
    }

    /** Remaining creditable qty per product for an invoice (invoiced minus posted credit notes, excluding $except). */
    public function creditableQuantities(Invoice $invoice, ?int $exceptCreditNoteId = null): Collection
    {
        $invoiced = $invoice->items()->get(['product_id', 'qty'])
            ->groupBy('product_id')->map(fn ($rows) => (int) $rows->sum('qty'));

        $credited = DB::table('credit_note_items')
            ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
            ->where('credit_notes.invoice_id', $invoice->id)
            ->where('credit_notes.status', 'posted')
            ->when($exceptCreditNoteId, fn ($q) => $q->where('credit_notes.id', '!=', $exceptCreditNoteId))
            ->groupBy('credit_note_items.product_id')
            ->selectRaw('credit_note_items.product_id as product_id, SUM(credit_note_items.qty) as qty')
            ->pluck('qty', 'product_id');

        return $invoiced->map(fn (int $qty, $productId) => $qty - (int) ($credited[$productId] ?? 0));
    }

    public function postCreditNote(CreditNote $cn): CreditNote
    {
        if (($cn->status ?? 'draft') !== 'draft') {
            throw ValidationException::withMessages(['status' => "Credit note {$cn->number} is already {$cn->status}."]);
        }

        $cn->load(['items.product', 'items.invoiceItem', 'invoice.items']);
        $invoice = $cn->invoice;
        if (! $invoice->isFinalized() || $invoice->status === InvoiceStatus::Void) {
            throw ValidationException::withMessages(['invoice_id' => 'Credit notes need a finalized, non-void invoice.']);
        }
        if ($cn->items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Add at least one line to credit.']);
        }

        $remaining = $this->creditableQuantities($invoice, $cn->id);
        foreach ($cn->items->groupBy('product_id') as $productId => $rows) {
            $qty = (int) $rows->sum('qty');
            $max = (int) ($remaining[$productId] ?? 0);
            if ($qty > $max) {
                $sku = $rows->first()->product->sku;
                throw ValidationException::withMessages(['items' => "Credit qty {$qty} for {$sku} exceeds the {$max} still creditable on {$invoice->invoice_number}."]);
            }
        }

        DB::transaction(function () use ($cn, $invoice) {
            $this->refreshCreditNoteTotals($cn);
            $cn->update(['status' => 'posted', 'posted_at' => now()]);

            app(StockLedgerInterface::class)->returnFromCreditNote($cn);
            app(JournalEngineInterface::class)->postFromCreditNote($cn);

            $paid = M::add($invoice->paid_amount, $cn->grand_total);
            $status = match (true) {
                ! M::gt(M::sub($invoice->grand_total, $paid), '0') => InvoiceStatus::Paid,
                $invoice->status === InvoiceStatus::Overdue => InvoiceStatus::Overdue,
                default => InvoiceStatus::Partial,
            };
            $invoice->update(['paid_amount' => $paid, 'status' => $status]);
        });

        return $cn->refresh();
    }

    /** Recompute a credit note's lines (unit COGS from the source invoice line) and totals with the invoice's trx code. */
    public function refreshCreditNoteTotals(CreditNote $cn): CreditNote
    {
        $cn->load(['items.product', 'items.invoiceItem', 'invoice.items']);
        $invoice = $cn->invoice;
        $totals = $this->tax->calculateInvoiceTotals($cn->items->map(fn ($i) => [
            'qty' => $i->qty,
            'unit_price' => (string) $i->unit_price,
            'taxable' => (bool) $i->product->is_taxable,
        ])->all(), $invoice->trx_code ?? TrxCode::Standard);

        DB::transaction(function () use ($cn, $invoice, $totals) {
            $cogs = [];
            foreach ($cn->items->values() as $i => $item) {
                $source = $item->invoiceItem ?? $invoice->items->firstWhere('product_id', $item->product_id);
                $unitCogs = (string) ($source?->unit_cogs ?? '0');
                $cogs[] = M::mul($unitCogs, (string) $item->qty);
                $item->update([
                    'invoice_item_id' => $item->invoice_item_id ?? $source?->id,
                    'unit_cogs' => $unitCogs,
                    'line_total' => $totals['lines'][$i]['line_total'],
                ]);
            }
            $cn->update([
                'subtotal' => $totals['dpp_tax_base'],
                'other_tax_base' => $totals['other_tax_base'],
                'vat_amount' => $totals['vat_amount'],
                'grand_total' => $totals['grand_total'],
                'cogs_total' => M::sum($cogs),
            ]);
        });

        return $cn;
    }

    public function accrueCommission(Invoice $invoice): ?CommissionLedger
    {
        if (! $this->modules->isEnabled('sales_commissions')) {
            return null;
        }

        $invoice->loadMissing(['salesRep', 'customer.salesRep']);
        $rep = $invoice->salesRep ?? $invoice->customer?->salesRep;
        if ($rep === null || ! $rep->active) {
            return null;
        }

        return DB::transaction(function () use ($invoice, $rep) {
            $existing = CommissionLedger::query()->where('sales_rep_id', $rep->id)->where('invoice_id', $invoice->id)->first();
            if ($existing) {
                return $existing;
            }

            $paidOn = Payment::query()->where('invoice_id', $invoice->id)->where('status', 'confirmed')->max('payment_date');
            $period = ($paidOn ? Carbon::parse($paidOn) : now())->format('Y-m');
            $base = M::round($invoice->dpp_tax_base);
            $rate = $this->commissionRate($rep, $period, $base);

            return CommissionLedger::create([
                'sales_rep_id' => $rep->id,
                'invoice_id' => $invoice->id,
                'period' => $period,
                'base_amount' => $base,
                'rate' => $rate,
                'amount' => M::percent($base, $rate),
                'status' => 'accrued',
            ]);
        });
    }

    /** Flat rate, or the highest tier whose `min` the rep's month-to-date paid base (including $base) reaches. */
    public function commissionRate(SalesRep $rep, string $period, string $base): string
    {
        if ($rep->commission_type !== 'tiered' || empty($rep->commission_tiers_json)) {
            return M::round($rep->commission_rate);
        }

        $mtd = M::add(
            M::sum(CommissionLedger::query()->where('sales_rep_id', $rep->id)->where('period', $period)->pluck('base_amount')),
            $base,
        );

        $rate = '0.00';
        $floor = null;
        foreach ($rep->commission_tiers_json as $tier) {
            $min = (string) ($tier['min'] ?? '0');
            if (! M::lt($mtd, $min) && ($floor === null || ! M::lt($min, $floor))) {
                $floor = $min;
                $rate = M::round((string) ($tier['rate'] ?? '0'));
            }
        }

        return $rate;
    }

    /** True when $additional fits within the customer's credit limit (0 = unlimited). */
    public function checkCreditLimit(Customer $c, string $additional): bool
    {
        if (! M::gt($c->credit_limit, '0')) {
            return true;
        }

        return ! M::gt(M::add($c->outstandingBalance(), $additional), $c->credit_limit);
    }

    public function priceFor(Customer $c, Product $p): string
    {
        if ($c->price_list_id) {
            $price = PriceListItem::query()
                ->where('price_list_id', $c->price_list_id)
                ->where('product_id', $p->id)
                ->whereHas('priceList', fn ($q) => $q->where('active', true))
                ->value('price');
            if ($price !== null) {
                return M::round($price);
            }
        }

        return M::round($c->type === 'b2c' ? $p->sell_price_b2c : $p->sell_price_b2b);
    }

    /** Price every active product at B2B price minus the list's default discount %. Returns rows written. */
    public function fillPriceListFromB2b(PriceList $list, bool $overwrite = false, ?string $brand = null): int
    {
        $existing = $list->items()->pluck('product_id')->flip();
        $written = 0;

        DB::transaction(function () use ($list, $overwrite, $brand, $existing, &$written) {
            Product::query()->where('active', true)
                ->when($brand, fn ($q) => $q->where('brand', $brand))
                ->orderBy('id')
                ->each(function (Product $p) use ($list, $overwrite, $existing, &$written) {
                    if (! $overwrite && $existing->has($p->id)) {
                        return;
                    }
                    $price = M::sub($p->sell_price_b2b, M::percent($p->sell_price_b2b, $list->default_discount_pct));
                    $list->items()->updateOrCreate(['product_id' => $p->id], ['price' => $price]);
                    $written++;
                });
        });

        return $written;
    }

    /** @return array<string, mixed> view data for the statement of account */
    public function statementData(Customer $c, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $from = ($from ?? now()->subMonths(3))->copy()->startOfDay();
        $to = ($to ?? now())->copy()->endOfDay();

        $invoices = Invoice::query()->where('customer_id', $c->id)
            ->whereNotNull('finalized_at')->where('status', '!=', InvoiceStatus::Void->value);
        $payments = Payment::query()->with('invoice')->where('status', 'confirmed')
            ->whereHas('invoice', fn ($q) => $q->where('customer_id', $c->id));
        $credits = CreditNote::query()->with('invoice')->where('customer_id', $c->id)->where('status', 'posted');

        $opening = M::sub(
            M::sum((clone $invoices)->whereDate('issue_date', '<', $from)->pluck('grand_total')),
            M::add(
                M::sum((clone $payments)->whereDate('payment_date', '<', $from)->pluck('amount')),
                M::sum((clone $credits)->whereDate('issue_date', '<', $from)->pluck('grand_total')),
            ),
        );

        $rows = collect()
            ->concat((clone $invoices)->whereBetween('issue_date', [$from, $to])->get()
                ->map(fn ($i) => ['date' => $i->issue_date, 'type' => 'Invoice', 'ref' => $i->invoice_number, 'debit' => M::round($i->grand_total), 'credit' => '0.00']))
            ->concat((clone $payments)->whereBetween('payment_date', [$from, $to])->get()
                ->map(fn ($p) => ['date' => $p->payment_date, 'type' => 'Payment', 'ref' => $p->bank_ref ?: $p->invoice->invoice_number, 'debit' => '0.00', 'credit' => M::round($p->amount)]))
            ->concat((clone $credits)->whereBetween('issue_date', [$from, $to])->get()
                ->map(fn ($n) => ['date' => $n->issue_date, 'type' => 'Credit note', 'ref' => $n->number.' · '.$n->invoice->invoice_number, 'debit' => '0.00', 'credit' => M::round($n->grand_total)]))
            ->sortBy(fn ($r) => $r['date']->format('Ymd').($r['type'] === 'Invoice' ? '0' : '1'))
            ->values();

        $balance = $opening;
        $rows = $rows->map(function ($r) use (&$balance) {
            $balance = M::sub(M::add($balance, $r['debit']), $r['credit']);

            return $r + ['balance' => $balance];
        });

        $aging = ['Current' => '0.00', '1–30 days' => '0.00', '31–60 days' => '0.00', '61–90 days' => '0.00', 'Over 90 days' => '0.00'];
        $open = Invoice::query()->where('customer_id', $c->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, InvoiceStatus::open()))
            ->whereDate('issue_date', '<=', $to)->get();
        foreach ($open as $inv) {
            $days = (int) $inv->due_date->copy()->startOfDay()->diffInDays($to->copy()->startOfDay(), false);
            $bucket = match (true) {
                $days <= 0 => 'Current',
                $days <= 30 => '1–30 days',
                $days <= 60 => '31–60 days',
                $days <= 90 => '61–90 days',
                default => 'Over 90 days',
            };
            $aging[$bucket] = M::add($aging[$bucket], $inv->balanceDue());
        }

        return [
            'customer' => $c,
            'from' => $from,
            'to' => $to,
            'opening' => $opening,
            'rows' => $rows,
            'closing' => $balance,
            'aging' => $aging,
            'agingTotal' => M::sum($aging),
        ];
    }

    public function statementPdf(Customer $c, ?Carbon $from = null, ?Carbon $to = null): string
    {
        return Pdf::render('pdf.statement-of-account', $this->statementData($c, $from, $to));
    }

    /** WhatsApp share link (wa.me) for a quotation or sales order; Indonesian numbers normalised to 62. */
    public function whatsAppUrl(Quotation|SalesOrder $doc): string
    {
        $doc->loadMissing('customer');
        $phone = preg_replace('/\D+/', '', (string) $doc->customer->phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        }
        $label = $doc instanceof Quotation ? 'Penawaran' : 'Sales order';
        $text = "Halo {$doc->customer->name}, berikut {$label} {$doc->number} senilai ".M::idr($doc->grand_total).'. Terima kasih.';

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }
}
