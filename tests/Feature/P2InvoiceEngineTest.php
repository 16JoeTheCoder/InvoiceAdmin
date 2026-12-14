<?php

namespace Tests\Feature;

use App\Contracts\ModuleRegistryInterface;
use App\Filament\Resources\DocumentTemplates\Pages\ListDocumentTemplates;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Customer;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DocumentRenderer;
use App\Services\DocumentTemplateLibrary;
use App\Services\InvoiceService;
use App\Services\SheetTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P2InvoiceEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_final_price_moves_the_discount_and_lands_exactly(): void
    {
        $this->admin();
        [$customer, $warehouse, $product] = $this->world();

        Livewire::test(CreateInvoice::class)
            ->fillForm([
                'invoice_number' => 'INV/2026/12/0500', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
                'issue_date' => '2026-12-14', 'due_date' => '2026-12-14', 'trx_code' => '04', 'target_total' => '5895000',
            ])
            ->set('data.items', [['product_id' => $product->id, 'batch_id' => null, 'qty' => 2, 'unit_price' => '2950450', 'discount_percent' => null, 'line_discount' => null]])
            ->assertSee('Rp 5.895.000')
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = Invoice::query()->where('invoice_number', 'INV/2026/12/0500')->firstOrFail();
        $this->assertSame('5895000.00', $invoice->grand_total);
        $this->assertSame('-0.21', $invoice->rounding_adjustment);
        $this->assertSame('584189.21', $invoice->vat_amount);
        $this->assertSame('2950450.00', $invoice->items()->value('unit_price'));
    }

    public function test_rounding_is_booked_to_other_income_or_expense(): void
    {
        $this->admin();
        app(ModuleRegistryInterface::class)->toggle('double_entry_gl', true);
        $invoice = $this->draft(['target_total' => '5895000']);

        app(InvoiceService::class)->finalize($invoice, allowNegative: true);

        $line = JournalLine::query()->where('memo', 'Pembulatan')->with('account')->firstOrFail();
        $this->assertSame('9-1000', $line->account->code);
        $this->assertSame('0.21', $line->debit);
        $this->assertNotNull($invoice->refresh()->template_snapshot_json);
    }

    public function test_print_pack_is_one_pdf_with_three_pages_and_needs_login(): void
    {
        $invoice = $this->draft();
        $this->get(route('kairos.invoices.print', $invoice))->assertRedirect('/admin/login');

        $this->admin();
        $response = $this->get(route('kairos.invoices.print', $invoice));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(3, preg_match_all('#/Type\s*/Page[^s]#', $response->getContent()));

        $single = $this->get(route('kairos.invoices.print', [$invoice, 'parts' => 'invoice']));
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $single->getContent()));
    }

    public function test_template_library_preview_and_pages(): void
    {
        $this->admin();
        app(DocumentTemplateLibrary::class)->ensureDefaults();
        $this->assertSame(5, DocumentTemplate::query()->count());
        $this->assertSame('kairos', app(DocumentTemplateLibrary::class)->defaultFor('invoice')->settings_json['preset'] ?? 'kairos');

        foreach (DocumentTemplate::all() as $template) {
            $this->get(route('kairos.templates.preview', $template))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        Livewire::test(ListDocumentTemplates::class)->assertOk()->assertSee('Import from Excel');

        $invoice = $this->draft();
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->assertOk()->assertActionExists('printPack');
    }

    public function test_xlsx_import_reads_layout_and_item_row(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['PT KAIROS SUKSES SEJAHTERA', '', 'INVOICE']));
        $writer->addRow(Row::fromValues(['No', '{{number}}', 'Date', '{{date}}']));
        $writer->addRow(Row::fromValues(['{{item.no}}', '{{item.description}}', '{{item.qty}}', '{{item.total}}']));
        $writer->addRow(Row::fromValues(['', '', 'Total', '{{grand_total}}']));
        $writer->close();

        $sheet = SheetTemplate::parse($path);
        @unlink($path);

        $this->assertSame(2, $sheet['items_row']);
        $this->assertContains('number', $sheet['placeholders']);
        $this->assertSame('PT KAIROS SUKSES SEJAHTERA', $sheet['rows'][0]['cells'][0]['v']);
        $doc = app(DocumentRenderer::class)->sampleData();
        $this->assertSame($doc['number'].' / 5,895,000 / {{nope}}', SheetTemplate::fill('{{number}} / {{grand_total}} / {{nope}}', $doc, ['number_format' => 'comma', 'decimals' => 0]));
    }

    private function admin(): void
    {
        $user = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);
    }

    /** @return array{Customer, Warehouse, Product} */
    private function world(): array
    {
        return [
            Customer::query()->create(['code' => 'C001', 'name' => 'Sekawan Ban', 'type' => 'b2b', 'npwp_16' => '0123456789012345', 'nitku_22' => '0123456789012345000000', 'payment_terms_days' => 0]),
            Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta', 'is_default' => true]),
            Product::query()->create(['sku' => 'KUM-1', 'name' => 'Kumho 275/40R20', 'sell_price_b2b' => '2950450', 'sell_price_b2c' => '2950450']),
        ];
    }

    private function draft(array $attrs = []): Invoice
    {
        [$customer, $warehouse, $product] = $this->world();
        $invoice = Invoice::query()->create($attrs + [
            'invoice_number' => 'INV/2026/12/0600', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => 'draft', 'issue_date' => '2026-12-14', 'due_date' => '2026-12-14', 'trx_code' => '04',
        ]);
        $invoice->items()->create(['product_id' => $product->id, 'qty' => 2, 'unit_price' => '2950450', 'discount' => '0']);

        return app(InvoiceService::class)->recalculate($invoice);
    }
}
