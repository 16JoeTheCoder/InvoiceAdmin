<?php

namespace App\Contracts;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use Illuminate\Database\Eloquent\Model;

/**
 * The only writer of stock_levels, product_batches.qty_on_hand and stock_movements.
 * Every method runs in a DB transaction and locks stock_levels rows (lockForUpdate).
 */
interface StockLedgerInterface
{
    /**
     * Apply a signed quantity change and append an immutable movement row.
     *
     * @throws \App\Exceptions\InsufficientStockException when the result would be negative and $allowNegative is false
     */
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
    ): StockMovement;

    /**
     * Receive every PO line into the PO warehouse: stock up, WAC recalculated with
     * landed_unit_cost (falls back to unit_price), DOT batch created when dot_code is set,
     * qty_received filled, status => received, received_at set.
     */
    public function receivePurchaseOrder(PurchaseOrder $po): void;

    /** Deduct invoice lines from the invoice warehouse (and batch if set); snapshots unit_cogs + invoice.cogs_total. */
    public function deductForInvoice(Invoice $invoice, bool $allowNegative = false): void;

    /** Put a voided invoice's goods back at their snapshotted unit_cogs. */
    public function reverseForVoidInvoice(Invoice $invoice): void;

    /** Restock credit note lines (type return_in) at their unit_cogs; fills credit_note.cogs_total. */
    public function returnFromCreditNote(CreditNote $creditNote): void;

    /** $stage 'ship' => transfer_out from source (status in_transit); 'receive' => transfer_in at destination (status received). */
    public function transferStock(StockTransfer $transfer, string $stage): void;

    /** qty_on_hand - qty_reserved, summed over warehouses when $warehouseId is null. */
    public function getAvailableStock(int $productId, ?int $warehouseId = null): int;
}
