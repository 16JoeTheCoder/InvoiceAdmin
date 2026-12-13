<?php

namespace App\Services;

use App\Contracts\CoretaxXmlExporterInterface;
use App\Models\Invoice;

/** PHASE 0 STUB: replaced by its owning subagent. */
class CoretaxXmlExporterService implements CoretaxXmlExporterInterface
{
    public function validateInvoices(iterable $invoices): array
    {
        throw new \LogicException('CoretaxXmlExporterService::validateInvoices not implemented yet (Phase 1 stub).');
    }

    public function generateTaxInvoiceBulkXml(iterable $invoices, bool $markExported = true): string
    {
        throw new \LogicException('CoretaxXmlExporterService::generateTaxInvoiceBulkXml not implemented yet (Phase 1 stub).');
    }
}
