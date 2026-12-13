<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Product extends Model
{
    use LogsActivity;

    protected $table = 'products';

    protected $guarded = ['id'];

    public function totalStock(): int
    {
        return (int) $this->stockLevels()->sum('qty_on_hand');
    }

    protected function casts(): array
    {
        return [
            'buy_price_wac' => 'decimal:2',
            'sell_price_b2b' => 'decimal:2',
            'sell_price_b2c' => 'decimal:2',
            'weight_kg' => 'decimal:3',
            'is_taxable' => 'boolean',
            'active' => 'boolean',
            'custom_fields_json' => 'array',
        ];
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /** @return HasMany<StockLevel, $this> */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /** @return HasMany<ProductBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
