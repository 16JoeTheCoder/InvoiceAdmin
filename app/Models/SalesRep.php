<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesRep extends Model
{
    protected $table = 'sales_reps';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'commission_rate' => 'decimal:2',
            'commission_tiers_json' => 'array',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CommissionLedger, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(CommissionLedger::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
