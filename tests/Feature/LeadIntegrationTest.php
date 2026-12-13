<?php

namespace Tests\Feature;

use App\Filament\Pages\ModuleManagerPage;
use App\Filament\Pages\UiStudioPage;
use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeadIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(string $role): User
    {
        $this->seed(DatabaseSeeder::class);

        return tap(User::factory()->create(), fn (User $u) => $u->assignRole($role));
    }

    public function test_lead_roles_gate_resources_by_department(): void
    {
        $warehouse = $this->userWithRole('Warehouse');
        $this->actingAs($warehouse);
        $this->get(ProductResource::getUrl('index'))->assertOk();
        $this->get(InvoiceResource::getUrl('index'))->assertOk(); // read-only for warehouse
        $this->get(InvoiceResource::getUrl('create'))->assertForbidden();
        $this->get('/admin/accounts')->assertForbidden();
        $this->get(ModuleManagerPage::getUrl())->assertForbidden();
        $this->get(UiStudioPage::getUrl())->assertForbidden();

        $sales = User::factory()->create()->assignRole('Sales');
        $this->actingAs($sales);
        $this->get(InvoiceResource::getUrl('create'))->assertOk();
        $this->get(ProductResource::getUrl('create'))->assertForbidden();

        $nobody = User::factory()->create();
        $this->actingAs($nobody)->get(ProductResource::getUrl('index'))->assertForbidden();
    }

    public function test_lead_quick_view_statement_and_activity_timeline(): void
    {
        $admin = $this->userWithRole('Super Admin');
        $this->actingAs($admin);

        $product = Product::create(['sku' => 'KUM-TEST-1', 'name' => 'Ecsta PS71 225/45R17', 'brand' => 'Kumho']);
        $product->update(['sell_price_b2b' => '1250000.00']);

        Livewire::test(ListProducts::class)
            ->mountTableAction('quickView', $product)
            ->assertHasNoErrors()
            ->assertSee('KUM-TEST-1');

        Livewire::test(ActivityLogRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class])
            ->assertOk()
            ->assertSee('sell_price_b2b');

        $customer = Customer::create(['code' => 'C-001', 'name' => 'PT Maju Motor', 'type' => 'b2b']);
        Livewire::test(ListCustomers::class)
            ->callTableAction('statement', $customer, ['from' => now()->subMonth()->toDateString(), 'to' => now()->toDateString()])
            ->assertHasNoTableActionErrors()
            ->assertFileDownloaded('Statement-C-001.pdf');
    }

    public function test_lead_pph22_import_is_not_capitalised_into_stock_cost(): void
    {
        $this->seed(DatabaseSeeder::class);
        $supplier = \App\Models\Supplier::create(['code' => 'SUP-KR', 'name' => 'Kumho Tire Co. (demo)', 'country' => 'KR']);
        $warehouse = \App\Models\Warehouse::create(['code' => 'JKT', 'name' => 'Jakarta HQ', 'is_default' => true]);
        $product = Product::create(['sku' => 'KUM-IMP-1', 'name' => 'Crugen HP71 235/60R18', 'brand' => 'Kumho']);
        $po = \App\Models\PurchaseOrder::create(['number' => 'PO-T-1', 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'status' => 'ordered', 'is_import' => true, 'order_date' => now()]);
        $po->items()->create(['product_id' => $product->id, 'qty' => 10, 'unit_price' => '1000000']);
        $po->landedCosts()->create(['type' => 'freight', 'amount' => '1000000', 'allocation_method' => 'value']);
        $po->landedCosts()->create(['type' => 'pph22_import', 'amount' => '250000', 'allocation_method' => 'value']);

        app(\App\Contracts\ImportLandedCostInterface::class)->allocateToPurchaseOrder($po);

        $item = $po->items()->first();
        $this->assertSame('1000000.00', (string) $item->landed_cost_alloc);
        $this->assertSame('1100000.00', (string) $item->landed_unit_cost);
        $this->assertSame('1250000.00', (string) $po->fresh()->landed_cost_total);
    }
}
