<?php

namespace App\Services;

use App\Contracts\StockLedgerInterface;
use App\Enums\InvoiceStatus;
use App\Enums\TrxCode;
use App\Models\Customer;
use App\Models\Invoice;
use App\Support\MoneyMath as M;

/** Soft warnings that need the database (customer, stock). They inform; they never block saving. */
class InvoiceAdvisor
{
    public function contextWarnings(Invoice $invoice, string $grandTotal): array
    {
        if (($invoice->status ?? InvoiceStatus::Draft) !== InvoiceStatus::Draft) {
            return [];
        }

        return $this->check(
            $invoice->customer,
            $invoice->warehouse_id,
            $invoice->items->map(fn ($i) => ['product_id' => $i->product_id, 'qty' => (int) $i->qty])->all(),
            $grandTotal,
            $invoice->trx_code,
        );
    }

    /** @param list<array{product_id: mixed, qty: int}> $items */
    public function check(?Customer $customer, mixed $warehouseId, array $items, string $grandTotal, TrxCode|string|null $code): array
    {
        $out = [];
        if ($customer) {
            $limit = (string) $customer->credit_limit;
            if (M::gt($limit, 0)) {
                $exposure = M::add($customer->outstandingBalance(), $grandTotal);
                if (M::gt($exposure, $limit)) {
                    $out[] = ['code' => 'credit_limit', 'level' => 'warning', 'message' => $customer->name.' would owe '.M::idr($exposure).' against a limit of '.M::idr($limit).'.'];
                }
            }
            $code = $code instanceof TrxCode ? $code : ($code ? TrxCode::tryFrom((string) $code) : null);
            if ($code !== TrxCode::Exempt && $customer->is_taxable && $customer->id_type === 'TIN' && blank($customer->npwp_16)) {
                $out[] = ['code' => 'npwp_missing', 'level' => 'warning', 'message' => $customer->name.' has no NPWP yet. The Faktur needs one (or a NIK).'];
            }
        }

        if ($warehouseId) {
            $ledger = app(StockLedgerInterface::class);
            $need = [];
            foreach ($items as $item) {
                if (filled($item['product_id'] ?? null)) {
                    $need[$item['product_id']] = ($need[$item['product_id']] ?? 0) + (int) $item['qty'];
                }
            }
            foreach ($need as $productId => $qty) {
                $available = $ledger->getAvailableStock((int) $productId, (int) $warehouseId);
                if ($qty > $available) {
                    $name = \App\Models\Product::query()->whereKey($productId)->value('sku');
                    $out[] = ['code' => 'stock_short', 'level' => 'warning', 'message' => "{$name}: {$qty} on the invoice, {$available} in stock."];
                }
            }
        }

        return $out;
    }
}
