<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PoLandedCost extends Model
{
    protected $table = 'po_landed_costs';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => \App\Enums\LandedCostType::class,
            'amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
