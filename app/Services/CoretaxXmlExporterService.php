<?php

namespace App\Services;

use App\Contracts\CoretaxXmlExporterInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Enums\InvoiceStatus;
use App\Enums\TrxCode;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Support\MoneyMath;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CoretaxXmlExporterService implements CoretaxXmlExporterInterface
{
    public function __construct(private TaxCalculatorInterface $tax) {}

    public function validateInvoices(iterable $invoices): array
    {
        $invoices = $this->load($invoices);
        $companyErrors = $this->companyErrors(CompanySetting::current());
        $errors = [];

        foreach ($invoices as $invoice) {
            $list = [...$companyErrors, ...$this->invoiceErrors($invoice)];
            if ($list !== []) {
                $errors[$invoice->id] = $list;
            }
        }

        return $errors;
    }

    public function generateTaxInvoiceBulkXml(iterable $invoices, bool $markExported = true): string
    {
        $invoices = $this->load($invoices);
        if ($errors = $this->validateInvoices($invoices)) {
            $first = reset($errors);
            throw new \DomainException(count($errors).' invoice(s) fail Coretax validation: '.$first[0]);
        }

        $company = CompanySetting::current();
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElement('TaxInvoiceBulk'));
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $this->text($root, 'TIN', $company->npwp_16);
        $list = $root->appendChild($doc->createElement('ListOfTaxInvoice'));

        foreach ($invoices as $invoice) {
            $this->appendInvoice($list, $invoice, (string) $company->nitku_22);
        }

        $xml = $doc->saveXML();

        if ($markExported) {
            DB::transaction(fn () => Invoice::query()->whereKey($invoices->modelKeys())->update(['nsfp_status' => 'exported']));
            $invoices->each(fn (Invoice $i) => $i->nsfp_status = 'exported');
        }

        return $xml;
    }

    /** @return list<string> */
    public function companyErrors(CompanySetting $company): array
    {
        $errors = [];
        if (! $this->digits($company->npwp_16, 16)) {
            $errors[] = 'Company NPWP must be 16 digits — set it in Company Settings';
        }
        if (! $this->digits($company->nitku_22, 22)) {
            $errors[] = 'Company NITKU must be 22 digits — set it in Company Settings';
        }

        return $errors;
    }

    /** @return list<string> */
    private function invoiceErrors(Invoice $invoice): array
    {
        $errors = [];
        if (! $invoice->isFinalized() || $invoice->status === InvoiceStatus::Draft) {
            $errors[] = 'Invoice is not finalized';
        }
        if ($invoice->status === InvoiceStatus::Void) {
            $errors[] = 'Invoice is void';
        }
        if (! $invoice->trx_code instanceof TrxCode) {
            $errors[] = 'Transaction code must be 04, 01 or 08';
        }

        $customer = $invoice->customer;
        $idType = strtoupper((string) ($customer?->id_type ?: 'TIN'));
        if ($customer === null) {
            $errors[] = 'Invoice has no customer';
        } elseif ($idType === 'TIN') {
            if (! $this->digits($customer->npwp_16, 16)) {
                $errors[] = "Buyer NPWP must be 16 digits — edit customer {$customer->name}";
            }
            if (! $this->digits($customer->nitku_22, 22)) {
                $errors[] = "Buyer NITKU must be 22 digits — edit customer {$customer->name}";
            }
        } elseif (in_array($idType, ['NIK', 'PASSPORT'], true)) {
            if (blank($customer->id_number)) {
                $errors[] = "Buyer {$idType} number is missing — edit customer {$customer->name}";
            }
        } else {
            $errors[] = "Buyer ID type {$idType} is not supported (TIN, NIK or PASSPORT)";
        }

        if ($invoice->items->isEmpty()) {
            $errors[] = 'Invoice has no line items';
        }
        foreach ($invoice->items as $item) {
            $unit = (string) $item->product?->unit_code_um;
            if (! preg_match('/^UM\.\d{4}$/', $unit)) {
                $name = $item->product?->sku ?? "line {$item->id}";
                $errors[] = "Unit code for {$name} must look like UM.0018 — edit the product";
            }
        }

        if ($invoice->trx_code instanceof TrxCode && $invoice->items->isNotEmpty()) {
            $totals = $this->tax->calculateInvoiceTotals($invoice->items->map(fn ($item) => [
                'qty' => $item->qty,
                'unit_price' => (string) $item->unit_price,
                'discount' => (string) $item->discount,
                'taxable' => (bool) ($item->product?->is_taxable ?? true),
            ]), $invoice->trx_code);
            if (! MoneyMath::eq($totals['other_tax_base'], $invoice->other_tax_base)) {
                $errors[] = 'DPP Nilai Lain '.MoneyMath::plain($invoice->other_tax_base).' does not match recomputed '.$totals['other_tax_base'].' — recalculate the invoice';
            }
            if (! MoneyMath::eq($totals['vat_amount'], $invoice->vat_amount)) {
                $errors[] = 'PPN '.MoneyMath::plain($invoice->vat_amount).' does not match recomputed '.$totals['vat_amount'].' — recalculate the invoice';
            }
        }

        return $errors;
    }

    private function appendInvoice(\DOMNode $list, Invoice $invoice, string $sellerNitku): void
    {
        $node = $list->appendChild($list->ownerDocument->createElement('TaxInvoice'));
        $customer = $invoice->customer;
        $idType = strtoupper((string) ($customer->id_type ?: 'TIN'));
        $isTin = $idType === 'TIN';

        $this->text($node, 'TaxInvoiceDate', $invoice->issue_date->format('Y-m-d'));
        $this->text($node, 'TaxInvoiceOpt', 'Normal');
        $this->text($node, 'TrxCode', $invoice->trx_code->value);
        foreach (['AddInfo', 'CustomDoc', 'CustomDocMonthYear'] as $empty) {
            $this->text($node, $empty, null);
        }
        $this->text($node, 'RefDesc', $invoice->invoice_number);
        $this->text($node, 'FacilityStamp', null);
        $this->text($node, 'SellerIDTKU', $sellerNitku);
        $this->text($node, 'BuyerTin', $isTin ? $customer->npwp_16 : '0000000000000000');
        $this->text($node, 'BuyerDocument', match ($idType) {
            'NIK' => 'National ID',
            'PASSPORT' => 'Passport',
            default => 'TIN',
        });
        $this->text($node, 'BuyerCountry', 'IDN');
        $this->text($node, 'BuyerDocumentNumber', $isTin ? '-' : $customer->id_number);
        $this->text($node, 'BuyerName', $customer->name);
        $this->text($node, 'BuyerAdress', $customer->address);
        $this->text($node, 'BuyerEmail', $customer->email);
        $this->text($node, 'BuyerIDTKU', $isTin ? $customer->nitku_22 : '000000');

        $goods = $node->appendChild($node->ownerDocument->createElement('ListOfGoodService'));
        $items = $invoice->items->values();
        $last = $items->count() - 1;
        $otherSoFar = [];
        $vatSoFar = [];
        $rate = $this->rate($invoice);

        foreach ($items as $i => $item) {
            if ($i === $last) {
                $other = MoneyMath::sub($invoice->other_tax_base, MoneyMath::sum($otherSoFar));
                $vat = MoneyMath::sub($invoice->vat_amount, MoneyMath::sum($vatSoFar));
            } else {
                $otherSoFar[] = $other = MoneyMath::plain($item->other_tax_base);
                $vatSoFar[] = $vat = MoneyMath::plain($item->vat_amount);
            }

            $line = $goods->appendChild($goods->ownerDocument->createElement('GoodService'));
            $this->text($line, 'Opt', 'A');
            $this->text($line, 'Code', '000000');
            $this->text($line, 'Name', $item->description ?: $item->product->name);
            $this->text($line, 'Unit', $item->product->unit_code_um);
            $this->text($line, 'Price', MoneyMath::plain($item->unit_price));
            $this->text($line, 'Qty', (string) $item->qty);
            $this->text($line, 'TotalDiscount', MoneyMath::plain($item->discount));
            $this->text($line, 'TaxBase', MoneyMath::plain($item->tax_base));
            $this->text($line, 'OtherTaxBase', MoneyMath::plain($other));
            $this->text($line, 'VATRate', $rate);
            $this->text($line, 'VAT', MoneyMath::plain($vat));
            $this->text($line, 'STLGRate', '0');
            $this->text($line, 'STLG', '0');
        }
    }

    private function rate(Invoice $invoice): string
    {
        if ($invoice->trx_code === TrxCode::Exempt) {
            return '0';
        }

        return rtrim(rtrim(MoneyMath::plain($invoice->vat_rate ?: '12'), '0'), '.');
    }

    private function text(\DOMNode $parent, string $name, ?string $value): DOMElement
    {
        $el = $parent->ownerDocument->createElement($name);
        if ($value !== null && $value !== '') {
            $el->appendChild($parent->ownerDocument->createTextNode($value));
        }
        $parent->appendChild($el);

        return $el;
    }

    private function digits(?string $value, int $length): bool
    {
        return (bool) preg_match('/^\d{'.$length.'}$/', (string) $value);
    }

    /** @return Collection<int, Invoice> */
    private function load(iterable $invoices): Collection
    {
        $collection = $invoices instanceof \Illuminate\Database\Eloquent\Collection
            ? $invoices
            : new \Illuminate\Database\Eloquent\Collection(is_array($invoices) ? $invoices : iterator_to_array($invoices, false));

        return $collection->loadMissing(['customer', 'items.product']);
    }
}
