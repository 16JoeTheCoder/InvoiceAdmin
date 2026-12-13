# V1 Verifier Report — Kairos ERP

Run on 2026-12-13. `php artisan test`: **81 passed** (70 module tests + 11 gate tests in `tests/Feature/KairosErpSmokeTest.php`, 383 gate assertions).

| # | Gate item | Result | Proven by |
|---|---|---|---|
| 1 | `migrate:fresh --seed` with `KairosDemoSeeder`; demo admin + Finance/Warehouse/Sales users | PASS | `test_gate_demo_seeder_runs_and_every_list_page_loads_for_admin`; manual run on `/tmp/kairos-demo.sqlite` |
| 1a | Every Filament list page (all resources with an index page) + every panel page + dashboard returns 200 for the demo admin | PASS | `test_gate_demo_seeder_runs_and_every_list_page_loads_for_admin` |
| 2a | Import PO + landed costs → allocation, landed unit cost, WAC blend, stock, DOT batches, balanced GL | PASS | `test_gate_po_with_landed_cost_receives_stock_and_blends_wac` |
| 2b | Quotation → SO → Invoice (code 04, DPP 10,000,000): other_tax_base 9166666.67, VAT 1100000.00, total 11100000.00, stock −10, balanced GL, activity log `finalized` | PASS | `test_gate_quotation_to_invoice_code_04_math_stock_gl_and_activity_log` |
| 2c | Document PDFs start with `%PDF-` (all 10 views: invoice, surat jalan, kwitansi, quotation, credit note, statement, price list, stock transfer, financial statement, tax summary) | PASS | `test_gate_every_document_pdf_renders` |
| 2d | Coretax Faktur XML has `<OtherTaxBase>9166666.67</OtherTaxBase>`, `<VAT>1100000.00</VAT>`; invoice becomes `exported` | PASS | `test_gate_coretax_faktur_xml_and_export_status` |
| 2e | Expense with PPh 23 → Bukti Potong record → BPPU XML (`BpuBulk`, 24-104-14), record `exported` | PASS | `test_gate_expense_pph23_creates_bppu_xml` |
| 2f | Void reversal: stock restored, journal reversed and mirrored, activity `voided` | PASS | `test_gate_void_reverses_stock_and_journal` |
| 2g | Credit note reversal: stock returned, receivable settled (status partial), balanced retur journal | PASS | `test_gate_credit_note_returns_stock_and_settles_receivable` |
| 2h | KlikBCA CSV import → suggest → reconcile → invoice paid, payment journal, commission accrued (2% of DPP) | PASS | `test_gate_klikbca_reconcile_pays_invoice_and_accrues_commission` |
| 2i | Module toggle `double_entry_gl` off → `JournalEntryResource::canAccess()`/`shouldRegisterNavigation()` false + HTTP 403; on → true + 200 | PASS | `test_gate_module_toggle_hides_and_forbids_journal_entries` |
| 2j | Custom field value persists through the Filament create and edit forms | PASS | `test_gate_custom_field_values_persist_through_the_form` |
| 3 | `vendor/bin/phpstan analyse` | NOT RUN | Lead: larastan/phpstan downloads from GitHub are blocked in the build VM. `phpstan.neon` (level 5) is committed; substitute checks passed: `php -l` on every file, autoload of every `app/` class |
| 4 | `php artisan route:list` | PASS | 86 routes, no errors |
| 4 | `npm run build` | PASS | run by Lead after integration |
| 5 | Browser QA (1440×900, 390×844, light/dark) | NOT RUN | Lead: no browser binary in the VM, installing Chromium is barred by the build prompt, and the cloud browser cannot reach 127.0.0.1. Substitute: live `php artisan serve` crawl of all 70 admin GET routes as the demo admin, all 200 (403 only on edit of finalized docs, by design), zero log errors; Impeccable static scan |

## Demo data (`database/seeders/KairosDemoSeeder.php`)

All data is fictitious and created through the real services (`PurchaseOrderActions::receive`, `StockLedgerService`, `CommercialFlowService`, `InvoiceService`, `BcaMutationService`, `ExpenseResource::createAndBook`, `VendorBillResource`, `JournalEngineService`), with `Carbon::setTestNow` per business day so dates, journals and commissions spread over the last 6 months. It holds 15 invoices (draft 1, sent 2, partial 1, paid 8, overdue 2, void 1), an import PO with freight, duty, trucking and PPh 22, a local PO and an open PO, DOT batches from 2024 (over 18 months) and 2026, a stock transfer to Cikarang Hub, 4 price lists, a flat and a tiered sales rep, 4 quotations (sent, draft, two converted), a posted credit note, KlikBCA mutations (2 reconciled, 1 open), PPh 4(2) and PPh 23 expenses, 2 vendor bills (1 paid) and an opening capital journal. A re-run leaves business data alone once invoices exist.

## Bugs fixed

None. No gate test failed against app code.

## Observation for Lead (not changed: frozen spec)

- PPh 22 import: `ImportLandedCostService` puts every landed cost, PPh 22 included, into `landed_unit_cost` and so into WAC/COGS (as `ModuleCatalog` describes). `JournalEngineService::postFromPurchaseOrder` books PPh 22 as prepaid tax (1-1600) and leaves it out of Persediaan. With a PPh 22 cost, the stock valuation and the GL inventory balance therefore diverge by the PPh 22 amount. One of the two should change.


## Lead follow-up

- PPh 22 fixed: `ImportLandedCostService` now skips `pph22_import` (it is creditable prepaid tax), so stock valuation and the GL inventory balance agree. Proven by `LeadIntegrationTest::test_lead_pph22_import_is_not_capitalised_into_stock_cost`. Full suite: 82 passed, 932 assertions.
