<?php

namespace App\Events;

use App\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;

/** Frozen domain event (Phase 0). Dispatched by InvoiceService (S3) after the DB transaction commits. */
class InvoiceFinalized
{
    use Dispatchable;

    public function __construct(public Invoice $invoice) {}
}
