<?php

namespace Tests\Feature;

use App\Contracts\CoretaxBppuXmlExporterInterface;
use App\Contracts\CoretaxXmlExporterInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Filament\Pages\BackupManagerPage;
use App\Filament\Pages\CoretaxExportPage;
use App\Filament\Pages\TaxSummaryPage;
use App\Filament\Resources\InputVatRecords\InputVatRecordResource;
use App\Filament\Resources\WithholdingTaxRecords\Pages\ManageWithholdingTaxRecords;
use App\Filament\Resources\WithholdingTaxRecords\WithholdingTaxRecordResource;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\InputVatRecord;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WithholdingTaxRecord;
use App\Services\BackupManagerService;
use App\Support\MoneyMath;
use App\Support\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class S6TaxTest extends TestCase
{
    use RefreshDatabase;

    private const NPWP = '0123456789012345';

    private const NITKU = '0123456789012345000000';

    protected function setUp(): void
    {
        parent::setUp();
        CompanySetting::current()->update(['npwp_16' => '9876543210987654', 'nitku_22' => '9876543210987654000000']);
    }

    private function customer(array $attrs = []): Customer
    {
        static $n = 0;
        $n++;

        return Customer::create($attrs + [
            'code' => "C{$n}",
            'name' => "PT Pelanggan & Co {$n}",
            'npwp_16' => self::NPWP,
            'nitku_22' => self::NITKU,
            'id_type' => 'TIN',
            'address' => 'Jl. Pluit Raya No. 1, Jakarta Utara',
            'email' => 'finance@pelanggan.test',
        ]);
    }

    /** @param list<string> $prices */
    private function invoice(?Customer $customer = null, array $prices = ['10000000'], string $date = '2026-12-05'): Invoice
    {
        static $n = 0;
        $n++;
        $warehouse = Warehouse::firstOrCreate(['code' => 'WH1'], ['name' => 'Gudang Pluit']);
        $tax = app(TaxCalculatorInterface::class);
        $lines = array_map(fn ($p) => ['qty' => 1, 'unit_price' => $p, 'discount' => '0'], $prices);
        $totals = $tax->calculateInvoiceTotals($lines, '04');

        $invoice = Invoice::create([
            'invoice_number' => "INV/2026/12/{$n}",
            'customer_id' => ($customer ?? $this->customer())->id,
            'warehouse_id' => $warehouse->id,
            'status' => 'sent',
            'issue_date' => $date,
            'due_date' => $date,
            'finalized_at' => now(),
            'trx_code' => '04',
            'subtotal' => $totals['subtotal'],
            'dpp_tax_base' => $totals['dpp_tax_base'],
            'other_tax_base' => $totals['other_tax_base'],
            'vat_rate' => $totals['vat_rate'],
            'vat_amount' => $totals['vat_amount'],
            'grand_total' => $totals['grand_total'],
        ]);

        foreach ($totals['lines'] as $i => $line) {
            $product = Product::create(['sku' => "KUM-{$n}-{$i}", 'name' => 'Kumho Ecsta PS71 225/45R17', 'unit_code_um' => 'UM.0018']);
            $invoice->items()->create([
                'product_id' => $product->id,
                'qty' => 1,
                'unit_price' => $prices[$i],
                'tax_base' => $line['tax_base'],
                'other_tax_base' => $line['other_tax_base'],
                'vat_amount' => $line['vat_amount'],
                'line_total' => $line['line_total'],
            ]);
        }

        return $invoice;
    }

    public function test_s6_faktur_xml_matches_pmk_131_and_marks_exported(): void
    {
        $invoice = $this->invoice();
        $exporter = app(CoretaxXmlExporterInterface::class);

        $this->assertSame([], $exporter->validateInvoices([$invoice]));
        $xml = $exporter->generateTaxInvoiceBulkXml(Invoice::whereKey($invoice->id)->get());

        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc);
        $this->assertSame('9876543210987654', (string) $doc->TIN);
        $this->assertStringContainsString('<OtherTaxBase>9166666.67</OtherTaxBase>', $xml);
        $this->assertStringContainsString('<VAT>1100000.00</VAT>', $xml);
        $this->assertStringContainsString('PT Pelanggan &amp; Co', $xml);
        $this->assertSame('0123456789012345000000', (string) $doc->ListOfTaxInvoice->TaxInvoice->BuyerIDTKU);
        $this->assertSame('exported', $invoice->fresh()->nsfp_status);
    }

    public function test_s6_last_line_absorbs_rounding_so_lines_sum_to_header(): void
    {
        $invoice = $this->invoice(prices: ['1', '1', '1']);
        $this->assertSame('2.75', MoneyMath::plain($invoice->other_tax_base));

        $doc = simplexml_load_string(app(CoretaxXmlExporterInterface::class)->generateTaxInvoiceBulkXml([$invoice], false));
        $lines = $doc->ListOfTaxInvoice->TaxInvoice->ListOfGoodService->GoodService;
        $other = [];
        $vat = [];
        foreach ($lines as $line) {
            $other[] = (string) $line->OtherTaxBase;
            $vat[] = (string) $line->VAT;
        }

        $this->assertSame(['0.92', '0.92', '0.91'], $other);
        $this->assertSame(MoneyMath::plain($invoice->other_tax_base), MoneyMath::sum($other));
        $this->assertSame(MoneyMath::plain($invoice->vat_amount), MoneyMath::sum($vat));
        $this->assertSame('unexported', $invoice->fresh()->nsfp_status);
    }

    public function test_s6_validation_catches_15_digit_npwp_and_bad_unit_code(): void
    {
        $invoice = $this->invoice($this->customer(['npwp_16' => '012345678901234']));
        $invoice->items()->first()->product->update(['unit_code_um' => 'PCS']);

        $errors = app(CoretaxXmlExporterInterface::class)->validateInvoices([$invoice->fresh()]);

        $this->assertArrayHasKey($invoice->id, $errors);
        $this->assertStringContainsString('NPWP must be 16 digits', implode(' | ', $errors[$invoice->id]));
        $this->assertStringContainsString('UM.0018', implode(' | ', $errors[$invoice->id]));

        $this->expectException(\DomainException::class);
        app(CoretaxXmlExporterInterface::class)->generateTaxInvoiceBulkXml([$invoice->fresh()]);
    }

    public function test_s6_nik_buyer_uses_zero_tin(): void
    {
        $customer = $this->customer(['id_type' => 'NIK', 'id_number' => '3171234567890001', 'npwp_16' => null, 'nitku_22' => null]);
        $invoice = $this->invoice($customer);

        $doc = simplexml_load_string(app(CoretaxXmlExporterInterface::class)->generateTaxInvoiceBulkXml([$invoice]));
        $tax = $doc->ListOfTaxInvoice->TaxInvoice;

        $this->assertSame('0000000000000000', (string) $tax->BuyerTin);
        $this->assertSame('National ID', (string) $tax->BuyerDocument);
        $this->assertSame('3171234567890001', (string) $tax->BuyerDocumentNumber);
        $this->assertSame('000000', (string) $tax->BuyerIDTKU);
    }

    public function test_s6_bppu_xml_for_pph23_record(): void
    {
        $record = WithholdingTaxRecord::create([
            'pph_type' => 'pph23',
            'tax_object_code' => '24-104-14',
            'period' => '2026-12',
            'withholding_date' => '2026-12-10',
            'recipient_id_type' => 'TIN',
            'recipient_tin' => self::NPWP,
            'recipient_nitku' => self::NITKU,
            'recipient_name' => 'CV Jasa Montir',
            'dpp' => '1000000',
            'rate' => '2',
            'pph_amount' => '20000',
            'document_number' => 'JM-0091',
            'document_date' => '2026-12-09',
        ]);
        $exporter = app(CoretaxBppuXmlExporterInterface::class);

        $this->assertSame([], $exporter->validateRecords([$record]));
        $doc = simplexml_load_string($exporter->generateBppuXml(WithholdingTaxRecord::all()));

        $this->assertSame('BpuBulk', $doc->getName());
        $bpu = $doc->ListOfBpu->Bpu;
        $this->assertSame('12', (string) $bpu->TaxPeriodMonth);
        $this->assertSame('2026', (string) $bpu->TaxPeriodYear);
        $this->assertSame('24-104-14', (string) $bpu->TaxObjectCode);
        $this->assertSame('1000000.00', (string) $bpu->TaxBase);
        $this->assertSame('2', (string) $bpu->Rate);
        $this->assertSame('9876543210987654000000', (string) $bpu->IDPlaceOfBusinessActivity);
        $this->assertSame('exported', $record->fresh()->status);

        $record->update(['pph_amount' => '19000', 'tax_object_code' => '24104']);
        $errors = $exporter->validateRecords([$record->fresh()])[$record->id];
        $this->assertCount(2, $errors);

        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $record->update(['pph_amount' => '20000', 'tax_object_code' => '24-104-14', 'status' => 'draft']);
        Livewire::actingAs($user)
            ->test(ManageWithholdingTaxRecords::class)
            ->callTableBulkAction('exportBppu', [$record])
            ->assertFileDownloaded('bppu-2026-12.xml');
        $this->assertSame('exported', $record->fresh()->status);
    }

    public function test_s6_tax_summary_nets_output_against_input_vat(): void
    {
        $invoice = $this->invoice();
        $this->invoice(date: '2026-11-20');
        CreditNote::create([
            'number' => 'CN/2026/12/1', 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id,
            'warehouse_id' => $invoice->warehouse_id, 'status' => 'posted', 'issue_date' => '2026-12-15', 'vat_amount' => '110000',
        ]);
        InputVatRecord::create(['document_number' => 'FM-1', 'document_date' => '2026-12-02', 'period' => '2026-12', 'seller_name' => 'PT Kumho', 'dpp' => '4545454.55', 'vat_amount' => '500000', 'is_creditable' => true]);
        InputVatRecord::create(['document_number' => 'FM-2', 'document_date' => '2026-12-03', 'period' => '2026-12', 'seller_name' => 'Toko ATK', 'dpp' => '909090.91', 'vat_amount' => '100000', 'is_creditable' => false]);

        $s = TaxSummaryPage::summary('2026-12');

        $this->assertSame('1100000.00', $s['output_vat']);
        $this->assertSame('990000.00', $s['ppn_keluaran']);
        $this->assertSame('500000.00', $s['ppn_masukan']);
        $this->assertSame('490000.00', $s['net']);
        $this->assertSame('Kurang Bayar', $s['position']);
        $this->assertSame('04', $s['breakdown'][0]['trx_code']);
        $this->assertSame('9166666.67', $s['breakdown'][0]['other_tax_base']);

        $this->assertSame('Nihil', TaxSummaryPage::summary('2026-10')['position']);
        $this->assertStringStartsWith('%PDF', Pdf::render('pdf.tax-summary', ['summary' => $s]));
    }

    public function test_s6_database_dump_media_zip_and_cleanup(): void
    {
        $this->customer();
        $backups = app(BackupManagerService::class);

        $dump = $backups->createDatabaseDump();
        $zip = $backups->createMediaArchive();
        try {
            $this->assertFileExists($dump);
            $this->assertGreaterThan(0, filesize($dump));
            $sql = file_get_contents($dump);
            $this->assertStringContainsString('CREATE TABLE "customers"', $sql);
            $this->assertStringContainsString('INSERT INTO "customers"', $sql);
            $this->assertFileExists($zip);
            $this->assertContains(basename($dump), array_column($backups->listBackups(), 'name'));

            touch($dump, now()->subDays(20)->getTimestamp());
            $this->artisan('kairos:backup-cleanup', ['--days' => 14])->assertSuccessful();
            $this->assertFileDoesNotExist($dump);
            $this->assertFileExists($zip);
            $this->assertFalse($backups->delete('../../.env'));
        } finally {
            File::delete([$dump, $zip]);
        }
    }

    public function test_s6_pages_render_for_super_admin(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->invoice(date: now()->format('Y-m-d'));

        $this->actingAs($user);
        $this->get(CoretaxExportPage::getUrl())->assertOk()->assertSee('Ready');
        $this->get(TaxSummaryPage::getUrl())->assertOk()->assertSee('Kurang Bayar');
        $this->get(BackupManagerPage::getUrl())->assertOk();
        $this->get(InputVatRecordResource::getUrl())->assertOk();
        $this->get(WithholdingTaxRecordResource::getUrl())->assertOk();
    }

    public function test_s6_export_bulk_action_downloads_valid_faktur_only(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $good = $this->invoice();
        $bad = $this->invoice($this->customer(['nitku_22' => '123']));

        Livewire::actingAs($user)
            ->test(CoretaxExportPage::class)
            ->callTableBulkAction('exportXml', [$good, $bad])
            ->assertFileDownloaded()
            ->assertNotified('1 invoice(s) skipped');

        $this->assertSame('exported', $good->fresh()->nsfp_status);
        $this->assertSame('unexported', $bad->fresh()->nsfp_status);

        Livewire::actingAs($user)
            ->test(CoretaxExportPage::class)
            ->filterTable('nsfp_status', 'exported')
            ->callTableBulkAction('recordNsfp', [$good], ['rows' => [['invoice_id' => $good->id, 'nsfp_number' => '04002600000000123']]])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSame('uploaded', $good->fresh()->nsfp_status);
        $this->assertSame('04002600000000123', $good->fresh()->nsfp_number);
    }
}
