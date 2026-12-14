<?php

namespace Tests\Feature;

use App\Contracts\CoretaxBppuXmlExporterInterface;
use App\Contracts\CoretaxXmlExporterInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Enums\InvoiceStatus;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Pages\AccountingStatementsPage;
use App\Filament\Pages\TaxSummaryPage;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderActions;
use App\Models\Account;
use App\Models\BankMutation;
use App\Models\CommissionLedger;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomFieldDefinition;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SalesRep;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\Warehouse;
use App\Models\WithholdingTaxRecord;
use App\Services\BcaMutationService;
use App\Services\CommercialFlowService;
use App\Services\InvoiceService;
use App\Support\MoneyMath;
use App\Support\Pdf;
use Database\Seeders\ChartOfAccountsSeeder as Coa;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\KairosDemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** V1 verifier gate: end-to-end scenarios across all modules, driven through the real services. */
class KairosErpSmokeTest extends TestCase
{
    use RefreshDatabase;

    private const NPWP = '0112345678901000';

    private const NITKU = '0112345678901000000000';

    private Warehouse $warehouse;

    private Product $product;

    private Customer $customer;

    private SalesRep $rep;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if ($this->name() !== 'test_gate_demo_seeder_runs_and_every_list_page_loads_for_admin') {
            $this->fixtures();
        }
    }

    private function fixtures(): void
    {
        $this->seed(DatabaseSeeder::class);
        CompanySetting::current()->update(['npwp_16' => '0912345678031000', 'nitku_22' => '0912345678031000000000']);

        $this->warehouse = Warehouse::create(['code' => 'JKT-HQ', 'name' => 'Jakarta HQ', 'is_default' => true]);
        $this->product = Product::create([
            'sku' => 'KUM-ECS-PS71-2254517', 'name' => 'Kumho Ecsta PS71 225/45R17', 'brand' => 'Kumho', 'tire_size' => '225/45R17',
            'sell_price_b2b' => '1000000', 'sell_price_b2c' => '1150000', 'buy_price_wac' => '700000', 'weight_kg' => '9.8',
        ]);
        $this->rep = SalesRep::create(['name' => 'Rizky Pratama', 'commission_type' => 'flat', 'commission_rate' => '2']);
        $this->customer = Customer::create([
            'code' => 'C-001', 'name' => 'PT Sinar Roda Mandiri', 'type' => 'b2b', 'npwp_16' => self::NPWP, 'nitku_22' => self::NITKU,
            'id_type' => 'TIN', 'address' => 'Jl. Contoh Dagang No. 1, Jakarta', 'email' => 'finance@sinar-demo.test',
            'phone' => '0812-0000-2001', 'payment_terms_days' => 30, 'sales_rep_id' => $this->rep->id,
        ]);
    }

    private function admin(): User
    {
        return tap(User::factory()->create(), fn (User $u) => $u->assignRole('Super Admin'));
    }

    private function stock(int $qty = 20): void
    {
        app(StockLedgerInterface::class)->adjustStock($this->product, $this->warehouse->id, $qty, 'adjustment', 'Opening stock', unitCost: '700000');
    }

    private function onHand(): int
    {
        return app(StockLedgerInterface::class)->getAvailableStock($this->product->id, $this->warehouse->id);
    }

    /** Penawaran 10 × Rp 1.000.000 (code 04) → SO → finalized invoice. */
    private function invoiceFromQuotation(): Invoice
    {
        $commercial = app(CommercialFlowService::class);
        $q = Quotation::create(['number' => 'QUO/2026/12/0001', 'customer_id' => $this->customer->id, 'sales_rep_id' => $this->rep->id,
            'warehouse_id' => $this->warehouse->id, 'issue_date' => today(), 'valid_until' => today()->addDays(14), 'trx_code' => '04']);
        $q->items()->create(['product_id' => $this->product->id, 'qty' => 10, 'unit_price' => $commercial->priceFor($this->customer, $this->product)]);
        $commercial->recalculate($q);

        return $commercial->convertSalesOrderToInvoice($commercial->convertQuotationToSalesOrder($q), finalize: true)->fresh();
    }

    private function assertBalanced(JournalEntry $entry): void
    {
        $entry->loadMissing('lines');
        $debit = MoneyMath::sum($entry->lines->pluck('debit'));
        $credit = MoneyMath::sum($entry->lines->pluck('credit'));
        $this->assertTrue(MoneyMath::gt($debit, 0), "{$entry->number} has no amounts");
        $this->assertSame($debit, $credit, "{$entry->number} lines are out of balance");
        $this->assertSame($debit, MoneyMath::round($entry->total_debit));
        $this->assertSame($credit, MoneyMath::round($entry->total_credit));
    }

    /** @return array<string, array{0: string, 1: string}> account code => [debit, credit] */
    private function linesByCode(JournalEntry $entry): array
    {
        return $entry->load('lines.account')->lines
            ->mapWithKeys(fn ($l) => [$l->account->code => [MoneyMath::round($l->debit), MoneyMath::round($l->credit)]])->all();
    }

    private function entryFor($source): JournalEntry
    {
        return JournalEntry::query()->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->whereNull('reversal_of_id')->sole();
    }

    public function test_gate_po_with_landed_cost_receives_stock_and_blends_wac(): void
    {
        $this->stock(10); // 10 on hand at WAC 700,000
        $sidewall = Product::create(['sku' => 'KUM-POR-KC53-1957015', 'name' => 'Kumho PorTran KC53 195/70R15C', 'weight_kg' => '11.2']);
        $supplier = Supplier::create(['code' => 'SUP-KMH', 'name' => 'Kumho Tire Co., Inc.', 'country' => 'KR']);
        $po = PurchaseOrder::create(['number' => 'PO/2026/12/0001', 'supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse->id,
            'status' => PurchaseOrderStatus::Ordered, 'is_import' => true, 'order_date' => '2026-12-01']);
        $po->items()->create(['product_id' => $this->product->id, 'qty' => 20, 'unit_price' => '1200000', 'dot_code' => '4826']);
        $po->items()->create(['product_id' => $sidewall->id, 'qty' => 10, 'unit_price' => '600000', 'dot_code' => '1224']);
        $po->landedCosts()->create(['type' => 'freight', 'amount' => '3000000', 'allocation_method' => 'value']);
        $po->landedCosts()->create(['type' => 'customs_duty', 'amount' => '1500000', 'allocation_method' => 'value']);

        PurchaseOrderActions::receive($po);

        $po->refresh();
        $this->assertSame(PurchaseOrderStatus::Received, $po->status);
        $this->assertSame('4500000.00', $po->landed_cost_total);
        [$a, $b] = $po->items()->orderBy('id')->get()->all();
        $this->assertSame(['3600000.00', '1380000.00'], [$a->landed_cost_alloc, $a->landed_unit_cost]);
        $this->assertSame(['900000.00', '690000.00'], [$b->landed_cost_alloc, $b->landed_unit_cost]);
        // (10 × 700,000 + 20 × 1,380,000) / 30
        $this->assertSame('1153333.33', $this->product->fresh()->buy_price_wac);
        $this->assertSame('690000.00', $sidewall->fresh()->buy_price_wac);
        $this->assertSame(30, $this->onHand());
        $this->assertSame('1380000.00', StockMovement::where('type', 'po_receive')->where('product_id', $this->product->id)->value('unit_cost'));
        $this->assertSame(10, ProductBatch::where('product_id', $sidewall->id)->where('dot_code', '1224')->value('qty_on_hand'));

        $entry = $this->entryFor($po);
        $this->assertBalanced($entry);
        $this->assertSame(['34500000.00', '0.00'], $this->linesByCode($entry)[Coa::PERSEDIAAN]);
    }

    public function test_gate_quotation_to_invoice_code_04_math_stock_gl_and_activity_log(): void
    {
        $this->stock(20);

        $invoice = $this->invoiceFromQuotation();

        $this->assertSame(InvoiceStatus::Sent, $invoice->status);
        $this->assertSame('04', $invoice->trx_code->value);
        $this->assertSame('10000000.00', $invoice->dpp_tax_base);
        $this->assertSame('9166666.67', $invoice->other_tax_base);
        $this->assertSame('1100000.00', $invoice->vat_amount);
        $this->assertSame('11100000.00', $invoice->grand_total);
        $this->assertSame('7000000.00', $invoice->cogs_total);

        $this->assertSame(10, $this->onHand());
        $this->assertSame(-10, StockMovement::where('type', 'invoice_deduct')->where('reference_id', $invoice->id)->sum('qty_delta'));

        $entry = $this->entryFor($invoice);
        $this->assertBalanced($entry);
        $lines = $this->linesByCode($entry);
        $this->assertSame(['11100000.00', '0.00'], $lines[Coa::PIUTANG]);
        $this->assertSame(['0.00', '10000000.00'], $lines[Coa::PENJUALAN]);
        $this->assertSame(['0.00', '1100000.00'], $lines[Coa::PPN_KELUARAN]);
        $this->assertSame(['7000000.00', '0.00'], $lines[Coa::HPP]);
        $this->assertSame(['0.00', '7000000.00'], $lines[Coa::PERSEDIAAN]);

        $this->assertTrue(Activity::query()->where('subject_type', $invoice->getMorphClass())->where('subject_id', $invoice->id)
            ->where('description', 'finalized')->exists());
    }

    public function test_gate_every_document_pdf_renders(): void
    {
        $this->stock(20);
        $invoice = $this->invoiceFromQuotation();
        $service = app(InvoiceService::class);
        $payment = $service->recordPayment($invoice, '5000000', today()->toDateString(), 'bank_transfer', 'TRF-1');
        $note = $service->createDeliveryNote($invoice, ['driver_name' => 'Agus', 'vehicle_plate' => 'B 9001 DMO']);
        $cn = CreditNote::create(['number' => 'CN/2026/12/0001', 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id,
            'warehouse_id' => $invoice->warehouse_id, 'issue_date' => today(), 'reason' => 'Retur']);
        $cn->items()->create(['product_id' => $this->product->id, 'invoice_item_id' => $invoice->items()->value('id'), 'qty' => 1, 'unit_price' => '1000000']);
        $cn = app(CommercialFlowService::class)->postCreditNote($cn);
        $list = PriceList::create(['code' => 'DIST', 'name' => 'Distributor', 'default_discount_pct' => '7.5']);
        app(CommercialFlowService::class)->fillPriceListFromB2b($list);
        $hub = Warehouse::create(['code' => 'CKR-HUB', 'name' => 'Cikarang Hub']);
        $transfer = StockTransfer::create(['number' => 'TRF/2026/12/0001', 'from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $hub->id, 'transfer_date' => today()]);
        $transfer->items()->create(['product_id' => $this->product->id, 'qty' => 2]);
        $from = today()->startOfMonth();
        $to = today()->endOfMonth();

        $invoice->load(['customer', 'items.product', 'items.batch', 'payments']);
        $pdfs = [
            'invoice' => Pdf::render('pdf.invoice', ['invoice' => $invoice]),
            'surat-jalan' => Pdf::render('pdf.surat-jalan', ['note' => $note->load('invoice.customer', 'invoice.items.product', 'invoice.items.batch')]),
            'kwitansi' => Pdf::render('pdf.kwitansi', ['invoice' => $invoice, 'payment' => $payment, 'amount' => $payment->amount]),
            'quotation' => Pdf::render('pdf.quotation', ['doc' => Quotation::with(['items.product', 'customer', 'salesRep'])->firstOrFail()]),
            'credit-note' => Pdf::render('pdf.credit-note', ['creditNote' => $cn->load(['items.product', 'customer', 'invoice'])]),
            'statement-of-account' => app(CommercialFlowService::class)->statementPdf($this->customer),
            'price-list' => Pdf::render('pdf.price-list', ['priceList' => $list->load('items.product')], 'landscape'),
            'stock-transfer' => Pdf::render('pdf.stock-transfer', ['transfer' => $transfer->load(['fromWarehouse', 'toWarehouse', 'items.product', 'items.batch'])]),
            'financial-statement' => AccountingStatementsPage::statementPdf('balance_sheet', $from, $to),
            'tax-summary' => Pdf::render('pdf.tax-summary', ['summary' => TaxSummaryPage::summary(today()->format('Y-m'))]),
        ];

        foreach ($pdfs as $name => $bytes) {
            $this->assertStringStartsWith('%PDF-', $bytes, "{$name} PDF");
        }
    }

    public function test_gate_coretax_faktur_xml_and_export_status(): void
    {
        $this->stock(20);
        $invoice = $this->invoiceFromQuotation();
        $exporter = app(CoretaxXmlExporterInterface::class);

        $this->assertSame([], $exporter->validateInvoices([$invoice]));
        $xml = $exporter->generateTaxInvoiceBulkXml(Invoice::whereKey($invoice->id)->get());

        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<OtherTaxBase>9166666.67</OtherTaxBase>', $xml);
        $this->assertStringContainsString('<VAT>1100000.00</VAT>', $xml);
        $this->assertStringContainsString('<BuyerIDTKU>'.self::NITKU.'</BuyerIDTKU>', $xml);
        $this->assertSame('exported', $invoice->fresh()->nsfp_status);
    }

    public function test_gate_expense_pph23_creates_bppu_xml(): void
    {
        $supplier = Supplier::create(['code' => 'SUP-JAS', 'name' => 'CV Jasa Angkut Sentosa', 'npwp_16' => '0834567890052000', 'nitku_22' => '0834567890052000000000']);
        $expense = ExpenseResource::createAndBook([
            'expense_date' => today()->toDateString(), 'account_id' => Account::where('code', '6-1400')->value('id'), 'supplier_id' => $supplier->id,
            'description' => 'Jasa angkut kontainer', 'amount' => '6500000', 'vat_amount' => '715000', 'pph_type' => 'pph23',
        ]);
        $this->assertSame('130000.00', $expense->pph_amount);
        $this->assertBalanced($this->entryFor($expense));

        $record = WithholdingTaxRecord::sole();
        $exporter = app(CoretaxBppuXmlExporterInterface::class);
        $this->assertSame([], $exporter->validateRecords([$record]));
        $xml = $exporter->generateBppuXml(WithholdingTaxRecord::all());
        $doc = simplexml_load_string($xml);

        $this->assertSame('BpuBulk', $doc->getName());
        $this->assertSame('24-104-14', (string) $doc->ListOfBpu->Bpu->TaxObjectCode);
        $this->assertSame('0834567890052000', (string) $doc->ListOfBpu->Bpu->CounterpartTin);
        $this->assertSame('6500000.00', (string) $doc->ListOfBpu->Bpu->TaxBase);
        $this->assertSame('exported', $record->fresh()->status);
    }

    public function test_gate_void_reverses_stock_and_journal(): void
    {
        $this->stock(20);
        $invoice = $this->invoiceFromQuotation();
        $original = $this->entryFor($invoice);

        app(InvoiceService::class)->void($invoice, 'Pesanan dibatalkan');

        $this->assertSame(InvoiceStatus::Void, $invoice->fresh()->status);
        $this->assertSame(20, $this->onHand());
        $this->assertSame(10, StockMovement::where('type', 'return_in')->where('reference_id', $invoice->id)->sum('qty_delta'));
        $this->assertSame('reversed', $original->fresh()->status);
        $reversal = JournalEntry::where('reversal_of_id', $original->id)->sole();
        $this->assertBalanced($reversal);
        foreach ($this->linesByCode($original) as $code => [$debit, $credit]) {
            $this->assertSame([$credit, $debit], $this->linesByCode($reversal)[$code], "account {$code} mirrored");
        }
        $this->assertSame('700000.00', $this->product->fresh()->buy_price_wac);
        $this->assertTrue(Activity::where('subject_id', $invoice->id)->where('subject_type', $invoice->getMorphClass())->where('description', 'voided')->exists());
    }

    public function test_gate_credit_note_returns_stock_and_settles_receivable(): void
    {
        $this->stock(20);
        $invoice = $this->invoiceFromQuotation();
        $cn = CreditNote::create(['number' => 'CN/2026/12/0001', 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id,
            'warehouse_id' => $invoice->warehouse_id, 'issue_date' => today(), 'reason' => 'Retur: cacat sidewall']);
        $cn->items()->create(['product_id' => $this->product->id, 'invoice_item_id' => $invoice->items()->value('id'), 'qty' => 2, 'unit_price' => '1000000']);

        $cn = app(CommercialFlowService::class)->postCreditNote($cn);

        $this->assertSame('posted', $cn->status);
        $this->assertSame('2220000.00', $cn->grand_total);
        $this->assertSame('1400000.00', $cn->cogs_total);
        $this->assertSame(12, $this->onHand());
        $invoice->refresh();
        $this->assertSame('2220000.00', $invoice->paid_amount);
        $this->assertSame('8880000.00', $invoice->balanceDue());
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);

        $entry = $this->entryFor($cn);
        $this->assertBalanced($entry);
        $lines = $this->linesByCode($entry);
        $this->assertSame(['2000000.00', '0.00'], $lines[Coa::RETUR_PENJUALAN]);
        $this->assertSame(['220000.00', '0.00'], $lines[Coa::PPN_KELUARAN]);
        $this->assertSame(['0.00', '2220000.00'], $lines[Coa::PIUTANG]);
        $this->assertSame(['1400000.00', '0.00'], $lines[Coa::PERSEDIAAN]);
    }

    public function test_gate_klikbca_reconcile_pays_invoice_and_accrues_commission(): void
    {
        $this->stock(20);
        $invoice = $this->invoiceFromQuotation();
        $date = today()->format('d/m/Y');
        $csv = "Informasi Rekening - Mutasi Rekening\nNo. rekening : 0001234567\nPeriode : {$date} - {$date}\nKode Mata Uang : IDR\n\n"
            ."Tanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo\n"
            ."'{$date},TRSF E-BANKING CR FTSCY/WS95031 PT SINAR RODA MANDIRI,0000,\"11,100,000.00 CR\",,\"61,100,000.00\"\n"
            ."'{$date},BIAYA ADM,0000,\"15,000.00 DB\",,\"61,085,000.00\"\n";
        $bca = app(BcaMutationService::class);

        $this->assertSame(['created' => 1, 'skipped' => 1], $bca->import($csv));
        $mutation = BankMutation::sole();
        $this->assertTrue($bca->suggestMatches($mutation)->first()?->is($invoice));

        $payment = $bca->reconcile($mutation, $invoice);

        $this->assertSame('matched', $mutation->fresh()->status);
        $this->assertSame($payment->id, $mutation->fresh()->payment_id);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertBalanced($this->entryFor($payment));
        $commission = CommissionLedger::sole();
        $this->assertSame([$this->rep->id, $invoice->id, '10000000.00', '2.00', '200000.00', 'accrued'],
            [$commission->sales_rep_id, $commission->invoice_id, $commission->base_amount, $commission->rate, $commission->amount, $commission->status]);
    }

    public function test_gate_module_toggle_hides_and_forbids_journal_entries(): void
    {
        $this->actingAs($this->admin());
        $registry = app(ModuleRegistryInterface::class);

        $registry->toggle('double_entry_gl', false);
        $this->assertFalse(JournalEntryResource::canAccess());
        $this->assertFalse(JournalEntryResource::shouldRegisterNavigation());
        $this->get(JournalEntryResource::getUrl('index'))->assertForbidden();

        $registry->toggle('double_entry_gl', true);
        $this->assertTrue(JournalEntryResource::canAccess());
        $this->assertTrue(JournalEntryResource::shouldRegisterNavigation());
        $this->get(JournalEntryResource::getUrl('index'))->assertOk();
    }

    public function test_gate_custom_field_values_persist_through_the_form(): void
    {
        $this->actingAs($this->admin());
        CustomFieldDefinition::create(['entity_type' => 'customer', 'field_key' => 'region', 'label' => 'Region', 'field_type' => 'text']);

        Livewire::test(CreateCustomer::class)
            ->fillForm([
                'code' => 'C-900', 'name' => 'CV Bengkel Maju Bersama', 'type' => 'b2b', 'id_type' => 'TIN', 'is_taxable' => true,
                'npwp_16' => '0223456789012000', 'nitku_22' => '0223456789012000000000', 'payment_terms_days' => 30,
                'custom_fields_json.region' => 'Bekasi',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $customer = Customer::where('code', 'C-900')->sole();
        $this->assertSame('Bekasi', $customer->custom_fields_json['region']);

        Livewire::test(EditCustomer::class, ['record' => $customer->getRouteKey()])
            ->assertSchemaStateSet(['custom_fields_json.region' => 'Bekasi'])
            ->fillForm(['custom_fields_json.region' => 'Cikarang'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('Cikarang', $customer->fresh()->custom_fields_json['region']);
    }

    public function test_gate_demo_seeder_runs_and_every_list_page_loads_for_admin(): void
    {
        $this->seed(KairosDemoSeeder::class);
        $this->seed(KairosDemoSeeder::class); // re-run is a no-op for business data

        $admin = User::where('email', 'admin@kairosjakarta.com')->sole();
        $this->assertTrue(Hash::check('password', $admin->password));
        $this->assertTrue($admin->hasRole('Super Admin'));
        foreach (['finance' => 'Finance', 'warehouse' => 'Warehouse', 'sales' => 'Sales'] as $mail => $role) {
            $this->assertTrue(User::where('email', "{$mail}@kairosjakarta.com")->sole()->hasRole($role));
        }

        $company = CompanySetting::current();
        $this->assertSame('PT Kairos Sukses Sejahtera', $company->name);
        $this->assertMatchesRegularExpression('/^\d{16}$/', $company->npwp_16);
        $this->assertMatchesRegularExpression('/^\d{22}$/', $company->nitku_22);
        $this->assertSame(['Cikarang Hub', 'Jakarta HQ'], Warehouse::orderBy('name')->pluck('name')->all());
        $this->assertSame('Jakarta HQ', Warehouse::where('is_default', true)->sole()->name);

        $customers = Customer::where('type', 'b2b')->get();
        $this->assertCount(5, $customers);
        foreach ($customers as $c) {
            $this->assertMatchesRegularExpression('/^\d{16}$/', $c->npwp_16);
            $this->assertMatchesRegularExpression('/^\d{22}$/', $c->nitku_22);
        }

        $this->assertSame(['Crugen', 'Ecsta', 'PorTran', 'Solus'], Product::where('sku', 'like', 'KUM-%-%-%')->get()
            ->map(fn ($p) => explode(' ', $p->name)[1])->unique()->sort()->values()->all());
        $this->assertTrue(ProductBatch::where('mfg_date', '<', now()->subMonths(18))->where('qty_on_hand', '>', 0)->exists());
        $this->assertSame(['flat', 'tiered'], SalesRep::pluck('commission_type')->unique()->sort()->values()->all());
        $this->assertGreaterThanOrEqual(4, PriceList::count());
        $this->assertTrue(PurchaseOrder::where('is_import', true)->where('status', 'received')->where('landed_cost_total', '>', 0)->exists());
        $this->assertTrue(Quotation::where('status', 'sent')->exists());

        $statuses = Invoice::pluck('status')->map(fn ($s) => $s->value)->unique()->sort()->values()->all();
        $this->assertSame(['draft', 'overdue', 'paid', 'partial', 'sent', 'void'], $statuses);
        $months = Invoice::where('issue_date', '>=', now()->subMonths(6)->startOfMonth())->pluck('issue_date')->map->format('Y-m')->unique();
        $this->assertGreaterThanOrEqual(6, $months->count());
        $this->assertTrue(CreditNote::where('status', 'posted')->exists());
        $this->assertTrue(Expense::where('pph_type', 'pph23')->exists());
        $this->assertTrue(VendorBill::exists());
        $this->assertGreaterThanOrEqual(2, BankMutation::where('status', 'matched')->count());
        $this->assertTrue(StockTransfer::where('status', 'received')->exists());
        $this->assertGreaterThanOrEqual(1, CommissionLedger::count());
        foreach (JournalEntry::with('lines')->get() as $entry) {
            $this->assertBalanced($entry);
        }
        foreach (Product::with('stockLevels')->get() as $product) {
            $this->assertGreaterThanOrEqual(0, $product->stockLevels->min('qty_on_hand') ?? 0, $product->sku);
        }

        $this->actingAs($admin)->withSession(['onboarding.prompted' => true]);
        $this->get('/admin')->assertOk();
        $panel = Filament::getPanel('admin');
        $checked = 0;
        foreach ($panel->getResources() as $resource) {
            if ($resource === \App\Filament\Resources\ApiKeys\ApiKeyResource::class) {
                $this->get($resource::getUrl('index'))->assertForbidden(); // API access starts switched off

                continue;
            }
            if (array_key_exists('index', $resource::getPages())) {
                $this->get($resource::getUrl('index'))->assertOk();
                $checked++;
            }
        }
        foreach ($panel->getPages() as $page) {
            $this->get($page::getUrl())->assertOk();
        }
        $this->assertGreaterThanOrEqual(20, $checked);
    }
}
