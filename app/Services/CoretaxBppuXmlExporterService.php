<?php

namespace App\Services;

use App\Contracts\CoretaxBppuXmlExporterInterface;
use App\Models\WithholdingTaxRecord;

/** PHASE 0 STUB: replaced by its owning subagent. */
class CoretaxBppuXmlExporterService implements CoretaxBppuXmlExporterInterface
{
    public function validateRecords(iterable $records): array
    {
        throw new \LogicException('CoretaxBppuXmlExporterService::validateRecords not implemented yet (Phase 1 stub).');
    }

    public function generateBppuXml(iterable $records, bool $markExported = true): string
    {
        throw new \LogicException('CoretaxBppuXmlExporterService::generateBppuXml not implemented yet (Phase 1 stub).');
    }
}
