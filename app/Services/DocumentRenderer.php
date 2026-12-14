<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\TrxCode;
use App\Models\CompanySetting;
use App\Models\DeliveryNote;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\UiPreference;
use App\Support\MoneyMath as M;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;

/**
 * Turns an invoice + template into printable A4 pages.
 * A print pack is one PDF: invoice, invoice copy, then surat jalan and its copy two-up on one sheet.
 */
class DocumentRenderer
{
    public const PARTS = ['invoice' => 'Invoice', 'invoice_copy' => 'Invoice copy', 'sj' => 'Surat jalan + copy'];

    public function __construct(protected DocumentTemplateLibrary $library) {}

    /** Normalised, template-agnostic data for one invoice. */
    public function invoiceData(Invoice $invoice, ?DeliveryNote $note = null): array
    {
        $invoice->loadMissing(['customer', 'items.product', 'items.batch', 'deliveryNotes']);
        $note ??= $invoice->deliveryNotes->sortByDesc('id')->first();
        $customer = $invoice->customer;
        $issue = $invoice->issue_date;
        $days = $issue && $invoice->due_date ? $issue->diffInDays($invoice->due_date) : 0;
        $isFull = $invoice->trx_code === TrxCode::Full;

        return [
            'number' => $invoice->invoice_number,
            'sj_number' => $note?->number ?? $invoice->invoice_number,
            'date' => $issue?->format('d/m/Y'),
            'sj_date' => ($note?->delivery_date ?? $issue)?->format('d/m/Y'),
            'due_date' => $invoice->due_date?->format('d/m/Y'),
            'terms' => $days <= 0 ? 'CBD' : "Net {$days}",
            'trx_code' => $invoice->trx_code?->value,
            'status' => $invoice->status?->value ?? 'draft',
            'bill_to' => ['name' => $customer?->name, 'address' => $customer?->address, 'tax_id' => $customer?->npwp_16 ? 'NPWP '.$customer->npwp_16 : ($customer?->id_number ? $customer->id_type.' '.$customer->id_number : null), 'phone' => $customer?->phone],
            'ship_to' => ['name' => $customer?->name, 'address' => $customer?->address],
            'driver' => $note?->driver_name,
            'plate' => $note?->vehicle_plate,
            'items' => $invoice->items->values()->map(fn ($item, $i) => [
                'no' => $i + 1,
                'sku' => $item->product?->sku,
                'description' => $item->description ?: $item->product?->name,
                'dot' => $item->batch?->dot_code,
                'qty' => (int) $item->qty,
                'unit' => 'PCS',
                'price' => (string) ($invoice->price_includes_tax && $item->entered_unit_price ? $item->entered_unit_price : $item->unit_price),
                'discount' => (string) $item->discount,
                'total' => M::sub(M::mul((string) $item->unit_price, (string) $item->qty), (string) $item->line_discount),
            ])->all(),
            'totals' => [
                'subtotal' => (string) $invoice->subtotal,
                'discount' => (string) $invoice->discount_total,
                'discount_percent' => M::isZero($invoice->subtotal) ? null : rtrim(rtrim(M::round(M::of($invoice->discount_total)->multipliedBy(100)->dividedBy(M::of($invoice->subtotal), 2, \Brick\Math\RoundingMode::HalfUp)), '0'), '.'),
                'dpp' => (string) $invoice->dpp_tax_base,
                'other_tax_base' => (string) $invoice->other_tax_base,
                'other_tax_base_label' => $isFull ? 'DPP' : 'Other Tax Base',
                'vat' => (string) $invoice->vat_amount,
                'vat_rate' => rtrim(rtrim((string) $invoice->vat_rate, '0'), '.'),
                'rounding' => (string) ($invoice->rounding_adjustment ?? '0'),
                'grand_total' => (string) $invoice->grand_total,
                'paid' => (string) $invoice->paid_amount,
                'balance' => $invoice->balanceDue(),
            ],
            'notes' => $invoice->notes,
            'sj_notes' => $note?->notes,
            'total_qty' => (int) $invoice->items->sum('qty'),
        ];
    }

    /** Josef's sample invoice (VI-T-1127), used for template previews. */
    public static function sampleData(): array
    {
        return [
            'number' => 'VI-T-1127', 'sj_number' => 'VI-T-1127', 'date' => '03/06/2026', 'sj_date' => '03/06/2026', 'due_date' => '03/06/2026',
            'terms' => 'CBD', 'trx_code' => '04', 'status' => 'paid',
            'bill_to' => ['name' => 'SEKAWAN BAN', 'address' => "JL. Sultan Agung No,61 Medan Satria\nBEKASI", 'tax_id' => null, 'phone' => null],
            'ship_to' => ['name' => 'SEKAWAN BAN', 'address' => "JL. Sultan Agung No,61 Medan Satria\nBEKASI"],
            'driver' => null, 'plate' => null,
            'items' => [['no' => 1, 'sku' => 'KUM-2354519-PS71', 'description' => '235/45 R19 ECSTA PS71', 'dot' => '2226', 'qty' => 2, 'unit' => 'PCS', 'price' => '2950450.00', 'discount' => '295044.50', 'total' => '5900900.00']],
            'totals' => ['subtotal' => '5900900.00', 'discount' => '590089.00', 'discount_percent' => '10', 'dpp' => '5310811.00', 'other_tax_base' => '4868243.42', 'other_tax_base_label' => 'Other Tax Base', 'vat' => '584189.21', 'vat_rate' => '12', 'rounding' => '-0.21', 'grand_total' => '5895000.00', 'paid' => '5895000.00', 'balance' => '0.00'],
            'notes' => 'Ban diambil dari stock titip jual', 'sj_notes' => '*Pengiriman via Kurir Instant', 'total_qty' => 2,
        ];
    }

    /**
     * @param  list<string>  $parts  keys of self::PARTS
     */
    public function packHtml(array $doc, DocumentTemplate $invoiceTpl, ?DocumentTemplate $sjTpl, array $parts): string
    {
        $pages = [];
        $stamp = match ($doc['status']) {
            InvoiceStatus::Paid->value => 'PAID',
            InvoiceStatus::Void->value => 'VOID',
            InvoiceStatus::Draft->value => 'DRAFT',
            default => null,
        };
        foreach ($parts as $part) {
            $pages[] = match ($part) {
                'invoice' => ['kind' => 'invoice', 'tpl' => $invoiceTpl, 'copy' => null],
                'invoice_copy' => ['kind' => 'invoice', 'tpl' => $invoiceTpl, 'copy' => $invoiceTpl->setting('copy_label', 'COPY')],
                'sj' => ['kind' => 'sj', 'tpl' => $sjTpl ?? $this->library->defaultFor('surat_jalan'), 'copy' => null],
                default => null,
            };
        }

        return view('pdf.doc.pack', [
            'pages' => array_values(array_filter($pages)),
            'doc' => $doc,
            'stamp' => $stamp,
            'company' => CompanySetting::current(),
            'ui' => UiPreference::current(),
        ])->render();
    }

    public function pdf(string $html): string
    {
        return DomPdf::loadHTML($html)
            ->setPaper('a4')
            ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true, 'chroot' => base_path()])
            ->output();
    }

    /** One A4 PDF for a print job. */
    public function invoicePack(Invoice $invoice, array $parts = ['invoice', 'invoice_copy', 'sj']): string
    {
        $sjTpl = $this->library->defaultFor('surat_jalan');

        return $this->pdf($this->packHtml($this->invoiceData($invoice), $this->library->forInvoice($invoice), $sjTpl, $parts));
    }
}
