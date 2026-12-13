<?php

namespace App\Contracts;

use App\Models\PurchaseOrder;

interface ImportLandedCostInterface
{
    /**
     * Spread every po_landed_costs row across PO items by its allocation_method (value|qty|weight),
     * writing purchase_order_items.landed_cost_alloc and landed_unit_cost
     * (= (line_total + alloc) / qty) and purchase_orders.landed_cost_total. Idempotent.
     */
    public function allocateToPurchaseOrder(PurchaseOrder $po): void;
}
