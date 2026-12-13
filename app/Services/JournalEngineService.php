<?php

namespace App\Services;

use App\Contracts\JournalEngineInterface;
use App\Models\CreditNote;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use Illuminate\Database\Eloquent\Model;

/** PHASE 0 STUB: replaced by its owning subagent. */
class JournalEngineService implements JournalEngineInterface
{
    public function postFromInvoice(Invoice $invoice): ?JournalEntry
    {
        throw new \LogicException('JournalEngineService::postFromInvoice not implemented yet (Phase 1 stub).');
    }

    public function postFromPayment(Payment $payment): ?JournalEntry
    {
        throw new \LogicException('JournalEngineService::postFromPayment not implemented yet (Phase 1 stub).');
    }

    public function postFromPurchaseOrder(PurchaseOrder $po): ?JournalEntry
    {
        throw new \LogicException('JournalEngineService::postFromPurchaseOrder not implemented yet (Phase 1 stub).');
    }

    public function postFromCreditNote(CreditNote $creditNote): ?JournalEntry
    {
        throw new \LogicException('JournalEngineService::postFromCreditNote not implemented yet (Phase 1 stub).');
    }

    public function postFromExpense(Expense $expense): ?JournalEntry
    {
        throw new \LogicException('JournalEngineService::postFromExpense not implemented yet (Phase 1 stub).');
    }

    public function reverseEntry(JournalEntry $entry, ?string $reason = null): JournalEntry
    {
        throw new \LogicException('JournalEngineService::reverseEntry not implemented yet (Phase 1 stub).');
    }

    public function reverseForSource(Model $source, ?string $reason = null): void
    {
        throw new \LogicException('JournalEngineService::reverseForSource not implemented yet (Phase 1 stub).');
    }

    public function assertBalanced(iterable $lines): void
    {
        throw new \LogicException('JournalEngineService::assertBalanced not implemented yet (Phase 1 stub).');
    }
}
