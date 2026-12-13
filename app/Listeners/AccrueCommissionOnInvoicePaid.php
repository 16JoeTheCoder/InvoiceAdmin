<?php

namespace App\Listeners;

use App\Events\InvoicePaid;
use App\Services\CommercialFlowService;

class AccrueCommissionOnInvoicePaid
{
    public function __construct(private CommercialFlowService $commercial) {}

    public function handle(InvoicePaid $event): void
    {
        $this->commercial->accrueCommission($event->invoice);
    }
}
