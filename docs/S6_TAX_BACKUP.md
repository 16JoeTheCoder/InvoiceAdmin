# S6 — Coretax e-Faktur, e-Bupot BPPU, PPN netting, backup manager

Read `docs/01_LEAD_CONTRACT.md` + `DESIGN.md`. Owned files: contract §2 (S6 row). `TaxCalculatorService` is done (Lead) — reuse it, don't edit.

## Build
1. `CoretaxXmlExporterService` (replace stub). `validateInvoices`: finalized, not void, trx_code 04/01/08; company NPWP 16 digits + NITKU 22; buyer: TIN → npwp_16 = 16 digits and nitku_22 = 22 digits; NIK/PASSPORT → id_number present (then BuyerTin `0000000000000000`, BuyerIDTKU `000000`, BuyerDocument `National ID`/`Passport`, BuyerDocumentNumber = id_number); every product `unit_code_um` matches `/^UM\.\d{4}$/`; math check: recompute with TaxCalculator and compare header other_tax_base & vat_amount. `generateTaxInvoiceBulkXml` (DOMDocument, UTF-8, every text node escaped):
```xml
<TaxInvoiceBulk xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <TIN>{company npwp_16}</TIN>
  <ListOfTaxInvoice>
    <TaxInvoice>
      <TaxInvoiceDate>YYYY-MM-DD</TaxInvoiceDate><TaxInvoiceOpt>Normal</TaxInvoiceOpt><TrxCode>04</TrxCode>
      <AddInfo/><CustomDoc/><CustomDocMonthYear/><RefDesc>{invoice_number}</RefDesc><FacilityStamp/>
      <SellerIDTKU>{company nitku_22}</SellerIDTKU>
      <BuyerTin>..</BuyerTin><BuyerDocument>TIN</BuyerDocument><BuyerCountry>IDN</BuyerCountry><BuyerDocumentNumber>-</BuyerDocumentNumber>
      <BuyerName>..</BuyerName><BuyerAdress>..</BuyerAdress><BuyerEmail>..</BuyerEmail><BuyerIDTKU>{nitku_22}</BuyerIDTKU>
      <ListOfGoodService>
        <GoodService><Opt>A</Opt><Code>000000</Code><Name>..</Name><Unit>UM.0018</Unit><Price>..</Price><Qty>..</Qty>
          <TotalDiscount>..</TotalDiscount><TaxBase>..</TaxBase><OtherTaxBase>..</OtherTaxBase><VATRate>12</VATRate><VAT>..</VAT><STLGRate>0</STLGRate><STLG>0</STLG></GoodService>
      </ListOfGoodService>
    </TaxInvoice>
  </ListOfTaxInvoice>
</TaxInvoiceBulk>
```
   Amounts via `MoneyMath::plain()` (e.g. `9166666.67`). Per-line OtherTaxBase/VAT from the line fields, but the **last line absorbs the rounding difference** so line sums equal the invoice header (other_tax_base, vat_amount). Mark `nsfp_status = exported` when `$markExported`.
2. `CoretaxBppuXmlExporterService` (replace stub): validate recipient TIN 16 digits (NIK 16 digits when id type NIK), NITKU 22 when TIN, tax object code `/^\d{2}-\d{3}-\d{2}$/`, DPP > 0, rate > 0, pph_amount == DPP × rate%. XML root `<BpuBulk>` with `<TIN>` (company) and `<ListOfBpu><Bpu>` children: `TaxPeriodMonth, TaxPeriodYear, CounterpartTin, IDPlaceOfBusinessActivityOfIncomeRecipient, TaxCertificate (N/A), TaxObjectCode, TaxBase, Rate, Document, DocumentNumber, DocumentDate, IDPlaceOfBusinessActivity (company NITKU), WithholdingDate`. Mark records exported.
3. Resources (nav TAX): **InputVatRecords** (module `ppn_netting`; faktur/PIB, period YYYY-MM, seller NPWP/name, DPP, PPN, creditable), **WithholdingTaxRecords** (module `coretax_bppu`; list with period/status filters, bulk action "Export BPPU XML" downloading `bppu-YYYY-MM.xml` after validation errors are shown in a notification, action "Record Bupot number").
4. **CoretaxExportPage** (module `coretax_faktur`, nav TAX): table of finalized taxable `unexported` invoices (filters: period, customer) with a validation status column (✓ or the first error, full list in tooltip); bulk "Export XML" downloads `faktur-keluaran-YYYYMMDD-HHMM.xml` (only valid ones; notify skipped); bulk "Record NSFP numbers" (modal repeater invoice → NSFP 17 chars, sets `nsfp_number`, `nsfp_status=uploaded`); empty state CTA → Invoices.
5. **TaxSummaryPage** (module `ppn_netting`): Masa Pajak select (YYYY-MM); PPN Keluaran (sum vat of finalized non-void invoices in month minus posted credit notes' vat) − PPN Masukan (creditable input VAT records) = Kurang Bayar / Lebih Bayar; per-trx-code breakdown; PDF via `pdf/tax-summary.blade.php` ("Rekonsiliasi SPT Masa PPN"). Expose `public static function summary(string $period): array` for V1.
6. `BackupManagerService`: `createDatabaseDump(): string` pure PHP (iterates tables through the DB connection; works for sqlite and mysql; INSERT statements in chunks; returns path under `storage/app/backups/`), `createMediaArchive(): string` (ZipArchive of `storage/app/public`), `listBackups()`, `delete(string $file)`, `cleanup(int $keepDays = 14): int`. `BackupCleanupCommand` (`kairos:backup-cleanup {--days=14}`; request Lead to schedule it daily). **BackupManagerPage** (module `backup_manager`, roles Super Admin): buttons Create DB dump / Create media zip, table of backups with Download / Delete.

## Tests (`tests/Feature/S6TaxTest.php`)
Build a finalized code-04 invoice row directly in the DB (no stock service needed): XML parses with `simplexml_load_string`, contains `<OtherTaxBase>9166666.67</OtherTaxBase>` and `<VAT>1100000.00</VAT>`, invoice becomes exported; validation catches a 15-digit NPWP; NIK buyer gets BuyerTin 0000000000000000; BPPU XML valid for a PPh 23 record; tax summary netting math; DB dump file created and non-empty.
