<?php

namespace App\Support;

/**
 * Catalogue of the optional ERP modules (19 from Phase 0, plus API access in Phase 2).
 * Core features (products, customers, invoices, payments, stock ledger, settings) are always on.
 */
final class ModuleCatalog
{
    public const PRESET_FULL = 'full';

    public const PRESET_MINIMAL = 'minimal';

    /** Start view for a new company: invoicing, stock, delivery notes and Coretax. */
    public const PRESET_ESSENTIALS = 'essentials';

    /** Modules kept ON in Minimal Mode (Invoicing + Stock + Coretax only). */
    public const MINIMAL_KEYS = ['coretax_faktur'];

    /** Modules kept ON in Essentials (Minimal plus printed delivery notes). */
    public const ESSENTIALS_KEYS = ['surat_jalan', 'coretax_faktur'];

    /** Heroicon per module, shown in the module store. */
    public const ICONS = [
        'warehouses_multi' => 'heroicon-o-building-office-2', 'stock_opname' => 'heroicon-o-clipboard-document-check',
        'stock_transfers' => 'heroicon-o-arrows-right-left', 'dot_batch_tracking' => 'heroicon-o-calendar-days',
        'import_landed_cost' => 'heroicon-o-globe-asia-australia', 'purchase_orders' => 'heroicon-o-shopping-cart',
        'quotations_so' => 'heroicon-o-document-text', 'credit_notes' => 'heroicon-o-receipt-refund',
        'price_lists' => 'heroicon-o-tag', 'sales_commissions' => 'heroicon-o-trophy', 'surat_jalan' => 'heroicon-o-truck',
        'klikbca_recon' => 'heroicon-o-building-library', 'double_entry_gl' => 'heroicon-o-book-open',
        'expenses_ap' => 'heroicon-o-banknotes', 'coretax_faktur' => 'heroicon-o-document-check',
        'coretax_bppu' => 'heroicon-o-document-minus', 'ppn_netting' => 'heroicon-o-scale',
        'backup_manager' => 'heroicon-o-circle-stack', 'custom_fields' => 'heroicon-o-adjustments-horizontal',
        'api_access' => 'heroicon-o-key',
    ];

    /** @return list<string> modules switched on by a preset */
    public static function presetKeys(string $preset): array
    {
        return match ($preset) {
            self::PRESET_FULL => self::keys(),
            self::PRESET_ESSENTIALS => self::ESSENTIALS_KEYS,
            self::PRESET_MINIMAL => self::MINIMAL_KEYS,
            default => throw new \InvalidArgumentException("Unknown preset {$preset}"),
        };
    }

    /** @return list<string> */
    public static function presets(): array
    {
        return [self::PRESET_ESSENTIALS, self::PRESET_MINIMAL, self::PRESET_FULL];
    }

    /**
     * @return array<string, array{name: string, category: string, description: string, depends_on: list<string>}>
     */
    public static function definitions(): array
    {
        return [
            'warehouses_multi' => ['name' => 'Multi-warehouse', 'category' => 'Inventory & Logistics', 'description' => 'Run stock across several warehouses (Jakarta HQ, Cikarang Hub).', 'depends_on' => []],
            'stock_opname' => ['name' => 'Stock opname', 'category' => 'Inventory & Logistics', 'description' => 'Rapid physical counts with variance preview and audited adjustments.', 'depends_on' => []],
            'stock_transfers' => ['name' => 'Stock transfers', 'category' => 'Inventory & Logistics', 'description' => 'Move stock between warehouses with printable transfer slips.', 'depends_on' => ['warehouses_multi']],
            'dot_batch_tracking' => ['name' => 'DOT batch tracking', 'category' => 'Inventory & Logistics', 'description' => 'Track tire manufacturing week/year and flag aging stock.', 'depends_on' => []],
            'import_landed_cost' => ['name' => 'Import landed cost', 'category' => 'Inventory & Logistics', 'description' => 'Allocate freight, duty and trucking into unit cost; PPh 22 is booked as prepaid tax.', 'depends_on' => ['purchase_orders']],
            'purchase_orders' => ['name' => 'Purchase orders', 'category' => 'Inventory & Logistics', 'description' => 'Supplier POs with goods receipt and weighted-average costing.', 'depends_on' => []],
            'quotations_so' => ['name' => 'Quotations & sales orders', 'category' => 'Sales & Commercial', 'description' => 'Penawaran to sales order to invoice in one click each.', 'depends_on' => []],
            'credit_notes' => ['name' => 'Credit notes', 'category' => 'Sales & Commercial', 'description' => 'Sales returns that restock goods and reverse receivables.', 'depends_on' => []],
            'price_lists' => ['name' => 'Dealer price lists', 'category' => 'Sales & Commercial', 'description' => 'OEM, distributor, gold dealer and retail price tiers.', 'depends_on' => []],
            'sales_commissions' => ['name' => 'Sales commissions', 'category' => 'Sales & Commercial', 'description' => 'Flat or tiered commission accrued when invoices are paid.', 'depends_on' => []],
            'surat_jalan' => ['name' => 'Surat jalan', 'category' => 'Sales & Commercial', 'description' => 'Delivery notes printed from finalized invoices.', 'depends_on' => []],
            'klikbca_recon' => ['name' => 'KlikBCA reconciliation', 'category' => 'Tax & Banking', 'description' => 'Import BCA mutation CSV and match credits to open invoices.', 'depends_on' => []],
            'double_entry_gl' => ['name' => 'Double-entry ledger', 'category' => 'Accounting & AP', 'description' => 'SAK-EMKM chart of accounts, auto journals and statements.', 'depends_on' => []],
            'expenses_ap' => ['name' => 'Expenses & payables', 'category' => 'Accounting & AP', 'description' => 'Operating expenses and vendor bills with PPh withholding.', 'depends_on' => []],
            'coretax_faktur' => ['name' => 'Coretax e-Faktur', 'category' => 'Tax & Banking', 'description' => 'Bulk Faktur Pajak XML export for DJP Coretax.', 'depends_on' => []],
            'coretax_bppu' => ['name' => 'Coretax e-Bupot (BPPU)', 'category' => 'Tax & Banking', 'description' => 'PPh 23 / 4(2) withholding slips as Coretax XML.', 'depends_on' => []],
            'ppn_netting' => ['name' => 'PPN netting', 'category' => 'Tax & Banking', 'description' => 'Input VAT register and monthly Kurang/Lebih Bayar summary.', 'depends_on' => []],
            'backup_manager' => ['name' => 'Backup manager', 'category' => 'Studio & Settings', 'description' => 'Download a database dump and media archive from the browser.', 'depends_on' => []],
            'custom_fields' => ['name' => 'Custom fields', 'category' => 'Studio & Settings', 'description' => 'Add your own fields to products, customers, invoices and expenses.', 'depends_on' => []],
            'api_access' => ['name' => 'API & AI access', 'category' => 'Studio & Settings', 'description' => 'Read-only API keys and an MCP endpoint so assistants and other tools can look things up.', 'depends_on' => [], 'default' => false],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }
}
