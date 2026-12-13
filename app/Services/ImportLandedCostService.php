<?php

namespace App\Services;

use App\Contracts\ImportLandedCostInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Enums\LandedCostType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Support\MoneyMath;
use Illuminate\Support\Facades\DB;

class ImportLandedCostService implements ImportLandedCostInterface
{
    /** Spread every capitalisable landed cost (all but PPh 22) over the PO lines and snapshot landed_unit_cost. Idempotent: overwrites. */
    public function allocateToPurchaseOrder(PurchaseOrder $po): void
    {
        if (! app(ModuleRegistryInterface::class)->isEnabled('import_landed_cost')) {
            return;
        }

        DB::transaction(function () use ($po) {
            $po->load(['items.product', 'landedCosts']);
            $items = $po->items->keyBy('id');

            foreach ($items as $item) {
                $item->line_total = MoneyMath::mul($item->qty, $item->unit_price);
            }

            $alloc = $items->map(fn () => '0.00')->all();
            foreach ($po->landedCosts as $cost) {
                // PPh 22 import is a prepaid, creditable income tax: it is booked to PPh 22 Dibayar Dimuka, never capitalised into stock cost.
                if ($cost->type === LandedCostType::Pph22Import) {
                    continue;
                }
                $parts = MoneyMath::allocate($cost->amount, $this->weights($items->all(), $cost->allocation_method));
                foreach ($parts as $id => $part) {
                    $alloc[$id] = MoneyMath::add($alloc[$id], $part);
                }
            }

            foreach ($items as $id => $item) {
                $item->landed_cost_alloc = $alloc[$id];
                $item->landed_unit_cost = MoneyMath::div(MoneyMath::add($item->line_total, $alloc[$id]), $item->qty);
                $item->save();
            }

            $po->landed_cost_total = MoneyMath::sum($po->landedCosts->pluck('amount'));
            $po->save();
        });
    }

    /**
     * @param  array<int, PurchaseOrderItem>  $items
     * @return array<int, string>
     */
    private function weights(array $items, ?string $method): array
    {
        $byQty = array_map(fn (PurchaseOrderItem $i) => (string) $i->qty, $items);

        return match ($method) {
            'qty' => $byQty,
            'weight' => $this->byWeight($items) ?? $byQty,
            default => array_map(fn (PurchaseOrderItem $i) => (string) $i->line_total, $items),
        };
    }

    /**
     * @param  array<int, PurchaseOrderItem>  $items
     * @return array<int, string>|null null when every product weighs 0
     */
    private function byWeight(array $items): ?array
    {
        $weights = array_map(fn (PurchaseOrderItem $i) => (string) MoneyMath::of($i->qty)->multipliedBy(MoneyMath::of($i->product?->weight_kg)), $items);

        foreach ($weights as $w) {
            if (! MoneyMath::isZero($w)) {
                return $weights;
            }
        }

        return null;
    }
}
