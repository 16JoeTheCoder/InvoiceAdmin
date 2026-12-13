<?php

namespace App\Services;

use App\Contracts\ImportLandedCostInterface;
use App\Models\PurchaseOrder;

/** PHASE 0 STUB: replaced by its owning subagent. */
class ImportLandedCostService implements ImportLandedCostInterface
{
    public function allocateToPurchaseOrder(PurchaseOrder $po): void
    {
        throw new \LogicException('ImportLandedCostService::allocateToPurchaseOrder not implemented yet (Phase 1 stub).');
    }
}
