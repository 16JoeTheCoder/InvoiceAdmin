<?php

namespace App\Services;

use App\Contracts\StockLedgerInterface;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Support\MoneyMath;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
    ): StockMovement {
        $type = StockMovementType::from($type);
        $productId = $product instanceof Product ? $product->getKey() : $product;

        return DB::transaction(function () use ($productId, $warehouseId, $qtyDelta, $type, $note, $reference, $unitCost, $batchId, $allowNegative) {
            $level = $this->lockLevel($productId, $warehouseId);
            $requested = abs($qtyDelta);
            $newQty = $level->qty_on_hand + $qtyDelta;
            if ($newQty < 0 && ! $allowNegative) {
                $sku = Product::query()->whereKey($productId)->value('sku');
                throw new InsufficientStockException("Not enough stock for {$sku}: {$level->qty_on_hand} on hand, {$requested} requested.");
            }
            $level->update(['qty_on_hand' => $newQty]);

            if ($batchId !== null) {
                $batch = ProductBatch::query()->whereKey($batchId)->lockForUpdate()->firstOrFail();
                $batchQty = $batch->qty_on_hand + $qtyDelta;
                if ($batchQty < 0 && ! $allowNegative) {
                    throw new InsufficientStockException("Not enough stock in DOT batch {$batch->dot_code}: {$batch->qty_on_hand} on hand, {$requested} requested.");
                }
                $batch->update(['qty_on_hand' => $batchQty]);
            }

            return StockMovement::query()->create([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'batch_id' => $batchId,
                'type' => $type,
                'qty_delta' => $qtyDelta,
                'unit_cost' => MoneyMath::round($unitCost ?? Product::query()->whereKey($productId)->value('buy_price_wac')),
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'note' => $note,
                'created_by' => auth()->id(),
            ]);
        });
    }

    public function receivePurchaseOrder(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            $status = PurchaseOrder::query()->whereKey($po->getKey())->lockForUpdate()->value('status');
            if (in_array($status, [PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled], true)) {
                throw new \DomainException("Purchase order {$po->number} is already {$status->value}.");
            }
            $po->load('items');

            foreach ($po->items as $item) {
                $cost = MoneyMath::gt($item->landed_unit_cost, 0) ? $item->landed_unit_cost : $item->unit_price;
                $this->blendWac($item->product_id, $item->qty, $cost);

                $batchId = $item->dot_code ? $this->batchFor($item->product_id, $po->warehouse_id, $item->dot_code)->getKey() : null;
                $this->adjustStock($item->product_id, $po->warehouse_id, $item->qty, StockMovementType::PoReceive->value, "PO {$po->number}", $po, $cost, $batchId);
                $item->update(['qty_received' => $item->qty]);
            }

            $po->update(['status' => PurchaseOrderStatus::Received, 'received_at' => now()]);
        });
    }

    public function deductForInvoice(Invoice $invoice, bool $allowNegative = false): void
    {
        DB::transaction(function () use ($invoice, $allowNegative) {
            $invoice->load('items');
            $cogs = [];
            foreach ($invoice->items as $item) {
                $unitCogs = MoneyMath::round(Product::query()->whereKey($item->product_id)->lockForUpdate()->value('buy_price_wac'));
                $this->adjustStock($item->product_id, $invoice->warehouse_id, -$item->qty, StockMovementType::InvoiceDeduct->value,
                    "Invoice {$invoice->invoice_number}", $invoice, $unitCogs, $item->batch_id, $allowNegative);
                $item->update(['unit_cogs' => $unitCogs]);
                $cogs[] = MoneyMath::mul($unitCogs, $item->qty);
            }
            $invoice->update(['cogs_total' => MoneyMath::sum($cogs)]);
        });
    }

    public function reverseForVoidInvoice(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice->load('items');
            foreach ($invoice->items as $item) {
                $this->restock($item->product_id, $invoice->warehouse_id, $item->qty, $item->unit_cogs, "Void {$invoice->invoice_number}", $invoice, $item->batch_id);
            }
        });
    }

    public function returnFromCreditNote(CreditNote $creditNote): void
    {
        DB::transaction(function () use ($creditNote) {
            $creditNote->load(['items.invoiceItem', 'invoice.items']);
            $cogs = [];
            foreach ($creditNote->items as $item) {
                $unitCogs = $item->unit_cogs;
                if (MoneyMath::isZero($unitCogs)) {
                    $source = $item->invoiceItem ?? $creditNote->invoice?->items->firstWhere('product_id', $item->product_id);
                    $unitCogs = MoneyMath::round($source?->unit_cogs);
                    $item->update(['unit_cogs' => $unitCogs]);
                }
                $this->restock($item->product_id, $creditNote->warehouse_id, $item->qty, $unitCogs, "Credit note {$creditNote->number}", $creditNote, $item->invoiceItem?->batch_id);
                $cogs[] = MoneyMath::mul($unitCogs, $item->qty);
            }
            $creditNote->update(['cogs_total' => MoneyMath::sum($cogs)]);
        });
    }

    public function transferStock(StockTransfer $transfer, string $stage): void
    {
        DB::transaction(function () use ($transfer, $stage) {
            $transfer->load('items.batch');
            $expected = match ($stage) {
                'ship' => 'draft',
                'receive' => 'in_transit',
                default => throw new \InvalidArgumentException("Unknown transfer stage {$stage}."),
            };
            $status = StockTransfer::query()->whereKey($transfer->getKey())->lockForUpdate()->value('status');
            if ($status !== $expected) {
                throw new \DomainException("Transfer {$transfer->number} is {$status}; it must be {$expected} to {$stage}.");
            }

            foreach ($transfer->items as $item) {
                if ($stage === 'ship') {
                    $this->adjustStock($item->product_id, $transfer->from_warehouse_id, -$item->qty, StockMovementType::TransferOut->value,
                        "Transfer {$transfer->number}", $transfer, null, $item->batch_id);

                    continue;
                }
                $batchId = $item->batch?->dot_code
                    ? $this->batchFor($item->product_id, $transfer->to_warehouse_id, $item->batch->dot_code)->getKey()
                    : null;
                $this->adjustStock($item->product_id, $transfer->to_warehouse_id, $item->qty, StockMovementType::TransferIn->value,
                    "Transfer {$transfer->number}", $transfer, null, $batchId);
            }

            $transfer->update($stage === 'ship'
                ? ['status' => 'in_transit', 'shipped_at' => now()]
                : ['status' => 'received', 'received_at' => now()]);
        });
    }

    public function getAvailableStock(int $productId, ?int $warehouseId = null): int
    {
        return (int) StockLevel::query()
            ->where('product_id', $productId)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->sum(DB::raw('qty_on_hand - qty_reserved'));
    }

    /** DOT WWYY → [week, year, Monday of that ISO week]; null when the code is not a valid week. */
    public static function parseDot(string $dot): ?array
    {
        if (! preg_match('/^(\d{2})(\d{2})$/', $dot, $m) || (int) $m[1] < 1 || (int) $m[1] > 53) {
            return null;
        }
        $week = (int) $m[1];
        $year = 2000 + (int) $m[2];

        return [$week, $year, CarbonImmutable::now()->setISODate($year, $week, 1)->startOfDay()];
    }

    private function lockLevel(int $productId, int $warehouseId): StockLevel
    {
        $level = StockLevel::query()->firstOrCreate(['product_id' => $productId, 'warehouse_id' => $warehouseId]);

        return StockLevel::query()->whereKey($level->getKey())->lockForUpdate()->firstOrFail();
    }

    /** Return goods at their snapshotted cost and fold that cost back into the WAC. */
    private function restock(int $productId, int $warehouseId, int $qty, string $unitCost, string $note, Model $reference, ?int $batchId): void
    {
        $this->blendWac($productId, $qty, $unitCost);
        $this->adjustStock($productId, $warehouseId, $qty, StockMovementType::ReturnIn->value, $note, $reference, $unitCost, $batchId);
    }

    /** new_wac = (on_hand_all_wh × old_wac + qty × unit_cost) / (on_hand_all_wh + qty), computed before the stock increase. */
    private function blendWac(int $productId, int $qty, string $unitCost): void
    {
        $product = Product::query()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $onHand = max(0, (int) StockLevel::query()->where('product_id', $productId)->sum('qty_on_hand'));
        $totalQty = $onHand + $qty;
        $wac = $totalQty <= 0
            ? MoneyMath::round($unitCost)
            : MoneyMath::div(MoneyMath::add(MoneyMath::mul($product->buy_price_wac, $onHand), MoneyMath::mul($unitCost, $qty)), $totalQty);

        $product->update(['buy_price_wac' => $wac]);
    }

    private function batchFor(int $productId, int $warehouseId, string $dot): ProductBatch
    {
        [$week, $year, $date] = self::parseDot($dot) ?? [null, null, null];

        return ProductBatch::query()->firstOrCreate(
            ['product_id' => $productId, 'warehouse_id' => $warehouseId, 'dot_code' => $dot],
            ['mfg_week' => $week, 'mfg_year' => $year, 'mfg_date' => $date, 'qty_on_hand' => 0],
        );
    }
}
