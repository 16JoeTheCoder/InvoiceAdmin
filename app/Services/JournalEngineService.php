<?php

namespace App\Services;

use App\Contracts\JournalEngineInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Enums\LandedCostType;
use App\Exceptions\UnbalancedJournalException;
use App\Models\Account;
use App\Models\BillPayment;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\InputVatRecord;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\VendorBill;
use App\Models\WithholdingTaxRecord;
use App\Support\DocumentNumber;
use App\Support\MoneyMath;
use Carbon\CarbonInterface;
use Database\Seeders\ChartOfAccountsSeeder as Coa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class JournalEngineService implements JournalEngineInterface
{
    public const PPH_RATES = ['pph23' => '2', 'pph4_2' => '10'];

    public const PPH_TAX_OBJECT = ['pph23' => '24-104-14', 'pph4_2' => '28-409-01'];

    public const PPH_LIABILITY = ['pph23' => Coa::UTANG_PPH23, 'pph4_2' => Coa::UTANG_PPH4_2];

    /** @var array<string, int> */
    protected array $accountIds = [];

    public function enabled(): bool
    {
        return app(ModuleRegistryInterface::class)->isEnabled('double_entry_gl');
    }

    public function postFromInvoice(Invoice $invoice): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }

        return $this->post("Penjualan {$invoice->invoice_number}", $invoice->issue_date, $invoice, [
            [Coa::PIUTANG, $invoice->grand_total, 0],
            [Coa::PENJUALAN, 0, $invoice->dpp_tax_base],
            [Coa::PPN_KELUARAN, 0, $invoice->vat_amount],
            // Commercial rounding: up = other income, down = other expense. Never touches DPP or PPN.
            [MoneyMath::gt($invoice->rounding_adjustment ?? 0, 0) ? Coa::PENDAPATAN_LAIN : Coa::BEBAN_LAIN, 0, $invoice->rounding_adjustment ?? 0, 'Pembulatan'],
            [Coa::HPP, $invoice->cogs_total, 0],
            [Coa::PERSEDIAAN, 0, $invoice->cogs_total],
        ]);
    }

    public function postFromPayment(Payment $payment): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }
        $payment->loadMissing('invoice');
        $cash = $payment->method === 'cash' ? Coa::KAS : Coa::BANK_BCA;

        return $this->post("Pelunasan {$payment->invoice?->invoice_number}", $payment->payment_date, $payment, [
            [$cash, $payment->amount, 0],
            [Coa::PIUTANG, 0, $payment->amount],
        ]);
    }

    public function postFromPurchaseOrder(PurchaseOrder $po): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }
        $po->loadMissing('landedCosts');
        $pph22 = MoneyMath::sum($po->landedCosts->filter(fn ($c) => $c->type === LandedCostType::Pph22Import)->pluck('amount'));
        $landed = MoneyMath::sum($po->landedCosts->pluck('amount'));

        return $this->post("Penerimaan {$po->number}", $po->received_at ?? $po->order_date, $po, [
            [Coa::PERSEDIAAN, MoneyMath::add($po->subtotal, MoneyMath::sub($landed, $pph22)), 0],
            [Coa::PPN_MASUKAN, $po->vat_amount, 0],
            [Coa::PPH22_PREPAID, $pph22, 0],
            [Coa::UTANG_USAHA, 0, MoneyMath::add($po->subtotal, $po->vat_amount)],
            [Coa::BIAYA_IMPOR_YMH, 0, $landed],
        ]);
    }

    public function postFromCreditNote(CreditNote $creditNote): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }

        return $this->post("Retur {$creditNote->number}", $creditNote->issue_date, $creditNote, [
            [Coa::RETUR_PENJUALAN, $creditNote->subtotal, 0],
            [Coa::PPN_KELUARAN, $creditNote->vat_amount, 0],
            [Coa::PIUTANG, 0, $creditNote->grand_total],
            [Coa::PERSEDIAAN, $creditNote->cogs_total, 0],
            [Coa::HPP, 0, $creditNote->cogs_total],
        ]);
    }

    public function postFromExpense(Expense $expense): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }
        $lines = [
            [(int) $expense->account_id, $expense->amount, 0],
            [Coa::PPN_MASUKAN, $expense->vat_amount, 0],
            [$expense->paid_from_account_id ? (int) $expense->paid_from_account_id : Coa::BANK_BCA, 0, $expense->net_paid],
        ];
        if ($expense->pph_type) {
            $lines[] = [self::PPH_LIABILITY[$expense->pph_type], 0, $expense->pph_amount];
        }

        return $this->post("Biaya {$expense->number}: {$expense->description}", $expense->expense_date, $expense, $lines);
    }

    /**
     * Supplier bill. When the linked PO was already posted on receipt (liability booked there),
     * only the PPh withholding is reclassed out of Utang Usaha.
     */
    public function postFromVendorBill(VendorBill $bill): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }
        $pph = $bill->pph_type ? [self::PPH_LIABILITY[$bill->pph_type], 0, $bill->pph_amount] : null;
        $poPosted = $bill->purchase_order_id && JournalEntry::query()
            ->where('source_type', (new PurchaseOrder)->getMorphClass())
            ->where('source_id', $bill->purchase_order_id)
            ->whereNull('reversal_of_id')->where('status', 'posted')->exists();

        if ($poPosted) {
            if ($pph === null || MoneyMath::isZero($bill->pph_amount)) {
                return null;
            }

            return $this->post("Tagihan {$bill->number} (PPh atas PO)", $bill->bill_date, $bill, [
                [Coa::UTANG_USAHA, $bill->pph_amount, 0],
                $pph,
            ]);
        }

        $lines = [
            [$bill->expense_account_id ? (int) $bill->expense_account_id : ($bill->purchase_order_id ? Coa::PERSEDIAAN : Coa::BEBAN_LAIN_LAIN), $bill->subtotal, 0],
            [Coa::PPN_MASUKAN, $bill->vat_amount, 0],
            [Coa::UTANG_USAHA, 0, $bill->grand_total],
        ];
        if ($pph) {
            $lines[] = $pph;
        }

        return $this->post("Tagihan {$bill->number}", $bill->bill_date, $bill, $lines);
    }

    public function postFromBillPayment(BillPayment $payment): ?JournalEntry
    {
        if (! $this->enabled()) {
            return null;
        }
        $payment->loadMissing('vendorBill');
        $cash = $payment->method === 'cash' ? Coa::KAS : Coa::BANK_BCA;

        return $this->post("Bayar tagihan {$payment->vendorBill?->number}", $payment->payment_date, $payment, [
            [Coa::UTANG_USAHA, $payment->amount, 0],
            [$cash, 0, $payment->amount],
        ]);
    }

    /** Journal + Bukti Potong draft + Pajak Masukan record for an expense or vendor bill (contract §5). */
    public function bookPurchaseDocument(Expense|VendorBill $doc): ?JournalEntry
    {
        return DB::transaction(function () use ($doc) {
            $doc->loadMissing('supplier');
            $entry = $doc instanceof Expense ? $this->postFromExpense($doc) : $this->postFromVendorBill($doc);
            $isExpense = $doc instanceof Expense;
            $date = Carbon::parse($isExpense ? $doc->expense_date : $doc->bill_date);
            $dpp = $isExpense ? $doc->amount : $doc->subtotal;
            $docNumber = $isExpense ? $doc->number : ($doc->supplier_invoice_ref ?: $doc->number);
            $name = $doc->supplier?->name ?? ($isExpense ? $doc->payee_name : null) ?? '-';

            if ($doc->pph_type && MoneyMath::gt($doc->pph_amount, 0)) {
                WithholdingTaxRecord::query()->firstOrCreate(
                    ['source_type' => $doc->getMorphClass(), 'source_id' => $doc->getKey()],
                    [
                        'pph_type' => $doc->pph_type,
                        'tax_object_code' => self::PPH_TAX_OBJECT[$doc->pph_type],
                        'period' => $date->format('Y-m'),
                        'withholding_date' => $date,
                        'recipient_id_type' => 'TIN',
                        'recipient_tin' => $doc->supplier?->npwp_16 ?: str_repeat('0', 16),
                        'recipient_nitku' => $doc->supplier?->nitku_22,
                        'recipient_name' => $name,
                        'dpp' => $dpp,
                        'rate' => $doc->pph_rate,
                        'pph_amount' => $doc->pph_amount,
                        'document_type' => 'Invoice',
                        'document_number' => $docNumber,
                        'document_date' => $date,
                    ],
                );
            }

            if (MoneyMath::gt($doc->vat_amount, 0)) {
                InputVatRecord::query()->firstOrCreate(
                    ['reference_type' => $doc->getMorphClass(), 'reference_id' => $doc->getKey()],
                    [
                        'source_type' => 'faktur',
                        'document_number' => $docNumber,
                        'document_date' => $date,
                        'period' => $date->format('Y-m'),
                        'supplier_id' => $doc->supplier_id,
                        'seller_npwp' => $doc->supplier?->npwp_16,
                        'seller_name' => $name,
                        'dpp' => $dpp,
                        'vat_amount' => $doc->vat_amount,
                    ],
                );
            }

            return $entry;
        });
    }

    /**
     * Manual adjusting journal.
     *
     * @param  list<array{account_id: int, debit?: string|null, credit?: string|null, memo?: string|null}>  $lines
     */
    public function postManual(string $description, CarbonInterface|string $date, array $lines): JournalEntry
    {
        return $this->post($description, $date, null, array_map(
            fn (array $l) => [(int) $l['account_id'], $l['debit'] ?? 0, $l['credit'] ?? 0, $l['memo'] ?? null],
            $lines,
        ));
    }

    public function reverseEntry(JournalEntry $entry, ?string $reason = null): JournalEntry
    {
        if ($entry->reversal_of_id !== null) {
            throw new \DomainException("{$entry->number} is itself a reversal and cannot be reversed.");
        }
        $existing = JournalEntry::query()->where('reversal_of_id', $entry->id)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($entry, $reason) {
            $entry->loadMissing('lines');
            $date = now()->max($entry->entry_date);
            $reversal = JournalEntry::query()->create([
                'number' => DocumentNumber::next('journal_entry', $date),
                'entry_date' => $date,
                'description' => mb_substr("Pembalik {$entry->number}".($reason ? ": {$reason}" : ''), 0, 255),
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
                'status' => 'posted',
                'reversal_of_id' => $entry->id,
                'total_debit' => $entry->total_credit,
                'total_credit' => $entry->total_debit,
                'created_by' => auth()->id(),
            ]);
            $reversal->lines()->createMany($entry->lines->map(fn ($l) => [
                'account_id' => $l->account_id,
                'memo' => $l->memo,
                'debit' => $l->credit,
                'credit' => $l->debit,
            ])->all());
            $entry->update(['status' => 'reversed']);

            return $reversal;
        });
    }

    public function reverseForSource(Model $source, ?string $reason = null): void
    {
        if (! $this->enabled()) {
            return;
        }
        JournalEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->whereNull('reversal_of_id')
            ->where('status', 'posted')
            ->get()
            ->each(fn (JournalEntry $e) => $this->reverseEntry($e, $reason));
    }

    public function assertBalanced(iterable $lines): void
    {
        $debits = [];
        $credits = [];
        foreach ($lines as $line) {
            $debits[] = data_get($line, 'debit') ?: '0';
            $credits[] = data_get($line, 'credit') ?: '0';
        }
        $debit = MoneyMath::sum($debits);
        $credit = MoneyMath::sum($credits);

        if (MoneyMath::isZero($debit) && MoneyMath::isZero($credit)) {
            throw new UnbalancedJournalException('Journal has no amounts: enter at least one debit and one credit.');
        }
        if (! MoneyMath::eq($debit, $credit)) {
            throw new UnbalancedJournalException(sprintf(
                'Journal is out of balance: debit %s, credit %s (difference %s).',
                MoneyMath::idr($debit, true), MoneyMath::idr($credit, true), MoneyMath::idr(MoneyMath::sub($debit, $credit), true),
            ));
        }
    }

    public function accountId(string $code): int
    {
        if (! isset($this->accountIds[$code])) {
            $id = Account::query()->where('code', $code)->value('id');
            if ($id === null) {
                (new Coa)->run();
                $id = Account::query()->where('code', $code)->value('id');
            }
            $this->accountIds[$code] = (int) $id;
        }

        return $this->accountIds[$code];
    }

    public function ensureChart(): void
    {
        if (! Account::query()->exists()) {
            (new Coa)->run();
            $this->accountIds = [];
        }
    }

    /**
     * @param  list<array{0: string|int, 1: mixed, 2: mixed, 3?: string|null}>  $lines  [account code|id, debit, credit, memo]
     */
    protected function post(string $description, CarbonInterface|string|null $date, ?Model $source, array $lines): JournalEntry
    {
        if ($source !== null) {
            $existing = JournalEntry::query()
                ->where('source_type', $source->getMorphClass())
                ->where('source_id', $source->getKey())
                ->whereNull('reversal_of_id')
                ->where('status', 'posted')
                ->first();
            if ($existing) {
                return $existing;
            }
        }
        $this->ensureChart();

        $rows = [];
        foreach ($lines as $line) {
            [$account, $debit, $credit] = $line;
            $net = MoneyMath::sub($debit ?: '0', $credit ?: '0');
            if (MoneyMath::isZero($net)) {
                continue;
            }
            $rows[] = [
                'account_id' => is_int($account) ? $account : $this->accountId($account),
                'memo' => $line[3] ?? null,
                'debit' => MoneyMath::gt($net, 0) ? $net : '0.00',
                'credit' => MoneyMath::lt($net, 0) ? MoneyMath::abs($net) : '0.00',
            ];
        }
        $this->assertBalanced($rows);
        $date = Carbon::parse($date ?? now());

        return DB::transaction(function () use ($description, $date, $source, $rows) {
            $entry = JournalEntry::query()->create([
                'number' => DocumentNumber::next('journal_entry', $date),
                'entry_date' => $date,
                'description' => mb_substr($description, 0, 255),
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'status' => 'posted',
                'total_debit' => MoneyMath::sum(array_column($rows, 'debit')),
                'total_credit' => MoneyMath::sum(array_column($rows, 'credit')),
                'created_by' => auth()->id(),
            ]);
            $entry->lines()->createMany($rows);

            return $entry;
        });
    }
}
