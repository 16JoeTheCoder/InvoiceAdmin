<?php

namespace Tests\Feature;

use App\Contracts\ModuleRegistryInterface;
use App\Filament\Pages\ModuleManagerPage;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Models\Customer;
use App\Models\ErpModule;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P2PaletteModulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_palette_builds_a_prefilled_invoice_link_from_a_sentence(): void
    {
        [$customer, , $product] = $this->world();

        $res = $this->getJson('/admin/palette?q='.urlencode('new invoice for sekawan 2x 275/40R20 final 5,9jt'))->assertOk();
        $first = $res->json('results.0');
        $this->assertSame('create', $first['kind']);
        $this->assertStringContainsString('Sekawan Ban', $first['title']);
        parse_str((string) parse_url($first['url'], PHP_URL_QUERY), $params);
        $this->assertSame(['customer' => (string) $customer->id, 'final' => '5900000', 'product' => (string) $product->id, 'qty' => '2'], array_intersect_key($params, array_flip(['customer', 'final', 'product', 'qty'])));
    }

    public function test_prefilled_create_page_lands_on_the_typed_final_price(): void
    {
        [$customer, $warehouse, $product] = $this->world();

        $this->get("/admin/invoices/create?customer={$customer->id}&product={$product->id}&qty=2&final=5895000")->assertOk();

        Livewire::withQueryParams(['customer' => $customer->id, 'product' => $product->id, 'qty' => 2, 'final' => '5895000'])
            ->test(CreateInvoice::class)
            ->assertSet('data.customer_id', $customer->id)
            ->assertSet('data.warehouse_id', $warehouse->id)
            ->assertSet('data.target_total', '5895000.00')
            ->fillForm(['invoice_number' => 'INV/2026/12/0700', 'trx_code' => '04'])
            ->call('create')
            ->assertHasNoFormErrors();

        $invoice = Invoice::query()->where('invoice_number', 'INV/2026/12/0700')->firstOrFail();
        $this->assertSame('5895000.00', $invoice->grand_total);
        $this->assertSame(2, (int) $invoice->items()->value('qty'));
    }

    public function test_palette_finds_records_navigation_and_switches(): void
    {
        [$customer, , $product] = $this->world();

        $titles = fn (string $q) => collect($this->getJson('/admin/palette?q='.urlencode($q))->assertOk()->json('results'))->pluck('title')->all();

        $this->assertContains('Sekawan Ban', $titles('sekawan'));
        $this->assertContains('KUM-1 · Kumho 275/40R20', $titles('275/40R20'));
        $this->assertContains('Invoices', $titles('invoices'));
        $this->assertContains('Switch theme to Mono', $titles('theme mono'));
        $this->assertNotEmpty($titles(''));

        // Modules that are off never show up, even by name.
        app(ModuleRegistryInterface::class)->toggle('purchase_orders', false);
        $this->assertNotContains('Purchase orders', $titles('purchase orders'));
    }

    public function test_palette_needs_a_signed_in_user(): void
    {
        $this->get('/admin/palette?q=x')->assertRedirect();
    }

    public function test_essentials_preset_and_command(): void
    {
        $this->admin();
        Livewire::test(ModuleManagerPage::class)->call('applyPreset', 'essentials')->assertRedirect();
        $this->assertEqualsCanonicalizing(ModuleCatalog::ESSENTIALS_KEYS, ErpModule::query()->where('is_enabled', true)->where('is_core', false)->pluck('key')->all());
        $this->get('/admin/settings/modules')->assertOk()->assertSee('Essentials')->assertSee('API & AI access');

        $this->artisan('kairos:modules', ['preset' => 'full', '--once' => true])->assertSuccessful();
        $this->assertSame(ErpModule::query()->where('is_core', false)->count(), ErpModule::query()->where('is_enabled', true)->where('is_core', false)->count());
        $this->artisan('kairos:modules', ['preset' => 'essentials', '--once' => true])->expectsOutputToContain('nothing changed')->assertSuccessful();
        @unlink(storage_path('app/.modules-preset'));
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
        $this->admin();

        return [
            Customer::query()->create(['code' => 'C001', 'name' => 'Sekawan Ban', 'type' => 'b2b', 'npwp_16' => '0123456789012345', 'nitku_22' => '0123456789012345000000', 'payment_terms_days' => 0]),
            Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta', 'is_default' => true]),
            Product::query()->create(['sku' => 'KUM-1', 'name' => 'Kumho 275/40R20', 'tire_size' => '275/40R20', 'sell_price_b2b' => '2950450', 'sell_price_b2c' => '2950450']),
        ];
    }
}
