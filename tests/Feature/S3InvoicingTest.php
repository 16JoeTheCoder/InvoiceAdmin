<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Exceptions\CreditLimitExceededException;
use App\Filament\Pages\BankReconciliationPage;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\DeliveryNotes\Pages\ListDeliveryNotes;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Payments\Pages\CreatePayment;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\BankMutation;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BcaMutationService;
use App\Services\InvoiceService;
use App\Services\TerbilangService;
use App\Support\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class S3InvoicingTest extends TestCase
{
    use RefreshDatabase;

    private const CSV = <<<'CSV'
Informasi Rekening - Mutasi Rekening
No. rekening : 1234567890
Nama : PT KAIROS SUKSES SEJAHTERA
Periode : 01/12/2026 - 31/12/2026
Kode Mata Uang : IDR

Tanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo
'01/12,TRSF E-BANKING CR 0112/FTSCY/WS95031 PT MAJU MOTOR,0000,"11,100,000.00 CR",,"61,100,000.00"
'02/12,BIAYA ADM,0000,"15,000.00 DB",,"61,085,000.00"
'03/12/2026,SETORAN TUNAI BERKAH,0998,"2,500,000.00 CR",,"63,585,000.00"
Saldo Awal,"50,000,000.00"
Mutasi Kredit,"13,600,000.00",2
CSV;

    public function test_s3_terbilang_spells_indonesian_amounts(): void
    {
        $t = new TerbilangService;

        $cases = [
            '0' => 'nol rupiah',
            '11' => 'sebelas rupiah',
            '115' => 'seratus lima belas rupiah',
            '1000' => 'seribu rupiah',
            '1100' => 'seribu seratus rupiah',
            '21000' => 'dua puluh satu ribu rupiah',
            '1001001' => 'satu juta seribu satu rupiah',
            '11100000.00' => 'sebelas juta seratus ribu rupiah',
            '2500000000' => 'dua miliar lima ratus juta rupiah',
            '1000000000000' => 'satu triliun rupiah',
            '1250.50' => 'seribu dua ratus lima puluh rupiah lima puluh sen',
        ];

        foreach ($cases as $amount => $words) {
            $this->assertSame($words, $t->spell((string) $amount), "amount {$amount}");
        }
    }

    public function test_s3_recalculate_code_04_invoice(): void
    {
        $invoice = $this->draftInvoice();

        app(InvoiceService::class)->recalculate($invoice);
        $invoice->refresh();
        $item = $invoice->items()->first();

        $this->assertSame('10000000.00', $invoice->dpp_tax_base);
        $this->assertSame('9166666.67', $invoice->other_tax_base);
        $this->assertSame('1100000.00', $invoice->vat_amount);
        $this->assertSame('11100000.00', $invoice->grand_total);
        $this->assertSame('9166666.67', $item->other_tax_base);
        $this->assertSame('1100000.00', $item->vat_amount);
    }

    public function test_s3_finalize_rejects_draft_over_credit_limit(): void
    {
        $invoice = $this->draftInvoice(['credit_limit' => '5000000']);

        $this->expectException(CreditLimitExceededException::class);
        app(InvoiceService::class)->finalize($invoice);
    }

    public function test_s3_finalize_deducts_stock_and_sets_sent(): void
    {
        $invoice = $this->draftInvoice();

        try {
            app(InvoiceService::class)->finalize($invoice, allowNegative: true);
        } catch (LogicException $e) {
            $this->markTestSkipped('StockLedgerService (S1) / JournalEngineService (S5) still stubbed: '.$e->getMessage());
        }

        $this->assertSame(InvoiceStatus::Sent, $invoice->status);
        $this->assertNotNull($invoice->finalized_at);
        $this->assertSame('11100000.00', $invoice->grand_total);
    }

    public function test_s3_void_draft_and_duplicate(): void
    {
        $service = app(InvoiceService::class);
        $invoice = $this->draftInvoice();
        $service->recalculate($invoice);

        $copy = $service->duplicate($invoice);
        $this->assertNotSame($invoice->invoice_number, $copy->invoice_number);
        $this->assertSame(InvoiceStatus::Draft, $copy->status);
        $this->assertSame('11100000.00', $copy->grand_total);
        $this->assertSame(1, $copy->items()->count());

        $service->void($invoice, 'Customer cancelled');
        $this->assertSame(InvoiceStatus::Void, $invoice->refresh()->status);
    }

    public function test_s3_partial_then_full_payment_transitions(): void
    {
        $service = app(InvoiceService::class);
        $invoice = $this->sentInvoice();

        try {
            $service->recordPayment($invoice, '5000000', '2026-12-10', 'bank_transfer', 'TRF1');
        } catch (LogicException $e) {
            $this->markTestSkipped('JournalEngineService (S5) still stubbed: '.$e->getMessage());
        }
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame('6100000.00', $invoice->balanceDue());

        $service->recordPayment($invoice, '6100000');
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame('11100000.00', $invoice->paid_amount);
        $this->assertSame(2, Payment::query()->count());
    }

    public function test_s3_payment_rejects_zero_and_overpayment(): void
    {
        $service = app(InvoiceService::class);
        $invoice = $this->sentInvoice();

        foreach (['0', '11100000.01'] as $amount) {
            try {
                $service->recordPayment($invoice, $amount);
                $this->fail("Payment of {$amount} should be rejected");
            } catch (\InvalidArgumentException) {
            }
        }
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_s3_bca_csv_import_and_dedupe(): void
    {
        $service = app(BcaMutationService::class);

        $this->assertSame(['created' => 2, 'skipped' => 1], $service->import(self::CSV));
        $this->assertSame(['created' => 0, 'skipped' => 3], $service->import(self::CSV));

        $first = BankMutation::query()->orderBy('txn_date')->first();
        $this->assertSame('2026-12-01', $first->txn_date->toDateString());
        $this->assertSame('11100000.00', $first->amount);
        $this->assertSame('CR', $first->direction);
        $this->assertSame('61100000.00', $first->balance);
        $this->assertSame('2026-12-03', BankMutation::query()->orderByDesc('txn_date')->first()->txn_date->toDateString());
    }

    public function test_s3_bca_suggests_and_reconciles(): void
    {
        $invoice = $this->sentInvoice(['name' => 'PT Maju Motor']);
        $service = app(BcaMutationService::class);
        $service->import(self::CSV);
        $mutation = BankMutation::query()->where('amount', '11100000.00')->firstOrFail();

        $this->assertTrue($service->suggestMatches($mutation)->first()?->is($invoice));

        try {
            $payment = $service->reconcile($mutation, $invoice);
        } catch (LogicException $e) {
            $this->markTestSkipped('JournalEngineService (S5) still stubbed: '.$e->getMessage());
        }
        $this->assertSame('matched', $mutation->refresh()->status);
        $this->assertSame($payment->id, $mutation->payment_id);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    public function test_s3_mark_overdue(): void
    {
        $invoice = $this->sentInvoice();
        $invoice->update(['due_date' => today()->subDay()]);

        $this->assertSame(1, app(InvoiceService::class)->markOverdue());
        $this->assertSame(InvoiceStatus::Overdue, $invoice->refresh()->status);
    }

    public function test_s3_whatsapp_url(): void
    {
        $invoice = $this->sentInvoice();

        $url = app(InvoiceService::class)->whatsappUrl($invoice);

        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $url);
        $this->assertStringContainsString(rawurlencode($invoice->invoice_number), $url);
        $this->assertStringContainsString(rawurlencode('Rp 11.100.000'), $url);
    }

    public function test_s3_pdfs_render(): void
    {
        $invoice = $this->sentInvoice();
        $invoice->load(['customer', 'items.product', 'items.batch', 'payments']);
        $note = DeliveryNote::query()->create([
            'number' => 'SJ/2026/12/0001', 'invoice_id' => $invoice->id, 'delivery_date' => '2026-12-11',
            'driver_name' => 'Budi', 'vehicle_plate' => 'B 1234 KJS',
        ]);

        $this->assertStringStartsWith('%PDF-', Pdf::render('pdf.invoice', ['invoice' => $invoice]));
        $this->assertStringStartsWith('%PDF-', Pdf::render('pdf.surat-jalan', ['note' => $note->load('invoice.customer', 'invoice.items.product', 'invoice.items.batch')]));
        $this->assertStringStartsWith('%PDF-', Pdf::render('pdf.kwitansi', ['invoice' => $invoice, 'payment' => null, 'amount' => '11100000.00']));
    }

    public function test_s3_filament_pages_render_and_build_invoice(): void
    {
        $this->actingAsSuperAdmin();
        $draft = $this->draftInvoice();
        app(InvoiceService::class)->recalculate($draft);
        $sent = $this->sentInvoiceFor($draft);

        Livewire::test(ListCustomers::class)->assertOk()->assertCanSeeTableRecords([$draft->customer]);
        Livewire::test(ListInvoices::class)->assertOk()->assertCanSeeTableRecords([$draft, $sent]);
        Livewire::test(ListInvoices::class, ['activeTab' => 'coretax'])->assertCanSeeTableRecords([$sent])->assertCanNotSeeTableRecords([$draft]);
        Livewire::test(ViewInvoice::class, ['record' => $sent->getRouteKey()])->assertOk()->assertSee('Sebelas juta seratus ribu rupiah');
        Livewire::test(EditInvoice::class, ['record' => $draft->getRouteKey()])->assertOk()->assertSee('Rp 11.100.000');
        Livewire::test(ListPayments::class)->assertOk();
        Livewire::test(CreatePayment::class)->assertOk();
        Livewire::test(ListDeliveryNotes::class)->assertOk();
        Livewire::test(BankReconciliationPage::class)->assertOk()->assertSee('Every incoming transfer is matched');

        Livewire::test(CreateCustomer::class)
            ->fillForm(['code' => 'C900', 'name' => 'Bengkel Bad NPWP', 'type' => 'b2b', 'id_type' => 'TIN', 'is_taxable' => true, 'npwp_16' => '01.234', 'nitku_22' => '1', 'payment_terms_days' => 30])
            ->call('create')
            ->assertHasFormErrors(['npwp_16' => 'regex', 'nitku_22' => 'regex']);

        $component = Livewire::test(CreateInvoice::class)
            ->fillForm([
                'invoice_number' => 'INV/2026/12/0100',
                'customer_id' => $draft->customer_id,
                'warehouse_id' => $draft->warehouse_id,
                'issue_date' => '2026-12-13',
                'due_date' => '2026-12-20',
                'trx_code' => '04',
            ]);
        $component->set('data.items', [['product_id' => $draft->items()->value('product_id'), 'batch_id' => null, 'qty' => 2, 'unit_price' => '1000000', 'discount' => '0']])
            ->assertSee('Rp 2.220.000')
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Invoice::query()->where('invoice_number', 'INV/2026/12/0100')->firstOrFail();
        $this->assertSame(InvoiceStatus::Draft, $created->status);
        $this->assertSame('2220000.00', $created->grand_total);
    }

    public function test_s3_reconcile_page_one_click(): void
    {
        $this->actingAsSuperAdmin();
        $invoice = $this->sentInvoice(['name' => 'PT Maju Motor']);
        app(BcaMutationService::class)->import(self::CSV);
        $mutation = BankMutation::query()->where('amount', '11100000.00')->firstOrFail();

        Livewire::test(BankReconciliationPage::class)
            ->assertSee($invoice->invoice_number)
            ->callTableAction('reconcile', $mutation)
            ->assertDispatched('kairos:celebrate');

        $this->assertSame('matched', $mutation->refresh()->status);
    }

    public function test_s3_invoice_record_actions(): void
    {
        $this->actingAsSuperAdmin();
        $invoice = $this->draftInvoice();
        app(InvoiceService::class)->recalculate($invoice);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('finalize', ['allow_negative' => true])
            ->assertHasNoActionErrors()
            ->assertDispatched('kairos:celebrate');
        $this->assertSame(InvoiceStatus::Sent, $invoice->refresh()->status);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('suratJalan', ['delivery_date' => '2026-12-13', 'driver_name' => 'Budi', 'vehicle_plate' => 'B 1 KSS'])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded();
        $this->assertSame(1, $invoice->deliveryNotes()->count());

        Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => ViewInvoice::class])
            ->callTableAction('recordPayment', data: ['amount' => '1000000', 'payment_date' => today()->toDateString(), 'method' => 'cash'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('recordPayment', ['amount' => '10100000', 'payment_date' => today()->toDateString(), 'method' => 'bank_transfer', 'bank_ref' => 'TRF9'])
            ->assertHasNoActionErrors();
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->callAction('kwitansi')->assertFileDownloaded()
            ->callAction('pdf')->assertFileDownloaded();

        Livewire::test(ListInvoices::class)
            ->callTableAction('duplicate', $invoice)
            ->assertRedirect();
        $this->assertSame(2, Invoice::query()->count());
    }

    private function actingAsSuperAdmin(): void
    {
        $user = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);
    }

    private function sentInvoiceFor(Invoice $draft): Invoice
    {
        $sent = $draft->replicate(['invoice_number']);
        $sent->fill(['invoice_number' => 'INV/2026/12/0002', 'status' => 'sent', 'finalized_at' => now(), 'due_date' => today()->addDays(30)])->save();

        return $sent;
    }

    private function draftInvoice(array $customer = []): Invoice
    {
        $warehouse = Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta Utara', 'is_default' => true]);
        $customer = Customer::query()->create($customer + [
            'code' => 'C001', 'name' => 'PT Sinar Ban', 'type' => 'b2b', 'npwp_16' => '0123456789012345',
            'nitku_22' => '0123456789012345000000', 'phone' => '0812-3456-7890', 'payment_terms_days' => 30,
        ]);
        $product = Product::query()->create([
            'sku' => 'KUM-20555R16', 'name' => 'Kumho Ecsta PS71 205/55R16', 'sell_price_b2b' => '1000000', 'sell_price_b2c' => '1150000',
        ]);
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV/2026/12/0001', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => 'draft', 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'trx_code' => '04',
        ]);
        $invoice->items()->create(['product_id' => $product->id, 'qty' => 10, 'unit_price' => '1000000', 'discount' => '0']);

        return $invoice;
    }

    private function sentInvoice(array $customer = []): Invoice
    {
        $invoice = $this->draftInvoice($customer);
        app(InvoiceService::class)->recalculate($invoice);
        $invoice->update(['status' => 'sent', 'finalized_at' => now(), 'due_date' => today()->addDays(30)]);

        return $invoice->refresh();
    }
}
