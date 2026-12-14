<?php

namespace App\Services;

use App\Support\InvoiceNumber;
use App\Contracts\JournalEngineInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Enums\InvoiceStatus;
use App\Enums\TrxCode;
use App\Events\InvoiceFinalized;
use App\Events\InvoicePaid;
use App\Events\InvoiceVoided;
use App\Exceptions\CreditLimitExceededException;
use App\Models\CompanySetting;
use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Support\DocumentNumber;
use App\Support\MoneyMath;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class InvoiceService
{
    public function __construct(
        protected TaxCalculatorInterface $tax,
        protected ModuleRegistryInterface $modules,
    ) {}

    /** Recompute per-line discounts, tax fields and header totals through the PricingEngine, then save. */
    public function recalculate(Invoice $invoice): Invoice
    {
        $invoice->load(['customer', 'items.product']);
        $company = CompanySetting::current();
        $priced = $this->price($invoice);
        $trxCode = $invoice->trx_code ?? TrxCode::from($company->default_trx_code ?: '04');

        DB::transaction(function () use ($invoice, $priced, $trxCode) {
            foreach ($invoice->items->values() as $i => $item) {
                $line = $priced['lines'][$i];
                $item->update([
                    'unit_price' => $line['unit_price'],
                    'entered_unit_price' => $invoice->price_includes_tax ? $line['entered_unit_price'] : null,
                    'line_discount' => $line['line_discount'],
                    'invoice_discount_share' => $line['invoice_discount_share'],
                    'discount' => $line['discount'],
                    'tax_base' => $line['tax_base'],
                    'other_tax_base' => $line['other_tax_base'],
                    'vat_amount' => $line['vat_amount'],
                    'line_total' => $line['line_total'],
                ]);
            }

            $invoice->update([
                'trx_code' => $trxCode,
                'subtotal' => $priced['subtotal'],
                'discount_total' => $priced['discount_total'],
                'dpp_tax_base' => $priced['dpp_tax_base'],
                'other_tax_base' => $priced['other_tax_base'],
                'vat_rate' => $priced['vat_rate'],
                'vat_amount' => $priced['vat_amount'],
                'rounding_adjustment' => $priced['rounding_adjustment'],
                'grand_total' => $priced['grand_total'],
                'warnings_json' => $priced['warnings'] ?: null,
            ]);
        });

        return $invoice;
    }

    /** Run the PricingEngine for a saved invoice without writing anything. */
    public function price(Invoice $invoice): array
    {
        $invoice->loadMissing(['customer', 'items.product']);
        $company = CompanySetting::current();
        $customerTaxable = (bool) ($invoice->customer->is_taxable ?? true);

        $priced = app(PricingEngine::class)->price(
            $invoice->items->values()->map(fn (InvoiceItem $item) => [
                'qty' => (int) $item->qty,
                'unit_price' => (string) ($invoice->price_includes_tax ? ($item->entered_unit_price ?? $item->unit_price) : $item->unit_price),
                'discount_percent' => $item->discount_percent,
                'line_discount' => (string) ($item->line_discount ?? $item->discount ?? '0'),
                'taxable' => $customerTaxable && (bool) ($item->product->is_taxable ?? true),
                'cost' => $item->product?->buy_price_wac > 0 ? (string) $item->product->buy_price_wac : null,
            ])->all(),
            [
                'trx_code' => $invoice->trx_code ?? TrxCode::from($company->default_trx_code ?: '04'),
                'invoice_discount_type' => $invoice->invoice_discount_type,
                'invoice_discount_value' => $invoice->invoice_discount_value,
                'target_total' => $invoice->target_total,
                'price_includes_tax' => (bool) $invoice->price_includes_tax,
                'rounding_step' => $company->rounding_step,
                'rounding_mode' => $company->rounding_mode,
                'max_discount_percent' => $company->max_discount_percent,
            ],
        );
        $priced['warnings'] = [...$priced['warnings'], ...app(InvoiceAdvisor::class)->contextWarnings($invoice, $priced['grand_total'])];

        return $priced;
    }

    public function finalize(Invoice $invoice, bool $allowNegative = false, bool $overrideCreditLimit = false): Invoice
    {
        if (($invoice->status ?? InvoiceStatus::Draft) !== InvoiceStatus::Draft) {
            throw new DomainException("Invoice {$invoice->invoice_number} is not a draft and cannot be finalized again.");
        }
        if (! $invoice->items()->exists()) {
            throw new DomainException('Add at least one line before finalizing the invoice.');
        }

        DB::transaction(function () use ($invoice, $allowNegative, $overrideCreditLimit) {
            $this->recalculate($invoice);

            $limit = (string) $invoice->customer->credit_limit;
            if (! $overrideCreditLimit && MoneyMath::gt($limit, 0)) {
                $exposure = MoneyMath::add($invoice->customer->outstandingBalance(), $invoice->grand_total);
                if (MoneyMath::gt($exposure, $limit)) {
                    throw new CreditLimitExceededException(sprintf(
                        '%s would owe %s against a credit limit of %s. Collect payment first or override the limit.',
                        $invoice->customer->name,
                        MoneyMath::idr($exposure),
                        MoneyMath::idr($limit),
                    ));
                }
            }

            app(StockLedgerInterface::class)->deductForInvoice($invoice, $allowNegative);
            $invoice->refresh();
            $invoice->update([
                'status' => InvoiceStatus::Sent,
                'finalized_at' => now(),
                'template_snapshot_json' => app(DocumentTemplateLibrary::class)->forInvoice($invoice)->snapshot(),
            ]);
            app(JournalEngineInterface::class)->postFromInvoice($invoice);
        });

        DB::afterCommit(function () use ($invoice) {
            InvoiceFinalized::dispatch($invoice);
            activity()->performedOn($invoice)->log('finalized');
        });

        return $invoice->refresh();
    }

    public function recordPayment(Invoice $invoice, string $amount, ?string $date = null, string $method = 'bank_transfer', ?string $bankRef = null): Payment
    {
        $amount = MoneyMath::round($amount);

        $payment = DB::transaction(function () use ($invoice, $amount, $date, $method, $bankRef) {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, InvoiceStatus::open(), true)) {
                throw new DomainException("Invoice {$locked->invoice_number} is {$locked->status->getLabel()} and cannot take a payment.");
            }
            if (! MoneyMath::gt($amount, 0)) {
                throw new InvalidArgumentException('Payment amount must be greater than zero.');
            }
            $balance = $locked->balanceDue();
            if (MoneyMath::gt($amount, $balance)) {
                throw new InvalidArgumentException('Payment of '.MoneyMath::idr($amount).' exceeds the balance due of '.MoneyMath::idr($balance).'.');
            }

            $payment = $locked->payments()->create([
                'payment_date' => $date ?? today()->toDateString(),
                'amount' => $amount,
                'method' => $method,
                'bank_ref' => $bankRef,
                'status' => 'confirmed',
            ]);

            $paid = MoneyMath::add($locked->paid_amount, $amount);
            $status = match (true) {
                ! MoneyMath::lt($paid, $locked->grand_total) => InvoiceStatus::Paid,
                $locked->due_date->lt(today()) => InvoiceStatus::Overdue,
                default => InvoiceStatus::Partial,
            };
            $locked->update(['paid_amount' => $paid, 'status' => $status]);
            $payment->setRelation('invoice', $locked);

            app(JournalEngineInterface::class)->postFromPayment($payment);

            if ($status === InvoiceStatus::Paid) {
                DB::afterCommit(fn () => InvoicePaid::dispatch($locked));
            }

            return $payment;
        });

        $invoice->refresh();

        return $payment;
    }

    public function void(Invoice $invoice, ?string $reason = null): Invoice
    {
        if ($invoice->status === InvoiceStatus::Void) {
            throw new DomainException("Invoice {$invoice->invoice_number} is already void.");
        }
        if ($invoice->payments()->where('status', 'confirmed')->exists() || MoneyMath::gt($invoice->paid_amount, 0)) {
            throw new DomainException('This invoice has payments or credits. Issue a credit note instead of voiding it.');
        }

        DB::transaction(function () use ($invoice, $reason) {
            if ($invoice->isFinalized()) {
                app(StockLedgerInterface::class)->reverseForVoidInvoice($invoice);
                app(JournalEngineInterface::class)->reverseForSource($invoice, $reason);
            }
            $note = trim(($invoice->notes ?? '')."\nVoid: ".($reason ?: '-'));
            $invoice->update(['status' => InvoiceStatus::Void, 'notes' => $note]);
        });

        DB::afterCommit(function () use ($invoice, $reason) {
            InvoiceVoided::dispatch($invoice);
            activity()->performedOn($invoice)->withProperties(['reason' => $reason])->log('voided');
        });

        return $invoice;
    }

    /** New draft dated today with a new number and the same lines. */
    public function duplicate(Invoice $invoice): Invoice
    {
        $invoice->loadMissing(['items', 'customer']);
        $issue = today();

        return DB::transaction(function () use ($invoice, $issue) {
            $copy = $invoice->replicate([
                'invoice_number', 'status', 'issue_date', 'due_date', 'finalized_at', 'paid_amount',
                'cogs_total', 'nsfp_status', 'nsfp_number', 'created_by',
            ]);
            $copy->fill([
                'status' => InvoiceStatus::Draft,
                'issue_date' => $issue->toDateString(),
                'due_date' => $issue->copy()->addDays((int) $invoice->customer->payment_terms_days)->toDateString(),
                'paid_amount' => '0.00',
                'cogs_total' => '0.00',
                'nsfp_status' => 'unexported',
                'created_by' => auth()->id(),
            ]);
            InvoiceNumber::claim(null, $issue, fn (string $number) => $copy->forceFill(['invoice_number' => $number])->save());

            foreach ($invoice->items as $item) {
                $copy->items()->create($item->only(['product_id', 'batch_id', 'description', 'qty', 'unit_price', 'discount']));
            }

            return $this->recalculate($copy);
        });
    }

    /** @param array{delivery_date?: string, driver_name?: ?string, vehicle_plate?: ?string, status?: string, notes?: ?string} $data */
    public function createDeliveryNote(Invoice $invoice, array $data = []): DeliveryNote
    {
        if (! $this->modules->isEnabled('surat_jalan')) {
            throw new DomainException('The Surat Jalan module is turned off. Enable it in Module Manager.');
        }
        if (! $invoice->isFinalized() || $invoice->status === InvoiceStatus::Void) {
            throw new DomainException('Finalize the invoice before generating a Surat Jalan.');
        }

        $date = Carbon::parse($data['delivery_date'] ?? today());

        return $invoice->deliveryNotes()->create([
            'number' => DocumentNumber::next('delivery_note', $date),
            'delivery_date' => $date->toDateString(),
            'driver_name' => $data['driver_name'] ?? null,
            'vehicle_plate' => $data['vehicle_plate'] ?? null,
            'status' => $data['status'] ?? 'prepared',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    /** Sent / partially paid invoices past their due date become overdue. Returns the number updated. */
    public function markOverdue(): int
    {
        return Invoice::query()
            ->whereIn('status', [InvoiceStatus::Sent->value, InvoiceStatus::Partial->value])
            ->whereDate('due_date', '<', today())
            ->update(['status' => InvoiceStatus::Overdue->value, 'updated_at' => now()]);
    }

    public function whatsappUrl(Invoice $invoice): string
    {
        $invoice->loadMissing('customer');
        $company = CompanySetting::current();

        $phone = preg_replace('/\D+/', '', (string) $invoice->customer->phone);
        if (str_starts_with($phone, '0')) {
            $phone = '62'.substr($phone, 1);
        } elseif (str_starts_with($phone, '8')) {
            $phone = '62'.$phone;
        }

        $lines = array_filter([
            "Yth. {$invoice->customer->name},",
            "Invoice {$invoice->invoice_number}",
            'Total: '.MoneyMath::idr($invoice->grand_total),
            MoneyMath::gt($invoice->paid_amount, 0) ? 'Sisa tagihan: '.MoneyMath::idr($invoice->balanceDue()) : null,
            'Jatuh tempo: '.$invoice->due_date->format('d/m/Y'),
            $company->bank_account
                ? "Transfer ke {$company->bank_name} {$company->bank_account} a.n. {$company->bank_holder}"
                : null,
            "Terima kasih, {$company->name}",
        ]);

        return 'https://wa.me/'.$phone.'?text='.rawurlencode(implode("\n", $lines));
    }
}
