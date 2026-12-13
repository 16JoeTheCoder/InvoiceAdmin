<?php

namespace App\Contracts;

use App\Models\WithholdingTaxRecord;

interface CoretaxBppuXmlExporterInterface
{
    /**
     * @param  iterable<WithholdingTaxRecord>  $records
     * @return array<int, list<string>> record id => errors
     */
    public function validateRecords(iterable $records): array;

    /**
     * DJP Coretax e-Bupot Unifikasi (BPPU) bulk XML. When $markExported, sets status = exported.
     *
     * @param  iterable<WithholdingTaxRecord>  $records
     */
    public function generateBppuXml(iterable $records, bool $markExported = true): string;
}
