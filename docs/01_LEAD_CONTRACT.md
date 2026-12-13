# 01 — Lead Contract (FROZEN)

Stack actually installed: **Laravel 13.46**, **Filament 5.12** (Livewire 4.4, Tailwind 4), PHP 8.3, spatie/laravel-permission 8.6, spatie/laravel-activitylog 4.12, barryvdh/laravel-dompdf 3.1, openspout 4.33, brick/math 1.0, larastan (dev), gsap (npm). SQLite for dev/test, MySQL 8 in production.

## 0. Rules for every subagent

1. Edit ONLY your owned files (table §2). Everything in §1 is frozen: do not edit it. If you need a change in a frozen file, write it under "Requests to Lead" at the end of your final report.
2. Do not install packages, run `composer`/`npm install`, or touch `.env`, `database/database.sqlite`, `vite.config.js`, `composer.json`, `package.json`.
3. Never `migrate:fresh` the dev DB. Verify with your own test file `tests/Feature/S{n}*Test.php` (`use RefreshDatabase;`, sqlite :memory:) and `php -l`. Run `php artisan test --filter=S{n}` only.
4. Money: every arithmetic on money goes through `App\Support\MoneyMath` (strings in/out, HALF_UP). Never `+ - * /` on money, never `float`/`round()`/`number_format()` on money. Decimal casts return strings.
5. Lazy loading throws in non-production (`Model::preventLazyLoading`). Eager-load (`with()`, `loadMissing()`) in services, tables (`->modifyQueryUsing(fn ($q) => $q->with(...))`) and widgets.
6. Optional features: Resources/Pages/Widgets `use App\Traits\HasModuleToggle;` + `protected static ?string $moduleKey = '<key>';` (optional `protected static array $moduleRoles = ['Finance'];`). Widgets also add `public static function canView(): bool { return static::isModuleEnabled(); }`. Services check `app(ModuleRegistryInterface::class)->isEnabled($key)` before side effects of an optional module.
7. Navigation groups: use constants from `App\Support\NavGroup` (`EXECUTIVE`, `SALES`, `INVENTORY`, `ACCOUNTING`, `TAX`, `SETTINGS`). Property: `protected static string|\UnitEnum|null $navigationGroup = NavGroup::SALES;`
8. Money display: `App\Filament\Support\Money::column('grand_total', 'Total')` in tables, `Money::entry()` in infolists, `MoneyMath::idr()` elsewhere (`Rp 1.250.000`). Add class `kairos-num` to any number you render yourself.
9. PDFs: `App\Support\Pdf::render($view, $data)` returns bytes, `Pdf::download($view, $data, Pdf::filename($number, 'Invoice'))` for actions. Views `@extends('pdf.layout')` (sections: `title`, `doc_meta`, `content`; vars `$watermark`, `$watermarkTone='unpaid'`), use `@include('pdf._signature', [...])`. `$company` and `$ui` are injected. DejaVu Sans only, no remote assets.
10. Document numbers: `App\Support\DocumentNumber::next('invoice'|'delivery_note'|'quotation'|'sales_order'|'credit_note'|'purchase_order'|'stock_transfer'|'journal_entry'|'expense'|'vendor_bill', $date)`.
11. Design: read `DESIGN.md`. Operate mode, Filament standard controls, no card-in-card, no gradient text, no all-caps eyebrows, empty states with a real CTA. Add `data-gsap` hooks where DESIGN.md §7 says (`kpi`, `stagger`, `flip-grid`, `drawer`, `split`). For a celebration toast dispatch the browser event: `$this->dispatch('kairos:celebrate')` (Livewire) after finalize/reconcile.
12. Lean code. No speculative abstractions, no docblocks that repeat the code. Indonesian business terms in labels where staff expect them (Surat Jalan, Faktur Pajak, Kwitansi, Terbilang, Penawaran).

## 1. Frozen files (Lead-owned)

- Migrations `database/migrations/2026_12_13_0001..0004_*.php` (+ spatie permission/activity tables). Read them for exact columns.
- Models `app/Models/*.php` (40 models, `$guarded = ['id']`, casts + relations). `CompanySetting::current()`, `UiPreference::current()`, `Invoice::balanceDue()`, `Invoice::isFinalized()`, `Customer::outstandingBalance()`, `Product::totalStock()`. `StockMovement` is insert-only (update/delete throw). Activity log on Product, PurchaseOrder, Invoice.
- Enums `app/Enums`: `InvoiceStatus` (draft|sent|partial|paid|overdue|void, `::open()`), `TrxCode` (04|01|08), `StockMovementType`, `PurchaseOrderStatus` (draft|ordered|received|cancelled), `LandedCostType`.
- `app/Support/MoneyMath.php`, `ModuleCatalog.php`, `NavGroup.php`, `DocumentNumber.php`, `Pdf.php`; `app/Filament/Support/Money.php`; `resources/views/pdf/layout.blade.php`, `pdf/_signature.blade.php`.
- `app/Contracts/*` (signatures below), `app/Traits/HasModuleToggle.php`, `app/Exceptions/{InsufficientStock,UnbalancedJournal,CreditLimitExceeded}Exception.php`.
- `app/Events/{InvoiceFinalized,InvoicePaid,InvoiceVoided,PurchaseOrderReceived}.php` (public readonly model property). Listeners in `app/Listeners` are auto-discovered.
- `app/Services/ModuleRegistry.php`, `app/Services/TaxCalculatorService.php` (Lead implemented; PMK 131/2024 verified: DPP 10,000,000 code 04 → other 9,166,666.67, VAT 1,100,000.00, total 11,100,000.00).
- `app/Providers/*`, `app/Models/User.php` (HasRoles; never add `role(s)` column/method), `DESIGN.md`, this file.

Stub implementations exist for every bound service (they throw `LogicException`); the owner replaces the whole file.

## 2. Ownership (zero overlap)

| Owner | Files |
|---|---|
| S1 Inventory | `app/Services/StockLedgerService.php`, `app/Services/CatalogSpreadsheetService.php`, `app/Filament/Resources/{Warehouses,Products,Suppliers,PurchaseOrders,StockMovements}/**`, `app/Filament/Pages/StockOpnamePage.php` + `resources/views/filament/pages/stock-opname-page.blade.php`, `tests/Feature/S1*Test.php` |
| S2 Import & batches | `app/Services/ImportLandedCostService.php`, `app/Filament/Resources/{ProductBatches,StockTransfers}/**`, `resources/views/pdf/stock-transfer.blade.php`, `tests/Feature/S2*Test.php` |
| S3 Invoicing | `app/Services/{InvoiceService,TerbilangService,BcaMutationService}.php`, `app/Filament/Resources/{Customers,Invoices,Payments,DeliveryNotes}/**`, `app/Filament/Pages/BankReconciliationPage.php` + view, `resources/views/pdf/{invoice,surat-jalan,kwitansi}.blade.php`, `tests/Feature/S3*Test.php` |
| S4 Commercial | `app/Services/CommercialFlowService.php`, `app/Listeners/AccrueCommissionOnInvoicePaid.php`, `app/Filament/Resources/{Quotations,SalesOrders,CreditNotes,PriceLists,SalesReps}/**`, `resources/views/pdf/{quotation,credit-note,statement-of-account,price-list}.blade.php`, `tests/Feature/S4*Test.php` |
| S5 Ledger & AP | `app/Services/JournalEngineService.php`, `database/seeders/ChartOfAccountsSeeder.php`, `app/Filament/Resources/{Accounts,JournalEntries,Expenses,VendorBills}/**`, `app/Filament/Pages/AccountingStatementsPage.php` + view, `resources/views/pdf/financial-statement.blade.php`, `tests/Feature/S5*Test.php` |
| S6 Tax & backup | `app/Services/{CoretaxXmlExporterService,CoretaxBppuXmlExporterService,BackupManagerService}.php`, `app/Console/Commands/BackupCleanupCommand.php`, `app/Filament/Resources/{InputVatRecords,WithholdingTaxRecords}/**`, `app/Filament/Pages/{CoretaxExportPage,TaxSummaryPage,BackupManagerPage}.php` + views, `resources/views/pdf/tax-summary.blade.php`, `tests/Feature/S6*Test.php` |
| S7 Studio & motion | `app/Services/CustomFieldRendererService.php`, `app/Filament/Resources/CustomFieldDefinitions/**`, `app/Filament/Pages/{ModuleManagerPage,UiStudioPage,CompanySettingsPage}.php` + views, `app/Filament/Widgets/**`, `resources/views/filament/widgets/**`, `resources/css/filament/admin/theme.css`, `resources/js/kairos-motion.js`, `tests/Feature/S7*Test.php` |
| V1 Verifier | `database/seeders/KairosDemoSeeder.php`, `tests/Feature/KairosErpSmokeTest.php`, `docs/VERIFIER_REPORT.md` |

Page views live at `resources/views/filament/pages/<kebab-name>.blade.php` and belong to the page's owner.

## 3. Module keys → owners / surfaces

`warehouses_multi` (S1 Warehouses) · `stock_opname` (S1 page) · `purchase_orders` (S1 POs, Suppliers) · `import_landed_cost` (S2 service + S1 PO landed-cost repeater) · `dot_batch_tracking` (S2 ProductBatches) · `stock_transfers` (S2) · `quotations_so` (S4 Quotations, SalesOrders) · `credit_notes` (S4) · `price_lists` (S4) · `sales_commissions` (S4 SalesReps + listener) · `surat_jalan` (S3 DeliveryNotes) · `klikbca_recon` (S3 page) · `double_entry_gl` (S5 Accounts, JournalEntries, statements; JournalEngine no-ops when off) · `expenses_ap` (S5 Expenses, VendorBills) · `coretax_faktur` (S6 export page) · `coretax_bppu` (S6 WithholdingTaxRecords) · `ppn_netting` (S6 InputVatRecords, TaxSummaryPage) · `backup_manager` (S6) · `custom_fields` (S7 definitions; renderer returns [] when off).

Always-on core (no toggle): Products, StockMovements, Customers, Invoices, Payments, Dashboard, ModuleManager, UiStudio, CompanySettings.
Minimal preset = core + `coretax_faktur`.

## 4. Frozen interfaces (see `app/Contracts/*.php` for docblocks)

```php
ModuleRegistryInterface: isEnabled(string $key): bool; toggle(string $key, ?bool $enabled = null): bool; applyPreset(string $preset /* full|minimal */): void; allGrouped(): Collection; sync(): void
CustomFieldRendererInterface: getFormComponentsForEntity(string $entityType): array; getTableColumnsForEntity(string $entityType): array   // entity: product|customer|invoice|expense; binds custom_fields_json.{field_key}
StockLedgerInterface: adjustStock(Product|int $product, int $warehouseId, int $qtyDelta, string $type='adjustment', ?string $note=null, ?Model $reference=null, ?string $unitCost=null, ?int $batchId=null, bool $allowNegative=false): StockMovement
    receivePurchaseOrder(PurchaseOrder $po): void; deductForInvoice(Invoice $invoice, bool $allowNegative=false): void; reverseForVoidInvoice(Invoice $invoice): void
    returnFromCreditNote(CreditNote $creditNote): void; transferStock(StockTransfer $transfer, string $stage /* ship|receive */): void; getAvailableStock(int $productId, ?int $warehouseId=null): int
ImportLandedCostInterface: allocateToPurchaseOrder(PurchaseOrder $po): void
TaxCalculatorInterface: calculateLine(string|int $qty, string $unitPrice, string $discount, TrxCode|string $trxCode, bool $taxable=true): array{tax_base,other_tax_base,vat_rate,vat_amount,line_total}
    calculateInvoiceTotals(iterable $lines /* [qty, unit_price, discount?, taxable?] */, TrxCode|string $trxCode): array{subtotal,discount_total,dpp_tax_base,other_tax_base,vat_rate,vat_amount,grand_total,lines}
CoretaxXmlExporterInterface: validateInvoices(iterable $invoices): array<int,list<string>>; generateTaxInvoiceBulkXml(iterable $invoices, bool $markExported=true): string
CoretaxBppuXmlExporterInterface: validateRecords(iterable $records): array<int,list<string>>; generateBppuXml(iterable $records, bool $markExported=true): string
JournalEngineInterface: postFromInvoice(Invoice): ?JournalEntry; postFromPayment(Payment): ?JournalEntry; postFromPurchaseOrder(PurchaseOrder): ?JournalEntry; postFromCreditNote(CreditNote): ?JournalEntry; postFromExpense(Expense): ?JournalEntry
    reverseEntry(JournalEntry $entry, ?string $reason=null): JournalEntry; reverseForSource(Model $source, ?string $reason=null): void; assertBalanced(iterable $lines): void
```

## 5. Cross-domain flows (who calls what)

- **Invoice finalize (S3 `InvoiceService::finalize`)**: in one transaction: recompute totals via TaxCalculator → `StockLedger::deductForInvoice` (snapshots `unit_cogs`, `cogs_total`) → status `sent`, `finalized_at` → `JournalEngine::postFromInvoice`. After commit: `InvoiceFinalized` event + activity log entry.
- **Payment (S3 `InvoiceService::recordPayment(Invoice, string $amount, ...)`)**: create Payment, `paid_amount` += amount, status `partial`/`paid` → `JournalEngine::postFromPayment`. On reaching `paid`: dispatch `InvoicePaid` after commit. **S4's listener** `AccrueCommissionOnInvoicePaid` creates a `commission_ledgers` row when `sales_commissions` is on (base = invoice `dpp_tax_base`).
- **Void (S3)**: `reverseForVoidInvoice` + `JournalEngine::reverseForSource($invoice)` + status `void` (+ `InvoiceVoided`). Not allowed when payments exist.
- **Quotation → SO → Invoice (S4)**: S4 builds a draft `Invoice` + items directly (status draft, totals via TaxCalculator), then calls `app(\App\Services\InvoiceService::class)->finalize($invoice)` only if the user chose "convert & finalize". S3 must expose `InvoiceService::finalize(Invoice $invoice, bool $allowNegative = false, bool $overrideCreditLimit = false): Invoice` and `InvoiceService::recalculate(Invoice $invoice): Invoice` (recompute & save totals from items).
- **Credit note posting (S4)**: `StockLedger::returnFromCreditNote` → `JournalEngine::postFromCreditNote` → the source invoice's `paid_amount` += credit note `grand_total` (credit settles receivable; status recalculated: paid when balance ≤ 0).
- **PO receive (S1)**: if `import_landed_cost` on and PO has landed costs → `ImportLandedCost::allocateToPurchaseOrder` → `StockLedger::receivePurchaseOrder` (WAC uses `landed_unit_cost` when > 0) → `JournalEngine::postFromPurchaseOrder` → `PurchaseOrderReceived` event.
- **Transfers (S2)**: `transferStock($t, 'ship')` then `transferStock($t, 'receive')`.
- **Expenses / vendor bills (S5)**: post journal; when `pph_type` set create `WithholdingTaxRecord` (source morph = expense/bill, recipient TIN from supplier `npwp_16`, tax object code `24-104-14` for PPh 23 services, `28-409-01` for 4(2) rent by default); when `vat_amount` > 0 create `InputVatRecord`.
- **KlikBCA (S3)**: CSV → `bank_mutations` (CR rows) → match → `recordPayment` → mutation `matched` with `payment_id`.

## 6. Accounting map (S5 owns codes; others never reference account codes)

JournalEngine resolves accounts by code from `ChartOfAccountsSeeder` and seeds the chart itself if `accounts` is empty.

## 7. Filament v5 cheat-sheet

- Generate scaffolds: `php artisan make:filament-resource Product --generate --view --no-interaction` → `app/Filament/Resources/Products/{ProductResource.php, Schemas/ProductForm.php, Schemas/ProductInfolist.php, Tables/ProductsTable.php, Pages/*}`. Custom page: `php artisan make:filament-page StockOpnamePage --no-interaction` (`protected string $view = 'filament.pages.stock-opname-page';` — **non-static** `$view`).
- Schemas: `Filament\Schemas\Schema`; layout `Filament\Schemas\Components\{Section, Grid, Group, Tabs, Tabs\Tab, Fieldset, Flex, Text}`; reactivity `Filament\Schemas\Components\Utilities\{Get, Set}`; fields `Filament\Forms\Components\{TextInput, Select, Repeater, DatePicker, Toggle, Textarea, FileUpload, ColorPicker, Hidden, Radio, CheckboxList}`; read-only text in forms: `Filament\Infolists\Components\TextEntry` or `Text::make()`.
- Actions are unified: `Filament\Actions\{Action, CreateAction, EditAction, ViewAction, DeleteAction, BulkAction, BulkActionGroup, DeleteBulkAction, ActionGroup}`. Tables: `->recordActions([...])`, `->toolbarActions([...])`, `->headerActions([...])`. Action form: `->schema([...])`, handler `->action(function (array $data, Model $record) {...})`.
- Icons: `Filament\Support\Icons\Heroicon::OutlinedBanknotes`; property type `string|\BackedEnum|null $navigationIcon`.
- List tabs: `public function getTabs(): array` returning `Filament\Schemas\Components\Tabs\Tab::make('Unpaid')->modifyQueryUsing(fn ($q) => ...)`.
- Notifications: `Filament\Notifications\Notification::make()->title('...')->success()->send()`.
- Custom page with a form: `implements HasSchemas` + `use InteractsWithSchemas;` (`Filament\Schemas\Contracts\HasSchemas`, `Filament\Schemas\Concerns\InteractsWithSchemas`), `public ?array $data = []`, `public function form(Schema $schema): Schema { return $schema->components([...])->statePath('data'); }`, render `{{ $this->form }}`. Custom page with a table: `implements HasTable` + `use InteractsWithTable;` + `public function table(Table $table): Table`, render `{{ $this->table }}`.
- Global search: set `protected static ?string $recordTitleAttribute = 'invoice_number';` on core resources.
- Downloads from actions: `return response()->streamDownload(...)` or `Pdf::download(...)`.
