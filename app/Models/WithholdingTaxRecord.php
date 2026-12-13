<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WithholdingTaxRecord extends Model
{
    protected $table = 'withholding_tax_records';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'withholding_date' => 'date',
            'document_date' => 'date',
            'dpp' => 'decimal:2',
            'rate' => 'decimal:2',
            'pph_amount' => 'decimal:2',
        ];
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
