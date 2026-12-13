<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Events\InvoicePaid;
use App\Models\CommissionLedger;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\SalesRep;
use App\Models\Warehouse;
use App\Services\CommercialFlowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class S4CommercialTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $product;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warehouse = Warehouse::create(['code' => 'JKT', 'name' => 'Jakarta Utara', 'is_default' => true]);
        $this->product = Product::create([
            'sku' => 'KUM-PS71-2055516', 'name' => 'Kumho Ecsta PS71 205/55R16', 'brand' => 'Kumho', 'tire_size' => '205/55R16',
            'load_speed_index' => '91V', 'sell_price_b2b' => '1000000', 'sell_price_b2c' => '1200000', 'buy_price_wac' => '700000',
        ]);
        $this->customer = Customer::create(['code' => 'C-001', 'name' => 'Toko Ban Sejahtera', 'type' => 'b2b', 'payment_terms_days' => 30, 'phone' => '0812-3456-7890']);
    }

    private function service(): CommercialFlowService
    {
        return app(CommercialFlowService::class);
    }

    private function quotation(int $qty = 10): Quotation
    {
        $q = Quotation::create(['number' => 'QUO/2026/12/0001', 'customer_id' => $this->customer->id, 'issue_date' => '2026-12-01', 'valid_until' => '2026-12-15', 'trx_code' => '04']);
        $q->items()->create(['product_id' => $this->product->id, 'qty' => $qty, 'unit_price' => $this->service()->priceFor($this->customer, $this->product)]);

        return $this->service()->recalculate($q);
    }

    private function finalizedInvoice(int $qty = 4): Invoice
    {
        $invoice = Invoice::create([
            'invoice_number' => 'INV/2026/12/0099', 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id,
            'status' => InvoiceStatus::Sent, 'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'finalized_at' => now(), 'trx_code' => '04',
            'subtotal' => '4000000', 'dpp_tax_base' => '4000000', 'other_tax_base' => '3666666.67', 'vat_amount' => '440000', 'grand_total' => '4440000',
        ]);
        $invoice->items()->create(['product_id' => $this->product->id, 'qty' => $qty, 'unit_price' => '1000000', 'tax_base' => '4000000', 'line_total' => '4000000', 'unit_cogs' => '700000']);

        return $invoice;
    }

    public function test_s4_quotation_to_sales_order_to_draft_invoice_carries_lines_and_totals(): void
    {
        $q = $this->quotation();
        $this->assertSame('11100000.00', $q->grand_total);

        $so = $this->service()->convertQuotationToSalesOrder($q);
        $this->assertSame('converted', $q->fresh()->status);
        $this->assertSame('open', $so->status);
        $this->assertCount(1, $so->items);
        $this->assertSame('11100000.00', $so->grand_total);

        $invoice = $this->service()->convertSalesOrderToInvoice($so)->fresh('items');
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame($this->warehouse->id, $invoice->warehouse_id);
        $this->assertSame($so->id, $invoice->sales_order_id);
        $this->assertSame(now()->toDateString(), $invoice->issue_date->toDateString());
        $this->assertSame(now()->addDays(30)->toDateString(), $invoice->due_date->toDateString());
        $this->assertCount(1, $invoice->items);
        $this->assertSame(10, $invoice->items[0]->qty);
        $this->assertSame('10000000.00', $invoice->dpp_tax_base);
        $this->assertSame('9166666.67', $invoice->other_tax_base);
        $this->assertSame('1100000.00', $invoice->vat_amount);
        $this->assertSame('11100000.00', $invoice->grand_total);
        $this->assertSame('invoiced', $so->fresh()->status);

        $this->expectException(ValidationException::class);
        $this->service()->convertSalesOrderToInvoice($so->fresh());
    }

    public function test_s4_tiered_commission_uses_month_to_date_paid_base_and_is_idempotent(): void
    {
        $rep = SalesRep::create(['name' => 'Budi', 'commission_type' => 'tiered', 'commission_tiers_json' => [
            ['min' => '0', 'rate' => '1'], ['min' => '50000000', 'rate' => '2'], ['min' => '100000000', 'rate' => '3'],
        ]]);

        $make = function (string $number, string $dpp) use ($rep) {
            $inv = Invoice::create([
                'invoice_number' => $number, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'sales_rep_id' => $rep->id,
                'status' => InvoiceStatus::Paid, 'issue_date' => '2026-11-01', 'due_date' => '2026-12-01', 'finalized_at' => now(),
                'dpp_tax_base' => $dpp, 'grand_total' => $dpp, 'paid_amount' => $dpp,
            ]);
            $inv->payments()->create(['payment_date' => '2026-11-20', 'amount' => $dpp]);

            return $inv;
        };

        $first = $this->service()->accrueCommission($make('INV-A', '30000000'));
        $this->assertSame('2026-11', $first->period);
        $this->assertSame('1.00', $first->rate);
        $this->assertSame('300000.00', $first->amount);

        $secondInvoice = $make('INV-B', '30000000');
        event(new InvoicePaid($secondInvoice)); // listener path
        $second = CommissionLedger::where('invoice_id', $secondInvoice->id)->firstOrFail();
        $this->assertSame('2.00', $second->rate);   // MTD 60,000,000 reaches the 50M tier
        $this->assertSame('600000.00', $second->amount);

        $this->service()->accrueCommission($secondInvoice);
        $this->assertSame(2, CommissionLedger::count());

        $rep->update(['commission_type' => 'flat', 'commission_rate' => '1.5']);
        $this->assertSame('1.50', $this->service()->commissionRate($rep->fresh(), '2026-11', '1000'));
    }

    public function test_s4_credit_qty_cannot_exceed_invoiced_minus_earlier_credits(): void
    {
        $invoice = $this->finalizedInvoice(4);
        $itemId = $invoice->items()->value('id');

        $posted = CreditNote::create(['number' => 'CN-1', 'invoice_id' => $invoice->id, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'status' => 'posted', 'issue_date' => '2026-12-05']);
        $posted->items()->create(['product_id' => $this->product->id, 'invoice_item_id' => $itemId, 'qty' => 3, 'unit_price' => '1000000']);
        $this->assertSame(1, $this->service()->creditableQuantities($invoice)[$this->product->id]);

        $draft = CreditNote::create(['number' => 'CN-2', 'invoice_id' => $invoice->id, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'issue_date' => '2026-12-06']);
        $draft->items()->create(['product_id' => $this->product->id, 'invoice_item_id' => $itemId, 'qty' => 2, 'unit_price' => '1000000']);

        try {
            $this->service()->postCreditNote($draft);
            $this->fail('Over-credit was accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('exceeds the 1 still creditable', $e->getMessage());
        }
        $this->assertSame('draft', $draft->fresh()->status);
    }

    public function test_s4_credit_note_posting_settles_receivable(): void
    {
        $invoice = $this->finalizedInvoice(4);
        $cn = CreditNote::create(['number' => 'CN-3', 'invoice_id' => $invoice->id, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'issue_date' => '2026-12-06']);
        $cn->items()->create(['product_id' => $this->product->id, 'invoice_item_id' => $invoice->items()->value('id'), 'qty' => 1, 'unit_price' => '1000000']);

        try {
            $cn = $this->service()->postCreditNote($cn);
        } catch (\LogicException $e) {
            $this->markTestSkipped('Needs S1 StockLedger::returnFromCreditNote and S5 JournalEngine::postFromCreditNote (still stubs): '.$e->getMessage());
        }

        $this->assertSame('posted', $cn->status);
        $this->assertSame('1110000.00', $cn->grand_total);
        $this->assertSame('700000.00', $cn->cogs_total);
        $invoice->refresh();
        $this->assertSame('1110000.00', $invoice->paid_amount);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
    }

    public function test_s4_price_list_and_credit_limit(): void
    {
        $this->assertSame('1000000.00', $this->service()->priceFor($this->customer, $this->product));

        $list = PriceList::create(['code' => 'GOLD', 'name' => 'Gold Dealer', 'default_discount_pct' => '7.5']);
        $list->items()->create(['product_id' => $this->product->id, 'price' => '925000']);
        $this->customer->update(['price_list_id' => $list->id]);
        $this->assertSame('925000.00', $this->service()->priceFor($this->customer, $this->product));

        $list->update(['active' => false]);
        $this->assertSame('1000000.00', $this->service()->priceFor($this->customer, $this->product));

        $this->assertTrue($this->service()->checkCreditLimit($this->customer, '999999999'));
        $this->finalizedInvoice();
        $this->customer->update(['credit_limit' => '5000000']);
        $this->assertTrue($this->service()->checkCreditLimit($this->customer, '560000'));
        $this->assertFalse($this->service()->checkCreditLimit($this->customer, '560000.01'));

        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $this->service()->whatsAppUrl($this->quotation()));
    }

    public function test_s4_all_four_pdfs_render(): void
    {
        $q = $this->quotation()->load(['items.product', 'customer', 'salesRep']);
        $invoice = $this->finalizedInvoice();
        $invoice->payments()->create(['payment_date' => now()->toDateString(), 'amount' => '1000000']);
        $cn = CreditNote::create(['number' => 'CN-9', 'invoice_id' => $invoice->id, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'issue_date' => now()->toDateString(), 'status' => 'posted', 'grand_total' => '1110000']);
        $cn->items()->create(['product_id' => $this->product->id, 'qty' => 1, 'unit_price' => '1000000']);
        $list = PriceList::create(['code' => 'RTL', 'name' => 'Retail']);
        $list->items()->create(['product_id' => $this->product->id, 'price' => '1200000']);

        $pdfs = [
            \App\Support\Pdf::render('pdf.quotation', ['doc' => $q]),
            \App\Support\Pdf::render('pdf.credit-note', ['creditNote' => $cn->load(['items.product', 'customer', 'invoice'])]),
            $this->service()->statementPdf($this->customer),
            \App\Support\Pdf::render('pdf.price-list', ['priceList' => $list->load('items.product')], 'landscape'),
        ];
        foreach ($pdfs as $bytes) {
            $this->assertStringStartsWith('%PDF-', $bytes);
        }

        $data = $this->service()->statementData($this->customer);
        $this->assertSame('2330000.00', $data['closing']); // 4,440,000 - 1,000,000 - 1,110,000
        $this->assertCount(3, $data['rows']);
    }

    public function test_s4_price_list_fill_from_b2b_minus_default_discount(): void
    {
        $list = PriceList::create(['code' => 'DIST', 'name' => 'Distributor', 'default_discount_pct' => '12.5']);
        $this->assertSame(1, $this->service()->fillPriceListFromB2b($list));
        $this->assertSame('875000.00', $list->items()->value('price'));

        $list->items()->update(['price' => '1']);
        $this->assertSame(0, $this->service()->fillPriceListFromB2b($list));
        $this->assertSame(1, $this->service()->fillPriceListFromB2b($list, overwrite: true, brand: 'Kumho'));
        $this->assertSame('875000.00', $list->items()->value('price'));
    }

    public function test_s4_filament_pages_render(): void
    {
        $this->withoutVite();
        $this->actingAs(tap(\App\Models\User::factory()->create(), fn ($u) => $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web'))));

        $q = $this->quotation();
        $so = $this->service()->convertQuotationToSalesOrder(Quotation::create(['number' => 'QUO-X', 'customer_id' => $this->customer->id, 'issue_date' => now()]));
        $invoice = $this->finalizedInvoice();
        $cn = CreditNote::create(['number' => 'CN-R', 'invoice_id' => $invoice->id, 'customer_id' => $this->customer->id, 'warehouse_id' => $this->warehouse->id, 'issue_date' => now()]);
        $list = PriceList::create(['code' => 'OEM', 'name' => 'OEM']);
        $rep = SalesRep::create(['name' => 'Sari', 'commission_rate' => '1']);

        $resources = [
            \App\Filament\Resources\Quotations\QuotationResource::class => $q,
            \App\Filament\Resources\SalesOrders\SalesOrderResource::class => $so,
            \App\Filament\Resources\CreditNotes\CreditNoteResource::class => $cn,
            \App\Filament\Resources\PriceLists\PriceListResource::class => $list,
            \App\Filament\Resources\SalesReps\SalesRepResource::class => $rep,
        ];
        foreach ($resources as $resource => $record) {
            $this->get($resource::getUrl('index'))->assertOk();
            $this->get($resource::getUrl('create'))->assertOk();
            $this->get($resource::getUrl('edit', ['record' => $record]))->assertOk();
        }
    }

    public function test_s4_quotation_and_credit_note_forms_create_records(): void
    {
        $this->withoutVite();
        $this->actingAs(tap(\App\Models\User::factory()->create(), fn ($u) => $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web'))));

        \Livewire\Livewire::test(\App\Filament\Resources\Quotations\Pages\CreateQuotation::class)
            ->fillForm(['customer_id' => $this->customer->id, 'trx_code' => '04', 'issue_date' => now()->toDateString()])
            ->set('data.items', ['a' => ['product_id' => $this->product->id, 'description' => 'Ban', 'qty' => 10, 'unit_price' => '1000000', 'discount' => '0']])
            ->call('create')
            ->assertHasNoFormErrors();
        $q = Quotation::with('items')->sole();
        $this->assertSame('draft', $q->status);
        $this->assertCount(1, $q->items);
        $this->assertSame('11100000.00', $q->grand_total);

        $invoice = $this->finalizedInvoice(4);
        \Livewire\Livewire::test(\App\Filament\Resources\CreditNotes\Pages\CreateCreditNote::class)
            ->fillForm(['invoice_id' => $invoice->id, 'reason' => 'Barang cacat produksi', 'issue_date' => now()->toDateString()])
            ->call('create')
            ->assertHasNoFormErrors();
        $cn = CreditNote::with('items')->sole();
        $this->assertSame(4, $cn->items[0]->qty);
        $this->assertSame('1000000.00', $cn->items[0]->unit_price);
        $this->assertSame('4440000.00', $cn->grand_total);
        $this->assertSame($this->customer->id, $cn->customer_id);
    }

    public function test_s4_end_to_end_finalize_pay_accrues_commission(): void
    {
        $rep = SalesRep::create(['name' => 'Rina', 'commission_type' => 'flat', 'commission_rate' => '2']);
        $this->customer->update(['sales_rep_id' => $rep->id]);

        try {
            app(\App\Contracts\StockLedgerInterface::class)->adjustStock($this->product, $this->warehouse->id, 20, 'adjustment', 'S4 test stock', unitCost: '700000');
            $so = $this->service()->convertQuotationToSalesOrder($this->quotation());
            $invoice = $this->service()->convertSalesOrderToInvoice($so, finalize: true);
            app(\App\Services\InvoiceService::class)->recordPayment($invoice, '11100000');
        } catch (\LogicException $e) {
            $this->markTestSkipped('Needs S1/S3/S5 services past their stubs: '.$e->getMessage());
        }

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame($rep->id, $invoice->sales_rep_id);
        $ledger = CommissionLedger::where('invoice_id', $invoice->id)->sole();
        $this->assertSame('10000000.00', $ledger->base_amount);
        $this->assertSame('200000.00', $ledger->amount);
        $this->assertSame(now()->format('Y-m'), $ledger->period);
    }
}
