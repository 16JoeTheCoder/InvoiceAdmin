<?php

namespace App\Contracts;

use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Model;

/**
 * Auto-posting double-entry engine. Every post* method returns null (and writes nothing)
 * when the double_entry_gl module is disabled. Entries reference their source via source_type/source_id.
 */
interface JournalEngineInterface
{
    public function postFromInvoice(Invoice $invoice): ?JournalEntry;

    public function postFromPayment(Payment $payment): ?JournalEntry;

    public function postFromPurchaseOrder(PurchaseOrder $po): ?JournalEntry;

    public function postFromCreditNote(CreditNote $creditNote): ?JournalEntry;

    public function postFromExpense(Expense $expense): ?JournalEntry;

    /** Mirror entry with debits/credits swapped; original marked reversed. */
    public function reverseEntry(JournalEntry $entry, ?string $reason = null): JournalEntry;

    /** Reverse every posted entry whose source is $source (used by invoice void). */
    public function reverseForSource(Model $source, ?string $reason = null): void;

    /**
     * @param  iterable<array{debit?: string|null, credit?: string|null}>  $lines
     *
     * @throws \App\Exceptions\UnbalancedJournalException
     */
    public function assertBalanced(iterable $lines): void;
}
