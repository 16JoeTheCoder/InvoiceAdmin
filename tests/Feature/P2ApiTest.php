<?php

namespace Tests\Feature;

use App\Contracts\ModuleRegistryInterface;
use App\Filament\Resources\ApiKeys\Pages\ListApiKeys;
use App\Models\ApiKey;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class P2ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_is_off_until_the_module_is_switched_on_and_needs_a_valid_key(): void
    {
        [, $token] = ApiKey::issue('test', array_keys(ApiKey::SCOPES));
        $this->getJson('/api/v1/summary', ['Authorization' => "Bearer {$token}"])->assertForbidden();

        $this->modules();
        $this->getJson('/api/v1/summary')->assertUnauthorized();
        $this->getJson('/api/v1/summary', ['Authorization' => 'Bearer kai_aaaaaaaa_'.str_repeat('x', 40)])->assertUnauthorized();
        $this->getJson('/api/v1/summary', ['Authorization' => "Bearer {$token}"])->assertOk()->assertJsonPath('data.currency', 'IDR');
        $this->assertSame(1, ApiKey::query()->value('use_count'));
        $this->assertNotSame($token, ApiKey::query()->value('token_hash'));
    }

    public function test_scopes_revocation_and_expiry(): void
    {
        $this->modules();
        [$key, $token] = ApiKey::issue('only products', ['products:read']);
        $auth = ['Authorization' => "Bearer {$token}"];
        $this->getJson('/api/v1/products', $auth)->assertOk();
        $this->getJson('/api/v1/invoices', $auth)->assertForbidden();

        $key->update(['expires_at' => now()->subMinute()]);
        $this->getJson('/api/v1/products', $auth)->assertUnauthorized();
        $key->update(['expires_at' => null, 'revoked_at' => now()]);
        $this->getJson('/api/v1/products', $auth)->assertUnauthorized();
    }

    public function test_rest_reads_invoices_and_products(): void
    {
        $this->modules();
        $invoice = $this->invoice();
        [, $token] = ApiKey::issue('all', array_keys(ApiKey::SCOPES));
        $auth = ['Authorization' => "Bearer {$token}"];

        $this->getJson('/api/v1/invoices?customer=sekawan', $auth)->assertOk()->assertJsonPath('data.0.number', 'INV/2026/12/0900');
        $this->getJson('/api/v1/invoices/'.$invoice->invoice_number, $auth)->assertOk()->assertJsonPath('data.lines.0.sku', 'KUM-1')->assertJsonPath('data.grand_total', $invoice->grand_total);
        $this->getJson('/api/v1/products?q=275/40R20', $auth)->assertOk()->assertJsonPath('data.0.sku', 'KUM-1');
        $this->getJson('/api/v1/invoices?status=bogus', $auth)->assertUnprocessable();
    }

    public function test_mcp_lists_only_allowed_tools_and_answers_calls(): void
    {
        $this->modules();
        $this->invoice();
        [, $token] = ApiKey::issue('assistant', ['invoices:read', 'reports:read']);
        $mcp = fn (array $body) => $this->postJson('/api/v1/mcp', ['jsonrpc' => '2.0'] + $body, ['Authorization' => "Bearer {$token}"]);

        $mcp(['id' => 1, 'method' => 'initialize', 'params' => []])->assertOk()->assertJsonPath('result.serverInfo.name', 'kairos-erp');
        $mcp(['method' => 'notifications/initialized'])->assertStatus(202);
        $tools = collect($mcp(['id' => 2, 'method' => 'tools/list'])->json('result.tools'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['business_summary', 'search_invoices', 'get_invoice'], $tools);

        $call = $mcp(['id' => 3, 'method' => 'tools/call', 'params' => ['name' => 'get_invoice', 'arguments' => ['invoice' => 'INV/2026/12/0900']]])->assertOk();
        $this->assertSame('INV/2026/12/0900', $call->json('result.structuredContent.number'));

        $mcp(['id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'search_products', 'arguments' => []]])->assertJsonPath('result.isError', true);
        $mcp(['id' => 5, 'method' => 'nope'])->assertJsonPath('error.code', -32601);
    }

    public function test_admin_makes_and_revokes_a_key_from_the_panel(): void
    {
        $this->modules();
        $user = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']);
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));
        $this->actingAs($user);

        $this->get('/admin/api-keys')->assertOk();
        Livewire::test(ListApiKeys::class)
            ->callAction('newKey', ['name' => 'Claude', 'scopes' => ['reports:read']])
            ->assertNotified();
        $key = ApiKey::query()->firstOrFail();
        $this->assertSame(['reports:read'], $key->scopes_json);

        Livewire::test(ListApiKeys::class)->callTableAction('revoke', $key);
        $this->assertNotNull($key->fresh()->revoked_at);
    }

    private function modules(): void
    {
        app(ModuleRegistryInterface::class)->sync();
        app(ModuleRegistryInterface::class)->toggle('api_access', true);
    }

    private function invoice(): Invoice
    {
        $customer = Customer::query()->create(['code' => 'C001', 'name' => 'Sekawan Ban', 'type' => 'b2b', 'npwp_16' => '0123456789012345', 'nitku_22' => '0123456789012345000000', 'payment_terms_days' => 0]);
        $warehouse = Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta', 'is_default' => true]);
        $product = Product::query()->create(['sku' => 'KUM-1', 'name' => 'Kumho 275/40R20', 'tire_size' => '275/40R20', 'sell_price_b2b' => '2950450', 'sell_price_b2c' => '2950450']);
        $invoice = Invoice::query()->create(['invoice_number' => 'INV/2026/12/0900', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'status' => 'draft', 'issue_date' => '2026-12-14', 'due_date' => '2026-12-14', 'trx_code' => '04']);
        $invoice->items()->create(['product_id' => $product->id, 'qty' => 2, 'unit_price' => '2950450', 'discount' => '0']);

        return app(\App\Services\InvoiceService::class)->recalculate($invoice);
    }
}
