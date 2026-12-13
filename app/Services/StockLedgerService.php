<?php

namespace App\Services;

use App\Contracts\StockLedgerInterface;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use Illuminate\Database\Eloquent\Model;

/** PHASE 0 STUB: replaced by its owning subagent. */
class StockLedgerService implements StockLedgerInterface
{
    public function adjustStock(
        Product|int $product,
        int $warehouseId,
        int $qtyDelta,
        string $type = 'adjustment',
        ?string $note = null,
        ?Model $reference = null,
        ?string $unitCost = null,
        ?int $batchId = null,
        bool $allowNegative = false,
    ): StockMovement
    {
        throw new \LogicException('StockLedgerService::adjustStock not implemented yet (Phase 1 stub).');
    }

    public function receivePurchaseOrder(PurchaseOrder $po): void
    {
        throw new \LogicException('StockLedgerService::receivePurchaseOrder not implemented yet (Phase 1 stub).');
    }

    public function deductForInvoice(Invoice $invoice, bool $allowNegative = false): void
    {
        throw new \LogicException('StockLedgerService::deductForInvoice not implemented yet (Phase 1 stub).');
    }

    public function reverseForVoidInvoice(Invoice $invoice): void
    {
        throw new \LogicException('StockLedgerService::reverseForVoidInvoice not implemented yet (Phase 1 stub).');
    }

    public function returnFromCreditNote(CreditNote $creditNote): void
    {
        throw new \LogicException('StockLedgerService::returnFromCreditNote not implemented yet (Phase 1 stub).');
    }

    public function transferStock(StockTransfer $transfer, string $stage): void
    {
        throw new \LogicException('StockLedgerService::transferStock not implemented yet (Phase 1 stub).');
    }

    public function getAvailableStock(int $productId, ?int $warehouseId = null): int
    {
        throw new \LogicException('StockLedgerService::getAvailableStock not implemented yet (Phase 1 stub).');
    }
}
