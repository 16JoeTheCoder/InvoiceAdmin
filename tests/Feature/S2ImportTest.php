<?php

namespace Tests\Feature;

use App\Contracts\ImportLandedCostInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Filament\Resources\ProductBatches\ProductBatchResource;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\PurchaseOrder;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\MoneyMath;
use App\Support\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class S2ImportTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warehouse = Warehouse::create(['code' => 'JKT', 'name' => 'Jakarta Utara', 'is_default' => true]);
    }

    /** @param list<array{qty:int, price:string, weight:string}> $lines @param list<array{type:string, amount:string, method:string}> $costs */
    private function makePo(array $lines, array $costs): PurchaseOrder
    {
        $supplier = Supplier::create(['code' => 'KMH', 'name' => 'Kumho Tire Co.', 'country' => 'KR']);
        $po = PurchaseOrder::create([
            'number' => 'PO/2026/12/'.str_pad((string) (PurchaseOrder::count() + 1), 4, '0', STR_PAD_LEFT),
            'supplier_id' => $supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'is_import' => true,
            'order_date' => '2026-12-01',
        ]);
        foreach ($lines as $i => $line) {
            $product = Product::create(['sku' => 'KMH-'.$po->id.'-'.$i, 'name' => 'Ecsta PS71 #'.$i, 'weight_kg' => $line['weight']]);
            $po->items()->create(['product_id' => $product->id, 'qty' => $line['qty'], 'unit_price' => $line['price']]);
        }
        foreach ($costs as $cost) {
            $po->landedCosts()->create(['type' => $cost['type'], 'amount' => $cost['amount'], 'allocation_method' => $cost['method']]);
        }

        return $po;
    }

    public static function methods(): array
    {
        return [['value'], ['qty'], ['weight']];
    }

    #[DataProvider('methods')]
    public function test_s2_allocation_sums_exactly_to_landed_cost(string $method): void
    {
        $po = $this->makePo([
            ['qty' => 7, 'price' => '1333333.33', 'weight' => '9.150'],
            ['qty' => 3, 'price' => '987654.32', 'weight' => '11.375'],
            ['qty' => 11, 'price' => '456789.01', 'weight' => '7.200'],
        ], [['type' => 'freight', 'amount' => '1000000.01', 'method' => $method]]);

        app(ImportLandedCostInterface::class)->allocateToPurchaseOrder($po);

        $items = $po->items()->get();
        $this->assertSame('1000000.01', MoneyMath::sum($items->pluck('landed_cost_alloc')));
        $this->assertSame('1000000.01', $po->fresh()->landed_cost_total);
        $this->assertSame('9333333.31', $items[0]->line_total);
    }

    public function test_s2_weight_falls_back_to_qty_when_products_weigh_nothing(): void
    {
        $po = $this->makePo([
            ['qty' => 1, 'price' => '100000', 'weight' => '0'],
            ['qty' => 3, 'price' => '100000', 'weight' => '0'],
        ], [['type' => 'port_trucking', 'amount' => '400000', 'method' => 'weight']]);

        app(ImportLandedCostInterface::class)->allocateToPurchaseOrder($po);

        $this->assertSame(['100000.00', '300000.00'], $po->items()->orderBy('id')->pluck('landed_cost_alloc')->all());
    }

    public function test_s2_landed_unit_cost_for_two_line_po_with_freight_and_duty(): void
    {
        $po = $this->makePo([
            ['qty' => 10, 'price' => '1200000', 'weight' => '10'],
            ['qty' => 20, 'price' => '400000', 'weight' => '8'],
        ], [
            ['type' => 'freight', 'amount' => '1000000', 'method' => 'value'],
            ['type' => 'customs_duty', 'amount' => '500000', 'method' => 'value'],
        ]);

        $service = app(ImportLandedCostInterface::class);
        $service->allocateToPurchaseOrder($po);
        $service->allocateToPurchaseOrder($po); // idempotent

        [$a, $b] = $po->items()->orderBy('id')->get()->all();
        $this->assertSame('900000.00', $a->landed_cost_alloc);
        $this->assertSame('1290000.00', $a->landed_unit_cost);
        $this->assertSame('600000.00', $b->landed_cost_alloc);
        $this->assertSame('430000.00', $b->landed_unit_cost);
        $this->assertSame('1500000.00', $po->fresh()->landed_cost_total);
    }

    public function test_s2_allocation_is_skipped_when_module_is_off(): void
    {
        app(ModuleRegistryInterface::class)->sync();
        app(ModuleRegistryInterface::class)->toggle('import_landed_cost', false);
        $po = $this->makePo([['qty' => 1, 'price' => '100000', 'weight' => '1']], [['type' => 'freight', 'amount' => '5000', 'method' => 'value']]);

        app(ImportLandedCostInterface::class)->allocateToPurchaseOrder($po);

        $this->assertSame('0.00', $po->items()->value('landed_cost_alloc'));
    }

    public function test_s2_fefo_batches_oldest_first_with_stock_only(): void
    {
        $product = Product::create(['sku' => 'KMH-FEFO', 'name' => 'Solus TA31']);
        $make = fn (string $dot, ?string $date, int $qty) => ProductBatch::create([
            'product_id' => $product->id, 'warehouse_id' => $this->warehouse->id,
            'dot_code' => $dot, 'mfg_date' => $date, 'qty_on_hand' => $qty,
        ]);
        $make('2525', '2025-06-16', 4);
        $make('0824', '2024-02-19', 2);
        $make('0123', '2023-01-02', 0);
        $make('----', null, 5);

        $this->assertSame(['0824', '2525', '----'], ProductBatchResource::fefoBatches($product->id, $this->warehouse->id)->pluck('dot_code')->all());
        $this->assertSame('danger', ProductBatchResource::ageColor(ProductBatchResource::ageMonths(now()->subMonths(25))));
        $this->assertSame('warning', ProductBatchResource::ageColor(18));
        $this->assertSame('success', ProductBatchResource::ageColor(3));
    }

    public function test_s2_transfer_slip_pdf_renders_and_velocity_is_infinite_without_sales(): void
    {
        $to = Warehouse::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $product = Product::create(['sku' => 'KMH-205-55R16', 'name' => 'Ecsta HS52', 'tire_size' => '205/55R16']);
        $batch = ProductBatch::create(['product_id' => $product->id, 'warehouse_id' => $this->warehouse->id, 'dot_code' => '3224', 'qty_on_hand' => 8]);
        $transfer = StockTransfer::create([
            'number' => 'TRF/2026/12/0001',
            'from_warehouse_id' => $this->warehouse->id,
            'to_warehouse_id' => $to->id,
            'transfer_date' => '2026-12-13',
        ]);
        $transfer->items()->create(['product_id' => $product->id, 'batch_id' => $batch->id, 'qty' => 4]);

        $bytes = Pdf::render('pdf.stock-transfer', ['transfer' => $transfer->load(['fromWarehouse', 'toWarehouse', 'items.product', 'items.batch'])]);

        $this->assertStringStartsWith('%PDF-', $bytes);
        $this->assertSame('∞', StockTransferResource::daysOfStock($product->id, $to->id));
    }

    public function test_s2_resource_pages_render(): void
    {
        $this->actingAs(tap(\App\Models\User::factory()->create(), fn ($u) => $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web'))));
        $to = Warehouse::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $product = Product::create(['sku' => 'KMH-R', 'name' => 'Crugen HP71']);
        ProductBatch::create(['product_id' => $product->id, 'warehouse_id' => $this->warehouse->id, 'dot_code' => '1224', 'mfg_date' => '2024-03-18', 'qty_on_hand' => 3]);
        $transfer = StockTransfer::create(['number' => 'TRF/2026/12/0002', 'from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $to->id, 'transfer_date' => '2026-12-13']);
        $transfer->items()->create(['product_id' => $product->id, 'qty' => 2]);

        Livewire::test(\App\Filament\Resources\ProductBatches\Pages\ListProductBatches::class)->assertOk()->assertSee('1224');
        Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ListStockTransfers::class)->assertOk()->assertSee('TRF/2026/12/0002');
        Livewire::test(\App\Filament\Resources\StockTransfers\Pages\CreateStockTransfer::class)->assertOk();
        Livewire::test(\App\Filament\Resources\StockTransfers\Pages\ViewStockTransfer::class, ['record' => $transfer->getRouteKey()])
            ->assertOk()->assertSee('Crugen HP71')->assertSee('∞');

        Livewire::test(\App\Filament\Resources\StockTransfers\Pages\CreateStockTransfer::class)
            ->fillForm(['from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $this->warehouse->id, 'transfer_date' => '2026-12-13'])
            ->call('create')
            ->assertHasFormErrors(['to_warehouse_id' => 'different']);
    }

    public function test_s2_transfer_ship_and_receive_move_stock(): void
    {
        $this->actingAs(tap(\App\Models\User::factory()->create(), fn ($u) => $u->assignRole(\Spatie\Permission\Models\Role::findOrCreate('Super Admin', 'web'))));
        $to = Warehouse::create(['code' => 'SBY', 'name' => 'Surabaya']);
        $product = Product::create(['sku' => 'KMH-LC', 'name' => 'Ecsta PS91']);
        $ledger = app(\App\Contracts\StockLedgerInterface::class);
        try {
            $ledger->adjustStock($product, $this->warehouse->id, 10, 'adjustment', 'opening', null, '750000');
        } catch (\LogicException $e) {
            $this->markTestSkipped('StockLedgerService (S1) not implemented yet: '.$e->getMessage());
        }
        $transfer = StockTransfer::create(['number' => 'TRF/2026/12/0003', 'from_warehouse_id' => $this->warehouse->id, 'to_warehouse_id' => $to->id, 'transfer_date' => '2026-12-13']);
        $transfer->items()->create(['product_id' => $product->id, 'qty' => 4]);
        $page = \App\Filament\Resources\StockTransfers\Pages\ViewStockTransfer::class;

        Livewire::test($page, ['record' => $transfer->getRouteKey()])->callAction('ship');
        $this->assertSame('in_transit', $transfer->fresh()->status);
        $this->assertSame(6, $ledger->getAvailableStock($product->id, $this->warehouse->id));

        Livewire::test($page, ['record' => $transfer->getRouteKey()])->callAction('receive')->assertDispatched('kairos:celebrate');
        $this->assertSame('received', $transfer->fresh()->status);
        $this->assertSame(4, $ledger->getAvailableStock($product->id, $to->id));
    }
}
