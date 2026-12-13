<?php

namespace App\Services;

use App\Contracts\CoretaxBppuXmlExporterInterface;
use App\Models\CompanySetting;
use App\Models\WithholdingTaxRecord;
use App\Support\MoneyMath;
use DOMDocument;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CoretaxBppuXmlExporterService implements CoretaxBppuXmlExporterInterface
{
    public function validateRecords(iterable $records): array
    {
        $company = CompanySetting::current();
        $companyErrors = [];
        if (! $this->digits($company->npwp_16, 16)) {
            $companyErrors[] = 'Company NPWP must be 16 digits — set it in Company Settings';
        }
        if (! $this->digits($company->nitku_22, 22)) {
            $companyErrors[] = 'Company NITKU must be 22 digits — set it in Company Settings';
        }

        $errors = [];
        foreach ($records as $record) {
            $list = [...$companyErrors, ...$this->recordErrors($record)];
            if ($list !== []) {
                $errors[$record->id] = $list;
            }
        }

        return $errors;
    }

    public function generateBppuXml(iterable $records, bool $markExported = true): string
    {
        $records = $records instanceof Collection ? $records : new Collection(is_array($records) ? $records : iterator_to_array($records, false));
        if ($errors = $this->validateRecords($records)) {
            $first = reset($errors);
            throw new \DomainException(count($errors).' record(s) fail BPPU validation: '.$first[0]);
        }

        $company = CompanySetting::current();
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElement('BpuBulk'));
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $this->text($root, 'TIN', $company->npwp_16);
        $list = $root->appendChild($doc->createElement('ListOfBpu'));

        foreach ($records as $record) {
            [$year, $month] = explode('-', $record->period) + [1 => '1'];
            $isNik = strtoupper((string) $record->recipient_id_type) === 'NIK';
            $bpu = $list->appendChild($doc->createElement('Bpu'));
            $this->text($bpu, 'TaxPeriodMonth', (string) (int) $month);
            $this->text($bpu, 'TaxPeriodYear', $year);
            $this->text($bpu, 'CounterpartTin', $record->recipient_tin);
            $this->text($bpu, 'IDPlaceOfBusinessActivityOfIncomeRecipient', $isNik ? $record->recipient_tin.'000000' : $record->recipient_nitku);
            $this->text($bpu, 'TaxCertificate', 'N/A');
            $this->text($bpu, 'TaxObjectCode', $record->tax_object_code);
            $this->text($bpu, 'TaxBase', MoneyMath::plain($record->dpp));
            $this->text($bpu, 'Rate', rtrim(rtrim(MoneyMath::plain($record->rate), '0'), '.'));
            $this->text($bpu, 'Document', $record->document_type ?: 'Invoice');
            $this->text($bpu, 'DocumentNumber', $record->document_number ?: '-');
            $this->text($bpu, 'DocumentDate', ($record->document_date ?? $record->withholding_date)->format('Y-m-d'));
            $this->text($bpu, 'IDPlaceOfBusinessActivity', $company->nitku_22);
            $this->text($bpu, 'WithholdingDate', $record->withholding_date->format('Y-m-d'));
        }

        $xml = $doc->saveXML();

        if ($markExported) {
            DB::transaction(fn () => WithholdingTaxRecord::query()->whereKey($records->modelKeys())->update(['status' => 'exported']));
            $records->each(fn (WithholdingTaxRecord $r) => $r->status = 'exported');
        }

        return $xml;
    }

    /** @return list<string> */
    private function recordErrors(WithholdingTaxRecord $record): array
    {
        $errors = [];
        $who = $record->recipient_name;
        if (strtoupper((string) $record->recipient_id_type) === 'NIK') {
            if (! $this->digits($record->recipient_tin, 16)) {
                $errors[] = "Recipient NIK must be 16 digits — edit {$who}";
            }
        } else {
            if (! $this->digits($record->recipient_tin, 16)) {
                $errors[] = "Recipient NPWP must be 16 digits — edit {$who}";
            }
            if (! $this->digits($record->recipient_nitku, 22)) {
                $errors[] = "Recipient NITKU must be 22 digits — edit {$who}";
            }
        }
        if (! preg_match('/^\d{2}-\d{3}-\d{2}$/', (string) $record->tax_object_code)) {
            $errors[] = 'Tax object code must look like 24-104-14';
        }
        if (! preg_match('/^\d{4}-\d{2}$/', (string) $record->period)) {
            $errors[] = 'Masa pajak must be YYYY-MM';
        }
        if (! MoneyMath::gt($record->dpp, 0)) {
            $errors[] = 'DPP must be greater than zero';
        }
        if (! MoneyMath::gt($record->rate, 0)) {
            $errors[] = 'Rate must be greater than zero';
        } elseif (! MoneyMath::eq($record->pph_amount, MoneyMath::percent($record->dpp, $record->rate))) {
            $errors[] = 'PPh '.MoneyMath::plain($record->pph_amount).' must equal DPP × rate ('.MoneyMath::percent($record->dpp, $record->rate).')';
        }
        if ($record->withholding_date === null) {
            $errors[] = 'Withholding date is missing';
        }

        return $errors;
    }

    private function text(\DOMNode $parent, string $name, ?string $value): void
    {
        $el = $parent->ownerDocument->createElement($name);
        if ($value !== null && $value !== '') {
            $el->appendChild($parent->ownerDocument->createTextNode($value));
        }
        $parent->appendChild($el);
    }

    private function digits(?string $value, int $length): bool
    {
        return (bool) preg_match('/^\d{'.$length.'}$/', (string) $value);
    }
}
