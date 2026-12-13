<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $table = 'customers';

    protected $guarded = ['id'];

    /** Outstanding receivable across finalized, unpaid invoices. */
    public function outstandingBalance(): string
    {
        $rows = $this->invoices()->whereIn('status', ['sent', 'partial', 'overdue'])->get(['grand_total', 'paid_amount']);

        return \App\Support\MoneyMath::sum($rows->map(fn ($i) => \App\Support\MoneyMath::sub($i->grand_total, $i->paid_amount)));
    }

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'is_taxable' => 'boolean',
            'custom_fields_json' => 'array',
        ];
    }

    /** @return BelongsTo<PriceList, $this> */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** @return BelongsTo<SalesRep, $this> */
    public function salesRep(): BelongsTo
    {
        return $this->belongsTo(SalesRep::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
