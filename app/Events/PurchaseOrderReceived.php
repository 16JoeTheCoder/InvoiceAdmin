<?php

namespace App\Events;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Events\Dispatchable;

/** Frozen domain event (Phase 0). Dispatched by S1 after goods receipt commits. */
class PurchaseOrderReceived
{
    use Dispatchable;

    public function __construct(public PurchaseOrder $purchaseOrder) {}
}
