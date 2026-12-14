<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Invoice extends Model
{
    use LogsActivity;

    protected $table = 'invoices';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        // A saved number that fits the pattern moves the counter past it (typed numbers teach the sequence).
        static::saved(function (Invoice $invoice): void {
            if (($invoice->wasRecentlyCreated || $invoice->wasChanged(['invoice_number', 'issue_date'])) && $invoice->issue_date) {
                \App\Support\InvoiceNumber::advance($invoice->invoice_number, $invoice->issue_date);
            }
        });
    }

    public function balanceDue(): string
    {
        return \App\Support\MoneyMath::sub($this->grand_total, $this->paid_amount);
    }

    public function isFinalized(): bool
    {
        return $this->finalized_at !== null;
    }

    protected function casts(): array
    {
        return [
            'status' => \App\Enums\InvoiceStatus::class,
            'trx_code' => \App\Enums\TrxCode::class,
            'issue_date' => 'date',
            'due_date' => 'date',
            'finalized_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'dpp_tax_base' => 'decimal:2',
            'other_tax_base' => 'decimal:2',
            'vat_rate' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cogs_total' => 'decimal:2',
            'custom_fields_json' => 'array',
            'invoice_discount_value' => 'decimal:4',
            'target_total' => 'decimal:2',
            'price_includes_tax' => 'boolean',
            'rounding_adjustment' => 'decimal:2',
            'template_snapshot_json' => 'array',
            'warnings_json' => 'array',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<SalesRep, $this> */
    public function salesRep(): BelongsTo
    {
        return $this->belongsTo(SalesRep::class);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<DocumentTemplate, $this> */
    public function documentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class);
    }

    /** @return HasMany<InvoiceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<DeliveryNote, $this> */
    public function deliveryNotes(): HasMany
    {
        return $this->hasMany(DeliveryNote::class);
    }

    /** @return HasMany<CreditNote, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
