<?php

namespace Tests\Feature;

use App\Contracts\StockLedgerInterface;
use App\Enums\PurchaseOrderStatus;
use App\Events\PurchaseOrderReceived;
use App\Exceptions\InsufficientStockException;
use App\Filament\Pages\StockOpnamePage;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderActions;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Filament\Resources\Warehouses\Pages\ListWarehouses;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CatalogSpreadsheetService;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

class S1InventoryTest extends TestCase
{
    use RefreshDatabase;

    private StockLedgerInterface $ledger;

    private Warehouse $main;

    private Warehouse $branch;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ledger = app(StockLedgerInterface::class);
        $this->main = Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta Utara', 'is_default' => true]);
        $this->branch = Warehouse::query()->create(['code' => 'SBY', 'name' => 'Surabaya']);
        $this->supplier = Supplier::query()->create(['code' => 'KUMHO', 'name' => 'Kumho Tire Co.', 'country' => 'KR']);
    }

    private function product(string $sku): Product
    {
        return Product::query()->create(['sku' => $sku, 'name' => "Kumho {$sku}", 'brand' => 'Kumho', 'tire_size' => '205/55R16']);
    }

    /** @param list<array{0: Product, 1: int, 2: string, 3?: string}> $lines */
    private function po(array $lines, string $number): PurchaseOrder
    {
        $po = PurchaseOrder::query()->create([
            'number' => $number, 'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->main->id,
            'status' => PurchaseOrderStatus::Ordered, 'order_date' => now()->toDateString(),
        ]);
        foreach ($lines as $line) {
            $po->items()->create(['product_id' => $line[0]->id, 'qty' => $line[1], 'unit_price' => $line[2], 'dot_code' => $line[3] ?? null]);
        }

        return $po;
    }

    private function level(Product $product, Warehouse $warehouse): int
    {
        return (int) StockLevel::query()->where(['product_id' => $product->id, 'warehouse_id' => $warehouse->id])->value('qty_on_hand');
    }

    public function test_s1_receive_po_raises_stock_writes_movements_and_blends_wac(): void
    {
        $a = $this->product('KU-A');
        $b = $this->product('KU-B');

        $first = $this->po([[$a, 10, '1000000.00', '2524'], [$b, 4, '500000.00']], 'PO/1');
        $this->ledger->receivePurchaseOrder($first);

        $this->assertSame(10, $this->level($a, $this->main));
        $this->assertSame(4, $this->level($b, $this->main));
        $this->assertSame(2, StockMovement::query()->where('type', 'po_receive')->count());
        $this->assertSame(PurchaseOrderStatus::Received, $first->fresh()->status);
        $this->assertNotNull($first->fresh()->received_at);
        $this->assertSame(10, $first->items()->where('product_id', $a->id)->value('qty_received'));
        $this->assertSame('1000000.00', $a->fresh()->buy_price_wac);

        $batch = ProductBatch::query()->where('product_id', $a->id)->firstOrFail();
        $this->assertSame([25, 2024, '2024-06-17', 10], [$batch->mfg_week, $batch->mfg_year, $batch->mfg_date->toDateString(), $batch->qty_on_hand]);

        // Second receipt at a new price: (10 × 1,000,000 + 5 × 1,300,000) / 15 = 1,100,000
        $this->ledger->receivePurchaseOrder($this->po([[$a, 5, '1300000.00']], 'PO/2'));
        $this->assertSame(15, $this->level($a, $this->main));
        $this->assertSame('1100000.00', $a->fresh()->buy_price_wac);

        $this->expectException(\DomainException::class);
        $this->ledger->receivePurchaseOrder($first);
    }

    public function test_s1_deduct_for_invoice_blocks_negative_stock_and_snapshots_cogs(): void
    {
        $a = $this->product('KU-A');
        $this->ledger->receivePurchaseOrder($this->po([[$a, 3, '800000.00']], 'PO/1'));
        $customer = Customer::query()->create(['code' => 'C001', 'name' => 'Bengkel Maju']);

        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV/1', 'customer_id' => $customer->id, 'warehouse_id' => $this->main->id,
            'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(30)->toDateString(),
        ]);
        $invoice->items()->create(['product_id' => $a->id, 'qty' => 5, 'unit_price' => '1000000.00']);

        try {
            $this->ledger->deductForInvoice($invoice);
            $this->fail('Expected InsufficientStockException');
        } catch (InsufficientStockException) {
        }
        $this->assertSame(3, $this->level($a, $this->main));
        $this->assertSame(0, StockMovement::query()->where('type', 'invoice_deduct')->count());

        $invoice->items()->update(['qty' => 2]);
        $this->ledger->deductForInvoice($invoice->fresh());
        $this->assertSame(1, $this->level($a, $this->main));
        $this->assertSame('1600000.00', $invoice->fresh()->cogs_total);
        $this->assertSame('800000.00', $invoice->items()->value('unit_cogs'));

        $this->ledger->reverseForVoidInvoice($invoice->fresh());
        $this->assertSame(3, $this->level($a, $this->main));
        $this->assertSame('800000.00', $a->fresh()->buy_price_wac);
    }

    public function test_s1_transfer_ship_and_receive_moves_qty_and_batch(): void
    {
        $a = $this->product('KU-A');
        $this->ledger->receivePurchaseOrder($this->po([[$a, 8, '900000.00', '0125']], 'PO/1'));
        $batch = ProductBatch::query()->firstOrFail();

        $transfer = StockTransfer::query()->create([
            'number' => 'TRF/1', 'from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->branch->id,
            'status' => 'draft', 'transfer_date' => now()->toDateString(),
        ]);
        $transfer->items()->create(['product_id' => $a->id, 'batch_id' => $batch->id, 'qty' => 3]);

        $this->ledger->transferStock($transfer, 'ship');
        $this->assertSame(5, $this->level($a, $this->main));
        $this->assertSame(0, $this->level($a, $this->branch));
        $this->assertSame('in_transit', $transfer->fresh()->status);
        $this->assertSame(5, $batch->fresh()->qty_on_hand);

        $this->ledger->transferStock($transfer->fresh(), 'receive');
        $this->assertSame(3, $this->level($a, $this->branch));
        $this->assertSame('received', $transfer->fresh()->status);
        $this->assertSame(3, (int) ProductBatch::query()->where(['warehouse_id' => $this->branch->id, 'dot_code' => '0125'])->value('qty_on_hand'));
        $this->assertSame(8, $this->ledger->getAvailableStock($a->id));
        $this->assertSame(3, $this->ledger->getAvailableStock($a->id, $this->branch->id));
    }

    public function test_s1_catalog_spreadsheet_round_trip(): void
    {
        $a = $this->product('KU-A');
        $a->update(['sell_price_b2b' => '1150000.00', 'sell_price_b2c' => '1250000.50', 'min_stock_alert' => 4, 'load_speed_index' => '91V']);
        $this->ledger->adjustStock($a, $this->main->id, 12, 'adjustment', 'Opening');
        $this->ledger->adjustStock($a, $this->branch->id, 2, 'adjustment', 'Opening');
        $this->product('KU-B');

        $service = app(CatalogSpreadsheetService::class);
        foreach (['xlsx', 'csv'] as $format) {
            $path = $service->export($format);
            $before = StockMovement::query()->count();

            $summary = $service->import($path);
            $this->assertSame(['created' => 0, 'updated' => 3, 'adjusted' => 0, 'errors' => []], $summary, $format);
            $this->assertSame($before, StockMovement::query()->count());
            unlink($path);
        }

        // Wipe and re-import into a fresh catalog: products + stock come back identical.
        $path = $service->export('xlsx');
        $fresh = Product::query()->orderBy('sku')->get(['sku', 'name', 'brand', 'tire_size', 'load_speed_index', 'sell_price_b2b', 'sell_price_b2c', 'min_stock_alert'])->toArray();
        StockLevel::query()->update(['qty_on_hand' => 0]);
        Product::query()->where('sku', 'KU-B')->delete();
        Product::query()->where('sku', 'KU-A')->update(['sell_price_b2b' => 1, 'name' => 'stale']);

        $summary = $service->import($path);
        unlink($path);
        $this->assertSame(['created' => 1, 'updated' => 2, 'adjusted' => 2, 'errors' => []], $summary);
        $this->assertSame($fresh, Product::query()->orderBy('sku')->get(['sku', 'name', 'brand', 'tire_size', 'load_speed_index', 'sell_price_b2b', 'sell_price_b2c', 'min_stock_alert'])->toArray());
        $this->assertSame(12, $this->level($a, $this->main));
        $this->assertSame(2, $this->level($a, $this->branch));
    }

    public function test_s1_po_totals_use_effective_11_percent_vat_and_receive_flow_dispatches_event(): void
    {
        $totals = PurchaseOrderActions::totals([['qty' => 10, 'unit_price' => '1000000']], ['250000'], false);
        $this->assertSame(['subtotal' => '10000000.00', 'vat_amount' => '1100000.00', 'landed_cost_total' => '250000.00', 'grand_total' => '11350000.00'], $totals);
        $this->assertSame('0.00', PurchaseOrderActions::totals([['qty' => 1, 'unit_price' => '500']], [], true)['vat_amount']);

        Event::fake([PurchaseOrderReceived::class]);
        $a = $this->product('KU-A');
        $po = $this->po([[$a, 4, '750000.00']], 'PO/1');
        PurchaseOrderActions::recalculate($po);
        $this->assertSame('3330000.00', $po->fresh()->grand_total);

        PurchaseOrderActions::receive($po);
        $this->assertSame(4, $this->level($a, $this->main));
        Event::assertDispatched(PurchaseOrderReceived::class);
    }

    public function test_s1_filament_pages_render_and_stock_opname_commits_variances(): void
    {
        $this->actingAs(tap(\App\Models\User::factory()->create(), fn ($u) => $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web'))));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $a = $this->product('KU-A');
        $b = $this->product('KU-B');
        $this->ledger->adjustStock($a, $this->main->id, 10);
        $this->ledger->adjustStock($b, $this->main->id, 5);
        $po = $this->po([[$a, 2, '100000.00']], 'PO/1');

        foreach ([ListProducts::class, ListWarehouses::class, ListSuppliers::class, ListStockMovements::class, ListPurchaseOrders::class] as $page) {
            Livewire::test($page)->assertOk();
        }
        Livewire::test(CreateProduct::class)->assertOk();
        Livewire::test(ViewProduct::class, ['record' => $a->getRouteKey()])->assertOk()->assertSee('Jakarta Utara');
        $undoRepeaterFake = Repeater::fake();
        Livewire::test(CreatePurchaseOrder::class)
            ->fillForm([
                'supplier_id' => $this->supplier->id, 'warehouse_id' => $this->main->id, 'order_date' => '2026-12-01', 'is_import' => false,
                'items' => [['product_id' => $b->id, 'qty' => 3, 'unit_price' => '400000', 'dot_code' => '1026']],
                'landedCosts' => [],
            ])
            ->call('create')
            ->assertHasNoFormErrors();
        $undoRepeaterFake();
        $created = PurchaseOrder::query()->where('number', 'like', 'PO/2026/12/%')->sole();
        $this->assertSame(['1200000.00', '1332000.00'], [$created->subtotal, $created->grand_total]);
        Livewire::test(EditPurchaseOrder::class, ['record' => $po->getRouteKey()])->assertOk()->assertSee('Rp 200.000');
        Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
            ->assertOk()->assertSee('PO/1')
            ->mountAction('receiveGoods')->assertActionMounted('receiveGoods')
            ->callMountedAction()->assertHasNoActionErrors()->assertDispatched('kairos:celebrate');
        $this->assertSame(12, $this->level($a, $this->main));

        Livewire::test(StockOpnamePage::class)
            ->assertOk()
            ->assertSee('KU-A')
            ->set('counts.'.$a->id, '8')
            ->set('counts.'.$b->id, '5')
            ->call('commit')
            ->assertNotified();

        $this->assertSame(8, $this->level($a, $this->main));
        $this->assertSame(5, $this->level($b, $this->main));
        $movement = StockMovement::query()->where('note', 'like', 'Stock opname %')->sole();
        $this->assertSame(-4, $movement->qty_delta); // 12 after receiving PO/1, counted 8
    }
}
