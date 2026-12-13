<?php

namespace Database\Seeders;

use App\Contracts\StockLedgerInterface;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderActions;
use App\Filament\Resources\VendorBills\VendorBillResource;
use App\Models\Account;
use App\Models\BankMutation;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomFieldDefinition;
use App\Models\Invoice;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductCategory;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SalesRep;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BcaMutationService;
use App\Services\CommercialFlowService;
use App\Services\InvoiceService;
use App\Services\JournalEngineService;
use App\Support\DocumentNumber;
use App\Support\MoneyMath;
use Database\Seeders\ChartOfAccountsSeeder as Coa;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Fictitious demo data for PT Kairos Sukses Sejahtera, built through the real services so stock,
 * WAC, journals, tax records and commissions are consistent. Safe to re-run: business data is
 * only created when no invoice exists yet.
 */
class KairosDemoSeeder extends Seeder
{
    private Warehouse $hq;

    private Warehouse $hub;

    private User $admin;

    private Carbon $today;

    /** @var array<string, Product> */
    private array $products = [];

    /** @var array<string, Customer> */
    private array $customers = [];

    public function run(): void
    {
        $this->call(DatabaseSeeder::class);
        $this->users();
        $this->company();

        if (Invoice::query()->exists()) {
            return;
        }

        Auth::guard('web')->setUser($this->admin);
        $this->today = Carbon::today();
        try {
            $this->catalog();
            $this->purchasing();
            $this->commercial();
            $this->invoices();
            $this->bank();
            $this->accounting();
        } finally {
            Carbon::setTestNow();
        }

        app(InvoiceService::class)->markOverdue();
        Auth::guard('web')->forgetUser();
    }

    private function at(int $daysAgo, callable $fn): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($this->today->copy()->subDays($daysAgo)->setTime(10, 0));
        try {
            return $fn();
        } finally {
            Carbon::setTestNow($previous);
        }
    }

    private function users(): void
    {
        foreach ([
            'admin@kairosjakarta.com' => ['Admin Kairos', 'Super Admin'],
            'finance@kairosjakarta.com' => ['Finance Kairos', 'Finance'],
            'warehouse@kairosjakarta.com' => ['Gudang Kairos', 'Warehouse'],
            'sales@kairosjakarta.com' => ['Sales Kairos', 'Sales'],
        ] as $email => [$name, $role]) {
            $user = User::query()->updateOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            $user->syncRoles([$role]);
        }
        $this->admin = User::query()->where('email', 'admin@kairosjakarta.com')->firstOrFail();
    }

    private function company(): void
    {
        CompanySetting::current()->update([
            'name' => 'PT Kairos Sukses Sejahtera',
            'npwp_16' => '0912345678031000',
            'nitku_22' => '0912345678031000000000',
            'address' => 'Jl. Contoh Niaga Raya No. 18, Penjaringan, Jakarta Utara 14440',
            'phone' => '021-5550-1818',
            'email' => 'finance@kairosjakarta.com',
            'bank_name' => 'BCA',
            'bank_account' => '0001234567',
            'bank_holder' => 'PT Kairos Sukses Sejahtera',
            'default_trx_code' => '04',
        ]);
    }

    private function catalog(): void
    {
        $this->hq = Warehouse::query()->firstOrCreate(['code' => 'JKT-HQ'], ['name' => 'Jakarta HQ', 'address' => 'Jl. Contoh Niaga Raya No. 18, Jakarta Utara', 'is_default' => true]);
        $this->hub = Warehouse::query()->firstOrCreate(['code' => 'CKR-HUB'], ['name' => 'Cikarang Hub', 'address' => 'Kawasan Industri Contoh Blok C-7, Cikarang, Bekasi']);

        CustomFieldDefinition::query()->firstOrCreate(['entity_type' => 'product', 'field_key' => 'ply_rating'], ['label' => 'Ply rating', 'field_type' => 'text']);
        CustomFieldDefinition::query()->firstOrCreate(['entity_type' => 'customer', 'field_key' => 'region'], ['label' => 'Region', 'field_type' => 'select', 'options_json' => ['Jakarta', 'Bekasi', 'Tangerang', 'Bogor']]);

        $catalog = [
            // sku => [line, pattern, size, load/speed, weight, b2b, b2c, min stock, ply]
            'KUM-ECS-PS71-2254517' => ['Ecsta', 'Ecsta PS71', '225/45R17', '94Y XL', '9.800', '1450000', '1650000', 16, '4PR'],
            'KUM-ECS-PS91-2453518' => ['Ecsta', 'Ecsta PS91', '245/35R18', '92Y XL', '10.600', '2350000', '2650000', 8, '4PR'],
            'KUM-ECS-HS52-2055516' => ['Ecsta', 'Ecsta HS52', '205/55R16', '91V', '8.700', '980000', '1120000', 24, '4PR'],
            'KUM-CRU-HP71-2256517' => ['Crugen', 'Crugen HP71', '225/65R17', '102H', '12.400', '1380000', '1560000', 16, '4PR'],
            'KUM-CRU-AT52-2657016' => ['Crugen', 'Crugen AT52', '265/70R16', '112T', '15.900', '1650000', '1880000', 12, '6PR'],
            'KUM-SOL-TA31-1856515' => ['Solus', 'Solus TA31', '185/65R15', '88H', '7.600', '720000', '820000', 30, '4PR'],
            'KUM-SOL-HS11-1956515' => ['Solus', 'Solus HS11', '195/65R15', '91H', '8.100', '760000', '870000', 24, '4PR'],
            'KUM-POR-KC53-1957015' => ['PorTran', 'PorTran KC53', '195/70R15C', '104/102R', '11.200', '990000', '1120000', 20, '8PR'],
        ];
        foreach ($catalog as $sku => [$line, $pattern, $size, $index, $weight, $b2b, $b2c, $min, $ply]) {
            $category = ProductCategory::query()->firstOrCreate(['name' => "Kumho {$line}"]);
            $this->products[$sku] = Product::query()->create([
                'sku' => $sku,
                'name' => "Kumho {$pattern} {$size} {$index}",
                'product_category_id' => $category->id,
                'brand' => 'Kumho',
                'tire_size' => $size,
                'load_speed_index' => $index,
                'hs_code' => '4011.10.00',
                'weight_kg' => $weight,
                'sell_price_b2b' => $b2b,
                'sell_price_b2c' => $b2c,
                'min_stock_alert' => $min,
                'custom_fields_json' => ['ply_rating' => $ply],
            ]);
        }
    }

    private function p(string $suffix): Product
    {
        foreach ($this->products as $sku => $product) {
            if (str_contains($sku, $suffix)) {
                return $product;
            }
        }
        throw new \RuntimeException("Unknown demo SKU {$suffix}");
    }

    private function purchasing(): void
    {
        $kumho = Supplier::query()->create(['code' => 'SUP-KMH', 'name' => 'Kumho Tire Co., Inc.', 'country' => 'KR', 'email' => 'export@kumho-demo.test', 'payment_terms_days' => 60, 'address' => 'Demo export office, Seoul']);
        $local = Supplier::query()->create(['code' => 'SUP-BDN', 'name' => 'PT Ban Distribusi Nusantara', 'npwp_16' => '0723456789041000', 'nitku_22' => '0723456789041000000000', 'email' => 'order@bdn-demo.test', 'address' => 'Jl. Contoh Industri No. 5, Tangerang']);
        Supplier::query()->create(['code' => 'SUP-JAS', 'name' => 'CV Jasa Angkut Sentosa', 'npwp_16' => '0834567890052000', 'nitku_22' => '0834567890052000000000', 'address' => 'Jl. Contoh Pelabuhan No. 3, Jakarta Utara']);
        Supplier::query()->create(['code' => 'SUP-KPP', 'name' => 'PT Konsultan Pajak Prima', 'npwp_16' => '0945678901063000', 'nitku_22' => '0945678901063000000000', 'address' => 'Jl. Contoh Sudirman Kav. 9, Jakarta Selatan']);
        Supplier::query()->create(['code' => 'SUP-PCL', 'name' => 'PT Properti Cikarang Lestari', 'npwp_16' => '0656789012074000', 'nitku_22' => '0656789012074000000000', 'address' => 'Kawasan Industri Contoh, Cikarang']);

        // Import container from Korea: mix of fresh and >18-month-old DOT weeks, with landed costs.
        $this->at(172, function () use ($kumho) {
            $po = PurchaseOrder::query()->create([
                'number' => DocumentNumber::next('purchase_order', now()), 'supplier_id' => $kumho->id, 'warehouse_id' => $this->hq->id,
                'status' => PurchaseOrderStatus::Ordered, 'is_import' => true, 'order_date' => today()->subDays(45), 'expected_date' => today(),
                'notes' => 'Container KMHU-DEMO-01, Busan to Tanjung Priok', 'created_by' => $this->admin->id,
            ]);
            foreach ([
                ['PS71', 80, '980000', '1224'], ['PS91', 32, '1620000', '2226'], ['HS52', 120, '650000', '0824'],
                ['HP71', 72, '930000', '2026'], ['AT52', 48, '1120000', '3524'], ['TA31', 160, '470000', '2126'],
                ['HS11', 120, '500000', '2226'], ['KC53', 96, '660000', '1826'],
            ] as [$sku, $qty, $price, $dot]) {
                $po->items()->create(['product_id' => $this->p($sku)->id, 'qty' => $qty, 'unit_price' => $price, 'dot_code' => $dot]);
            }
            foreach ([
                ['freight', 'Ocean freight Busan - Priok', '28500000', 'weight'],
                ['customs_duty', 'Bea masuk 5%', '24600000', 'value'],
                ['port_trucking', 'Trucking Priok - Jakarta HQ', '4200000', 'qty'],
                ['pph22_import', 'PPh 22 impor 2.5%', '12300000', 'value'],
            ] as [$type, $desc, $amount, $method]) {
                $po->landedCosts()->create(['type' => $type, 'description' => $desc, 'amount' => $amount, 'allocation_method' => $method]);
            }
            PurchaseOrderActions::receive($po);
        });

        // Local top-up with PPN, received three months ago.
        $this->at(95, function () use ($local) {
            $po = PurchaseOrder::query()->create([
                'number' => DocumentNumber::next('purchase_order', now()), 'supplier_id' => $local->id, 'warehouse_id' => $this->hq->id,
                'status' => PurchaseOrderStatus::Ordered, 'order_date' => today()->subDays(7), 'created_by' => $this->admin->id,
            ]);
            $po->items()->create(['product_id' => $this->p('TA31')->id, 'qty' => 60, 'unit_price' => '560000', 'dot_code' => '2826']);
            $po->items()->create(['product_id' => $this->p('HS52')->id, 'qty' => 40, 'unit_price' => '760000', 'dot_code' => '3026']);
            PurchaseOrderActions::receive($po);
        });

        // Open PO waiting for goods.
        $this->at(6, function () use ($local) {
            $po = PurchaseOrder::query()->create([
                'number' => DocumentNumber::next('purchase_order', now()), 'supplier_id' => $local->id, 'warehouse_id' => $this->hub->id,
                'status' => PurchaseOrderStatus::Ordered, 'order_date' => today(), 'expected_date' => today()->addDays(10), 'created_by' => $this->admin->id,
            ]);
            $po->items()->create(['product_id' => $this->p('PS91')->id, 'qty' => 16, 'unit_price' => '1900000']);
            PurchaseOrderActions::recalculate($po);
        });

        // Move SUV and van stock to the Cikarang hub.
        $this->at(62, function () {
            $transfer = StockTransfer::query()->create([
                'number' => DocumentNumber::next('stock_transfer', now()), 'from_warehouse_id' => $this->hq->id, 'to_warehouse_id' => $this->hub->id,
                'transfer_date' => today(), 'notes' => 'Restock Cikarang for fleet customers', 'created_by' => $this->admin->id,
            ]);
            foreach (['HP71' => 12, 'KC53' => 36, 'AT52' => 16] as $sku => $qty) {
                $product = $this->p($sku);
                $transfer->items()->create(['product_id' => $product->id, 'batch_id' => $this->batchFor($product, $this->hq, $qty), 'qty' => $qty]);
            }
            $ledger = app(StockLedgerInterface::class);
            $ledger->transferStock($transfer, 'ship');
            $ledger->transferStock($transfer->fresh(), 'receive');
        });
    }

    private function batchFor(Product $product, Warehouse $warehouse, int $qty): ?int
    {
        return ProductBatch::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)
            ->where('qty_on_hand', '>=', $qty)->orderByRaw('mfg_date is null')->orderBy('mfg_date')->value('id');
    }

    private function commercial(): void
    {
        $commercial = app(CommercialFlowService::class);
        $lists = [];
        foreach (['OEM' => ['OEM / Fleet', '10'], 'DIST' => ['Distributor', '7.5'], 'GOLD' => ['Gold Dealer', '5'], 'RTL' => ['Retail', '0']] as $code => [$name, $pct]) {
            $lists[$code] = PriceList::query()->create(['code' => $code, 'name' => $name, 'default_discount_pct' => $pct]);
            $commercial->fillPriceListFromB2b($lists[$code]);
        }

        $sales = User::query()->where('email', 'sales@kairosjakarta.com')->firstOrFail();
        $flat = SalesRep::query()->create(['user_id' => $sales->id, 'name' => 'Rizky Pratama', 'email' => 'sales@kairosjakarta.com', 'phone' => '0812-0000-1101', 'commission_type' => 'flat', 'commission_rate' => '1.5']);
        $tiered = SalesRep::query()->create(['name' => 'Dewi Lestari', 'email' => 'dewi.demo@kairosjakarta.com', 'phone' => '0812-0000-1102', 'commission_type' => 'tiered', 'commission_tiers_json' => [
            ['min' => '0', 'rate' => '1'], ['min' => '50000000', 'rate' => '1.5'], ['min' => '150000000', 'rate' => '2'],
        ]]);

        foreach ([
            ['C-001', 'PT Sinar Roda Mandiri', '0112345678901000', 'DIST', $flat, 'Jakarta', '0812-0000-2001', '0'],
            ['C-002', 'CV Bengkel Maju Bersama', '0223456789012000', 'GOLD', $tiered, 'Bekasi', '0812-0000-2002', '400000000'],
            ['C-003', 'PT Armada Logistik Sejahtera', '0334567890123000', 'OEM', $tiered, 'Bekasi', '0812-0000-2003', '0'],
            ['C-004', 'Toko Ban Cahaya Terang', '0445678901234000', 'GOLD', $flat, 'Tangerang', '0812-0000-2004', '250000000'],
            ['C-005', 'PT Prima Otomotif Lestari', '0556789012345000', 'DIST', $tiered, 'Bogor', '0812-0000-2005', '0'],
        ] as [$code, $name, $npwp, $list, $rep, $region, $phone, $limit]) {
            $this->customers[$code] = Customer::query()->create([
                'code' => $code, 'name' => $name, 'type' => 'b2b', 'npwp_16' => $npwp, 'nitku_22' => $npwp.'000000', 'id_type' => 'TIN',
                'address' => "Jl. Contoh Dagang No. ".substr($code, -1).", {$region}", 'email' => strtolower(str_replace([' ', '.', ','], '', $code)).'@pelanggan-demo.test',
                'phone' => $phone, 'payment_terms_days' => 30, 'credit_limit' => $limit, 'is_taxable' => true,
                'price_list_id' => $lists[$list]->id, 'sales_rep_id' => $rep->id, 'custom_fields_json' => ['region' => $region],
            ]);
        }

        // Quotations: one awaiting reply, one draft, one converted into an open sales order.
        $this->quotation('C-002', 8, 'sent', [['PS71', 8], ['HS52', 12]]);
        $this->quotation('C-005', 3, 'draft', [['TA31', 40]]);
        $q = $this->quotation('C-003', 4, 'accepted', [['KC53', 16]]);
        $this->at(4, fn () => $commercial->convertQuotationToSalesOrder($q));
    }

    /** @param list<array{0: string, 1: int}> $lines */
    private function quotation(string $customer, int $daysAgo, string $status, array $lines): Quotation
    {
        return $this->at($daysAgo, function () use ($customer, $status, $lines) {
            $c = $this->customers[$customer];
            $q = Quotation::query()->create([
                'number' => DocumentNumber::next('quotation', now()), 'customer_id' => $c->id, 'sales_rep_id' => $c->sales_rep_id,
                'warehouse_id' => $this->hq->id, 'status' => $status, 'issue_date' => today(), 'valid_until' => today()->addDays(14), 'trx_code' => '04',
            ]);
            foreach ($lines as [$sku, $qty]) {
                $product = $this->p($sku);
                $q->items()->create(['product_id' => $product->id, 'description' => $product->name, 'qty' => $qty, 'unit_price' => app(CommercialFlowService::class)->priceFor($c, $product)]);
            }

            return app(CommercialFlowService::class)->recalculate($q);
        });
    }

    /** Draft invoice on the given day, priced from the customer's list, FEFO batch per line. @param list<array{0: string, 1: int}> $lines */
    private function draft(string $customer, int $daysAgo, array $lines, ?Warehouse $warehouse = null): Invoice
    {
        $warehouse ??= $this->hq;

        return $this->at($daysAgo, function () use ($customer, $lines, $warehouse) {
            $c = $this->customers[$customer];
            $invoice = Invoice::query()->create([
                'invoice_number' => DocumentNumber::next('invoice', now()), 'customer_id' => $c->id, 'warehouse_id' => $warehouse->id,
                'sales_rep_id' => $c->sales_rep_id, 'status' => 'draft', 'issue_date' => today(), 'due_date' => today()->addDays($c->payment_terms_days),
                'trx_code' => '04', 'created_by' => $this->admin->id,
            ]);
            foreach ($lines as [$sku, $qty]) {
                $product = $this->p($sku);
                $invoice->items()->create([
                    'product_id' => $product->id, 'batch_id' => $this->batchFor($product, $warehouse, $qty), 'description' => $product->name,
                    'qty' => $qty, 'unit_price' => app(CommercialFlowService::class)->priceFor($c, $product), 'discount' => '0',
                ]);
            }

            return app(InvoiceService::class)->recalculate($invoice);
        });
    }

    /** @param list<array{0: string, 1: int}> $lines */
    private function finalized(string $customer, int $daysAgo, array $lines, ?Warehouse $warehouse = null): Invoice
    {
        $invoice = $this->draft($customer, $daysAgo, $lines, $warehouse);

        return $this->at($daysAgo, fn () => app(InvoiceService::class)->finalize($invoice));
    }

    private function pay(Invoice $invoice, int $daysAgo, ?string $amount = null, string $ref = 'TRF'): void
    {
        $this->at($daysAgo, function () use ($invoice, $amount, $ref) {
            $invoice->refresh();
            app(InvoiceService::class)->recordPayment($invoice, $amount ?? $invoice->balanceDue(), today()->toDateString(), 'bank_transfer', $ref.' '.$invoice->invoice_number);
        });
    }

    private function invoices(): void
    {
        $service = app(InvoiceService::class);

        $a = $this->finalized('C-001', 165, [['PS71', 12], ['HS52', 20]]);
        $this->pay($a, 140);

        $b = $this->finalized('C-003', 150, [['KC53', 24], ['HP71', 8]]);
        $this->pay($b, 135, MoneyMath::percent($b->grand_total, 50));
        $this->pay($b, 125);

        $c = $this->finalized('C-002', 135, [['TA31', 30], ['HS11', 20]]);
        $this->pay($c, 108);

        $d = $this->finalized('C-004', 120, [['HS52', 16], ['TA31', 16]]);
        $this->pay($d, 96);

        $void = $this->finalized('C-005', 105, [['AT52', 8]]);
        $this->at(100, fn () => $service->void($void, 'Pesanan dibatalkan pelanggan'));

        $this->finalized('C-001', 95, [['PS91', 6], ['PS71', 8]]); // stays unpaid -> overdue

        $e = $this->finalized('C-003', 80, [['KC53', 12], ['AT52', 10]], $this->hub);
        $this->pay($e, 52);

        $f = $this->finalized('C-005', 65, [['HP71', 10], ['HS11', 24]]);
        $this->pay($f, 40);

        // Partial return on an unpaid invoice -> stays open, turns overdue later.
        $g = $this->finalized('C-004', 50, [['TA31', 20], ['PS71', 6]]);
        $this->at(44, function () use ($g) {
            $item = $g->items()->where('product_id', $this->p('PS71')->id)->firstOrFail();
            $cn = CreditNote::query()->create([
                'number' => DocumentNumber::next('credit_note', now()), 'invoice_id' => $g->id, 'customer_id' => $g->customer_id,
                'warehouse_id' => $g->warehouse_id, 'status' => 'draft', 'issue_date' => today(), 'reason' => 'Retur: 2 ban cacat sidewall',
            ]);
            $cn->items()->create(['product_id' => $item->product_id, 'invoice_item_id' => $item->id, 'qty' => 2, 'unit_price' => $item->unit_price]);
            app(CommercialFlowService::class)->postCreditNote($cn);
        });

        // Paid later through the KlikBCA import (see bank()).
        $this->finalized('C-001', 40, [['HS52', 24], ['TA31', 24]]);
        $this->finalized('C-003', 30, [['KC53', 16], ['HP71', 6]], $this->hub);

        $h = $this->finalized('C-002', 20, [['PS71', 10], ['HS11', 12]]);
        $this->pay($h, 10, MoneyMath::percent($h->grand_total, 40));

        $this->finalized('C-005', 10, [['AT52', 6], ['TA31', 12]]);

        // Penawaran -> sales order -> invoice, finalized in one go.
        $this->at(5, function () {
            $q = $this->quotation('C-001', 5, 'accepted', [['PS71', 6], ['HS52', 10]]);
            $commercial = app(CommercialFlowService::class);
            $commercial->convertSalesOrderToInvoice($commercial->convertQuotationToSalesOrder($q), finalize: true);
        });

        $this->draft('C-004', 2, [['HS11', 8], ['TA31', 8]]);

        foreach ([$a, $b, $c, $e] as $invoice) {
            $this->at((int) $invoice->issue_date->diffInDays($this->today) - 1, fn () => $service->createDeliveryNote($invoice->refresh(), [
                'driver_name' => 'Agus Setiawan', 'vehicle_plate' => 'B 9001 DMO', 'status' => 'delivered',
            ]));
        }
    }

    private function bank(): void
    {
        $open = Invoice::query()->with('customer')->whereIn('status', ['sent'])->whereDate('issue_date', '<=', today()->subDays(25))
            ->whereDate('issue_date', '>=', today()->subDays(45))->orderBy('issue_date')->get();
        $rows = [];
        $balance = '250000000.00';
        foreach ($open as $i => $invoice) {
            $date = $invoice->issue_date->copy()->addDays(14 + $i * 3);
            $balance = MoneyMath::add($balance, $invoice->grand_total);
            $rows[] = $this->csvRow($date, 'TRSF E-BANKING CR '.$date->format('dm').'/FTSCY/WS9'.(5000 + $i).' '.strtoupper($invoice->customer->name), $invoice->grand_total, 'CR', $balance);
        }
        $adminDate = today()->subDays(12);
        $balance = MoneyMath::sub($balance, '15000');
        $rows[] = $this->csvRow($adminDate, 'BIAYA ADM', '15000', 'DB', $balance);
        $balance = MoneyMath::add($balance, '3250000');
        $rows[] = $this->csvRow(today()->subDays(7), 'SETORAN TUNAI CABANG CONTOH', '3250000', 'CR', $balance);

        $from = today()->subDays(45)->format('d/m/Y');
        $to = today()->format('d/m/Y');
        $csv = "Informasi Rekening - Mutasi Rekening\nNo. rekening : 0001234567\nNama : PT KAIROS SUKSES SEJAHTERA\nPeriode : {$from} - {$to}\nKode Mata Uang : IDR\n\n"
            ."Tanggal Transaksi,Keterangan,Cabang,Jumlah,,Saldo\n".implode("\n", $rows)."\n";

        $bca = app(BcaMutationService::class);
        $bca->import($csv);
        foreach ($open as $invoice) {
            $mutation = BankMutation::query()->where('status', 'unmatched')->where('amount', $invoice->grand_total)->firstOrFail();
            $this->at((int) $mutation->txn_date->diffInDays($this->today), fn () => $bca->reconcile($mutation, $invoice->refresh()));
        }
    }

    private function csvRow(Carbon $date, string $description, string $amount, string $direction, string $balance): string
    {
        $fmt = fn (string $v) => strtr(MoneyMath::idr($v, true, false), ['.' => ',', ',' => '.']);

        return "'".$date->format('d/m/Y').",{$description},0000,\"{$fmt($amount)} {$direction}\",,\"{$fmt($balance)}\"";
    }

    private function accounting(): void
    {
        $engine = app(JournalEngineService::class);
        $this->at(180, fn () => $engine->postManual('Setoran modal awal', today(), [
            ['account_id' => $engine->accountId(Coa::BANK_BCA), 'debit' => '2500000000'],
            ['account_id' => $engine->accountId(Coa::MODAL), 'credit' => '2500000000', 'memo' => 'Modal disetor pemegang saham'],
        ]));

        $account = fn (string $code) => Account::query()->where('code', $code)->value('id');
        $supplier = fn (string $code) => Supplier::query()->where('code', $code)->value('id');

        foreach ([150, 120, 90, 60, 30] as $daysAgo) {
            $this->at($daysAgo, fn () => ExpenseResource::createAndBook([
                'expense_date' => today()->toDateString(), 'account_id' => $account('6-1200'), 'supplier_id' => $supplier('SUP-PCL'),
                'description' => 'Sewa gudang Cikarang Hub '.today()->translatedFormat('F Y'), 'amount' => '18000000', 'vat_amount' => '0', 'pph_type' => 'pph4_2',
            ]));
            $this->at($daysAgo - 2, fn () => ExpenseResource::createAndBook([
                'expense_date' => today()->toDateString(), 'account_id' => $account('6-1300'), 'payee_name' => 'Penyedia listrik kawasan',
                'description' => 'Listrik gudang Jakarta HQ', 'amount' => '4350000', 'vat_amount' => '0',
            ]));
        }
        $this->at(70, fn () => ExpenseResource::createAndBook([
            'expense_date' => today()->toDateString(), 'account_id' => $account('6-1400'), 'supplier_id' => $supplier('SUP-JAS'),
            'description' => 'Jasa angkut kontainer Priok ke gudang', 'amount' => '6500000', 'vat_amount' => '715000', 'pph_type' => 'pph23',
        ]));
        $this->at(15, fn () => ExpenseResource::createAndBook([
            'expense_date' => today()->toDateString(), 'account_id' => $account('6-1400'), 'supplier_id' => $supplier('SUP-JAS'),
            'description' => 'Jasa pengiriman ke pelanggan Bekasi', 'amount' => '3200000', 'vat_amount' => '352000', 'pph_type' => 'pph23',
        ]));

        $bill = $this->at(45, fn () => VendorBillResource::createBill([
            'supplier_id' => $supplier('SUP-KPP'), 'supplier_invoice_ref' => 'KPP/INV/DEMO/0412', 'expense_account_id' => $account('6-1500'),
            'bill_date' => today()->toDateString(), 'due_date' => today()->addDays(30)->toDateString(),
            'subtotal' => '12500000', 'vat_amount' => '1375000', 'pph_type' => 'pph23', 'status' => 'open',
        ]));
        $this->at(20, fn () => VendorBillResource::pay($bill, VendorBillResource::balance($bill), today()->toDateString(), 'bank_transfer', 'KPP-0412'));

        $this->at(9, fn () => VendorBillResource::createBill([
            'supplier_id' => $supplier('SUP-KPP'), 'supplier_invoice_ref' => 'KPP/INV/DEMO/0498', 'expense_account_id' => $account('6-1500'),
            'bill_date' => today()->toDateString(), 'due_date' => today()->addDays(30)->toDateString(),
            'subtotal' => '8000000', 'vat_amount' => '880000', 'pph_type' => 'pph23', 'status' => 'open',
        ]));
    }
}
