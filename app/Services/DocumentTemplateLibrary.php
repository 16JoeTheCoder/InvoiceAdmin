<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use Illuminate\Support\Facades\Schema;

/** Ready-made templates and the lookup of which template prints a document. */
class DocumentTemplateLibrary
{
    public const INVOICE_COLUMNS = ['no' => 'No.', 'sku' => 'Code', 'description' => 'Item description', 'dot' => 'DOT', 'qty' => 'Qty', 'unit' => 'Unit', 'price' => 'Price', 'discount' => 'Discount', 'total' => 'Total'];

    public const SJ_COLUMNS = ['no' => 'No.', 'sku' => 'Code', 'description' => 'Nama Barang', 'dot' => 'DOT', 'qty' => 'Qty', 'unit' => 'Satuan', 'remark' => 'Keterangan'];

    public const TOTAL_ROWS = ['subtotal' => 'Subtotal', 'discount' => 'Discount', 'dpp' => 'Total (DPP)', 'other_tax_base' => 'Other Tax Base', 'vat' => 'Tax', 'rounding' => 'Rounding', 'grand_total' => 'Grand Total', 'paid' => 'Paid', 'balance' => 'Balance due'];

    /** @return array<string, array{name: string, type: string, settings: array, blocks: list<array{type: string, data: array}>}> */
    public static function presets(): array
    {
        $kairosNotes = "Tire produce in 2026 in Korea\nAll sales are final";

        return [
            'kairos' => [
                'name' => 'Kairos (faithful)',
                'type' => 'invoice',
                'settings' => ['accent' => '#1F4E86', 'number_format' => 'comma', 'currency_style' => 'accounting', 'font_size' => 9.5, 'copy_label' => 'COPY', 'decimals' => false],
                'blocks' => [
                    ['type' => 'header', 'data' => ['title' => 'INVOICE', 'tagline' => 'TIRE & VELG IMPORTER', 'show_contacts' => true, 'meta' => ['date', 'number', 'terms']]],
                    ['type' => 'parties', 'data' => ['bill_label' => 'Bill To:', 'ship_label' => 'Ship To:', 'show_ship_to' => true, 'show_tax_id' => false, 'band' => true]],
                    ['type' => 'items', 'data' => ['columns' => ['no', 'description', 'qty', 'price', 'total'], 'min_rows' => 9, 'grid' => true]],
                    ['type' => 'totals', 'data' => ['rows' => ['subtotal', 'discount', 'dpp', 'other_tax_base', 'vat', 'grand_total'], 'bank_title' => 'Billing Information', 'show_bank' => true, 'show_terbilang' => false, 'shade' => true]],
                    ['type' => 'stamp_notes', 'data' => ['show_stamp' => true, 'notes_title' => 'Notes:', 'notes' => $kairosNotes, 'signature_label' => 'Finance']],
                ],
            ],
            'classic' => [
                'name' => 'Classic Indonesian (with terbilang)',
                'type' => 'invoice',
                'settings' => ['accent' => '#1D5C45', 'number_format' => 'dot', 'currency_style' => 'plain', 'font_size' => 9.5, 'copy_label' => 'SALINAN', 'decimals' => true],
                'blocks' => [
                    ['type' => 'header', 'data' => ['title' => 'FAKTUR PENJUALAN', 'tagline' => '', 'show_contacts' => true, 'meta' => ['number', 'date', 'due_date', 'trx_code']]],
                    ['type' => 'parties', 'data' => ['bill_label' => 'Kepada:', 'ship_label' => 'Dikirim ke:', 'show_ship_to' => false, 'show_tax_id' => true, 'band' => false]],
                    ['type' => 'items', 'data' => ['columns' => ['no', 'sku', 'description', 'qty', 'price', 'discount', 'total'], 'min_rows' => 0, 'grid' => true]],
                    ['type' => 'totals', 'data' => ['rows' => ['subtotal', 'discount', 'dpp', 'other_tax_base', 'vat', 'rounding', 'grand_total', 'paid', 'balance'], 'bank_title' => 'Pembayaran', 'show_bank' => true, 'show_terbilang' => true, 'shade' => false]],
                    ['type' => 'stamp_notes', 'data' => ['show_stamp' => true, 'notes_title' => 'Catatan:', 'notes' => 'Pembayaran dianggap sah setelah dana diterima di rekening kami.', 'signature_label' => 'Hormat kami']],
                ],
            ],
            'minimal' => [
                'name' => 'Minimal modern',
                'type' => 'invoice',
                'settings' => ['accent' => '#0A0A0A', 'number_format' => 'dot', 'currency_style' => 'plain', 'font_size' => 9, 'copy_label' => 'COPY', 'decimals' => false],
                'blocks' => [
                    ['type' => 'header', 'data' => ['title' => 'Invoice', 'tagline' => '', 'show_contacts' => true, 'meta' => ['number', 'date', 'due_date']]],
                    ['type' => 'parties', 'data' => ['bill_label' => 'Billed to', 'ship_label' => 'Ship to', 'show_ship_to' => true, 'show_tax_id' => true, 'band' => false]],
                    ['type' => 'items', 'data' => ['columns' => ['description', 'qty', 'price', 'total'], 'min_rows' => 0, 'grid' => false]],
                    ['type' => 'totals', 'data' => ['rows' => ['subtotal', 'discount', 'other_tax_base', 'vat', 'rounding', 'grand_total'], 'bank_title' => 'Payment', 'show_bank' => true, 'show_terbilang' => false, 'shade' => false]],
                    ['type' => 'stamp_notes', 'data' => ['show_stamp' => false, 'notes_title' => '', 'notes' => '', 'signature_label' => '']],
                ],
            ],
            'compact' => [
                'name' => 'Compact B2B (DOT + discount)',
                'type' => 'invoice',
                'settings' => ['accent' => '#7E5000', 'number_format' => 'dot', 'currency_style' => 'plain', 'font_size' => 8.5, 'copy_label' => 'COPY', 'decimals' => false],
                'blocks' => [
                    ['type' => 'header', 'data' => ['title' => 'INVOICE', 'tagline' => '', 'show_contacts' => false, 'meta' => ['number', 'date', 'due_date', 'trx_code']]],
                    ['type' => 'parties', 'data' => ['bill_label' => 'Customer', 'ship_label' => 'Delivery', 'show_ship_to' => true, 'show_tax_id' => true, 'band' => false]],
                    ['type' => 'items', 'data' => ['columns' => ['no', 'sku', 'description', 'dot', 'qty', 'price', 'discount', 'total'], 'min_rows' => 0, 'grid' => true]],
                    ['type' => 'totals', 'data' => ['rows' => ['subtotal', 'discount', 'dpp', 'other_tax_base', 'vat', 'rounding', 'grand_total'], 'bank_title' => 'Transfer to', 'show_bank' => true, 'show_terbilang' => true, 'shade' => true]],
                ],
            ],
            'kairos_sj' => [
                'name' => 'Kairos surat jalan (two per page)',
                'type' => 'surat_jalan',
                'settings' => ['accent' => '#1F4E86', 'number_format' => 'comma', 'font_size' => 9, 'copy_label' => 'COPY', 'two_up' => true, 'unit_label' => 'PCS'],
                'blocks' => [
                    ['type' => 'header', 'data' => ['title' => 'SURAT JALAN', 'tagline' => '', 'show_contacts' => false, 'meta' => ['date', 'number'], 'compact' => true]],
                    ['type' => 'parties', 'data' => ['bill_label' => 'Kepada Yth,', 'ship_label' => '', 'show_ship_to' => false, 'show_tax_id' => false, 'band' => false, 'boxed' => true]],
                    ['type' => 'items', 'data' => ['columns' => ['no', 'description', 'qty', 'unit'], 'min_rows' => 2, 'grid' => true, 'total_qty' => true]],
                    ['type' => 'sj_footer', 'data' => ['remarks' => $kairosNotes, 'footer' => "Note: Barang Diterima Dalam Keadaan Baik/tidak cacat\nBarang yang sudah dibeli tidak dapat ditukar/dikembalikan", 'left_sign' => 'Penerima,', 'right_sign' => 'Hormat Kami,']],
                ],
            ],
        ];
    }

    /** Create the ready-made templates once (no-op when any exist). */
    public function ensureDefaults(): void
    {
        if (! Schema::hasTable('document_templates') || DocumentTemplate::query()->exists()) {
            return;
        }
        foreach (self::presets() as $key => $preset) {
            DocumentTemplate::query()->create([
                'name' => $preset['name'],
                'type' => $preset['type'],
                'source' => 'library',
                'blocks_json' => $preset['blocks'],
                'settings_json' => $preset['settings'] + ['preset' => $key],
                'is_default' => in_array($key, ['kairos', 'kairos_sj'], true),
            ]);
        }
    }

    public function defaultFor(string $type): DocumentTemplate
    {
        $this->ensureDefaults();

        return DocumentTemplate::query()->where('type', $type)->orderByDesc('is_default')->orderBy('id')->first()
            ?? $this->transient($type === 'surat_jalan' ? 'kairos_sj' : 'kairos');
    }

    /** The template an invoice prints with: its frozen snapshot once finalised, else its pick, else the default. */
    public function forInvoice(Invoice $invoice): DocumentTemplate
    {
        if ($invoice->template_snapshot_json) {
            return (new DocumentTemplate)->forceFill([
                'name' => $invoice->template_snapshot_json['name'] ?? 'Snapshot',
                'type' => 'invoice',
                'source' => $invoice->template_snapshot_json['source'] ?? 'builder',
                'blocks_json' => $invoice->template_snapshot_json['blocks_json'] ?? [],
                'sheet_json' => $invoice->template_snapshot_json['sheet_json'] ?? null,
                'settings_json' => $invoice->template_snapshot_json['settings_json'] ?? [],
            ]);
        }

        return ($invoice->document_template_id ? DocumentTemplate::query()->find($invoice->document_template_id) : null)
            ?? $this->defaultFor('invoice');
    }

    public function makeDefault(DocumentTemplate $template): void
    {
        DocumentTemplate::query()->where('type', $template->type)->update(['is_default' => false]);
        $template->update(['is_default' => true]);
    }

    public function transient(string $preset): DocumentTemplate
    {
        $p = self::presets()[$preset];

        return (new DocumentTemplate)->forceFill([
            'name' => $p['name'], 'type' => $p['type'], 'source' => 'library',
            'blocks_json' => $p['blocks'], 'settings_json' => $p['settings'] + ['preset' => $preset],
        ]);
    }
}
