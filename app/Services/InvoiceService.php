<?php

namespace App\Services;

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

    /** Recompute per-line tax fields and header totals from the items, then save. */
    public function recalculate(Invoice $invoice): Invoice
    {
        $invoice->load(['customer', 'items.product']);
        $customerTaxable = (bool) $invoice->customer->is_taxable;
        $trxCode = $invoice->trx_code ?? TrxCode::from(CompanySetting::current()->default_trx_code ?: '04');

        $totals = $this->tax->calculateInvoiceTotals(
            $invoice->items->map(fn (InvoiceItem $item) => [
                'qty' => (int) $item->qty,
                'unit_price' => (string) $item->unit_price,
                'discount' => (string) ($item->discount ?? '0'),
                'taxable' => $customerTaxable && (bool) $item->product->is_taxable,
            ])->all(),
            $trxCode,
        );

        DB::transaction(function () use ($invoice, $totals, $trxCode) {
            foreach ($invoice->items->values() as $i => $item) {
                $line = $totals['lines'][$i];
                $item->update([
                    'tax_base' => $line['tax_base'],
                    'other_tax_base' => $line['other_tax_base'],
                    'vat_amount' => $line['vat_amount'],
                    'line_total' => $line['line_total'],
                ]);
            }

            $invoice->update([
                'trx_code' => $trxCode,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'dpp_tax_base' => $totals['dpp_tax_base'],
                'other_tax_base' => $totals['other_tax_base'],
                'vat_rate' => $totals['vat_rate'],
                'vat_amount' => $totals['vat_amount'],
                'grand_total' => $totals['grand_total'],
            ]);
        });

        return $invoice;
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
            $invoice->update(['status' => InvoiceStatus::Sent, 'finalized_at' => now()]);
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
                'invoice_number' => DocumentNumber::next('invoice', $issue),
                'status' => InvoiceStatus::Draft,
                'issue_date' => $issue->toDateString(),
                'due_date' => $issue->copy()->addDays((int) $invoice->customer->payment_terms_days)->toDateString(),
                'paid_amount' => '0.00',
                'cogs_total' => '0.00',
                'nsfp_status' => 'unexported',
                'created_by' => auth()->id(),
            ])->save();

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
