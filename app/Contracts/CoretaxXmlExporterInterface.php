<?php

namespace App\Contracts;

use App\Models\Invoice;

interface CoretaxXmlExporterInterface
{
    /**
     * @param  iterable<Invoice>  $invoices
     * @return array<int, list<string>> invoice id => human-readable errors (empty array = all valid)
     */
    public function validateInvoices(iterable $invoices): array;

    /**
     * DJP Coretax <TaxInvoiceBulk> XML. When $markExported, sets nsfp_status = exported.
     *
     * @param  iterable<Invoice>  $invoices
     */
    public function generateTaxInvoiceBulkXml(iterable $invoices, bool $markExported = true): string;
}
