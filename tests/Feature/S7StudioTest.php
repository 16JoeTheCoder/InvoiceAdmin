<?php

namespace Tests\Feature;

use App\Contracts\CustomFieldRendererInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Enums\InvoiceStatus;
use App\Filament\Pages\CompanySettingsPage;
use App\Filament\Pages\ModuleManagerPage;
use App\Filament\Pages\UiStudioPage;
use App\Filament\Resources\CustomFieldDefinitions\CustomFieldDefinitionResource;
use App\Filament\Widgets\ArAgingWidget;
use App\Filament\Widgets\KpiOverviewWidget;
use App\Filament\Widgets\ReorderAlertsWidget;
use App\Filament\Widgets\RevenueCogsChartWidget;
use App\Filament\Widgets\TopSkusWidget;
use App\Models\Customer;
use App\Models\CustomFieldDefinition;
use App\Models\ErpModule;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\UiPreference;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\ModuleCatalog;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\Column;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class S7StudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        app(ModuleRegistryInterface::class)->sync();
    }

    protected function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('Super Admin', 'web'));

        return $user;
    }

    protected function definitions(): void
    {
        CustomFieldDefinition::query()->create(['entity_type' => 'product', 'field_key' => 'ply_rating', 'label' => 'Ply rating', 'field_type' => 'text']);
        CustomFieldDefinition::query()->create(['entity_type' => 'product', 'field_key' => 'tread_depth', 'label' => 'Tread depth', 'field_type' => 'number', 'is_required' => true]);
        CustomFieldDefinition::query()->create(['entity_type' => 'product', 'field_key' => 'grade', 'label' => 'Grade', 'field_type' => 'select', 'options_json' => ['A', 'B']]);
        CustomFieldDefinition::query()->create(['entity_type' => 'product', 'field_key' => 'retired', 'label' => 'Retired', 'field_type' => 'text', 'is_active' => false]);
        CustomFieldDefinition::query()->create(['entity_type' => 'customer', 'field_key' => 'region', 'label' => 'Region', 'field_type' => 'text']);
    }

    public function test_s7_renderer_returns_nothing_when_module_off(): void
    {
        $this->definitions();
        app(ModuleRegistryInterface::class)->toggle('custom_fields', false);

        $renderer = app(CustomFieldRendererInterface::class);
        $this->assertSame([], $renderer->getFormComponentsForEntity('product'));
        $this->assertSame([], $renderer->getTableColumnsForEntity('product'));
    }

    public function test_s7_renderer_returns_one_component_per_active_definition(): void
    {
        $this->definitions();
        $renderer = app(CustomFieldRendererInterface::class);

        $components = $renderer->getFormComponentsForEntity('product');
        $this->assertCount(1, $components);
        $this->assertInstanceOf(Section::class, $components[0]);

        $fields = $components[0]->getDefaultChildComponents();
        $this->assertCount(3, $fields);
        $this->assertContainsOnlyInstancesOf(Field::class, $fields);
        $this->assertSame(
            ['custom_fields_json.ply_rating', 'custom_fields_json.tread_depth', 'custom_fields_json.grade'],
            array_map(fn (Field $f) => $f->getName(), $fields),
        );

        $columns = $renderer->getTableColumnsForEntity('product');
        $this->assertCount(3, $columns);
        $this->assertContainsOnlyInstancesOf(Column::class, $columns);
        $this->assertTrue($columns[0]->isToggledHiddenByDefault());

        $this->assertSame([], $renderer->getFormComponentsForEntity('invoice'));
    }

    public function test_s7_custom_field_value_persists_on_product(): void
    {
        $this->definitions();
        $field = app(CustomFieldRendererInterface::class)->getFormComponentsForEntity('product')[0]->getDefaultChildComponents()[0];

        $state = ['sku' => 'KUM-2055516', 'name' => 'Kumho Ecsta HS52 205/55R16'];
        data_set($state, $field->getName(), '8PR');
        $product = Product::query()->create($state);

        $this->assertSame('8PR', $product->fresh()->custom_fields_json['ply_rating']);
    }

    public function test_s7_presets_switch_optional_modules(): void
    {
        $this->actingAs($this->superAdmin());

        Livewire::test(ModuleManagerPage::class)->call('applyPreset', 'minimal')->assertRedirect();

        $on = ErpModule::query()->where('is_enabled', true)->pluck('key')->all();
        $this->assertSame(ModuleCatalog::MINIMAL_KEYS, $on);

        Livewire::test(ModuleManagerPage::class)->call('applyPreset', 'full');
        $this->assertSame(0, ErpModule::query()->where('is_enabled', false)->count());
    }

    public function test_s7_toggle_cascades_dependencies(): void
    {
        $this->actingAs($this->superAdmin());
        $registry = app(ModuleRegistryInterface::class);

        Livewire::test(ModuleManagerPage::class)->call('toggle', 'warehouses_multi');
        $this->assertFalse($registry->isEnabled('warehouses_multi'));
        $this->assertFalse($registry->isEnabled('stock_transfers'));

        Livewire::test(ModuleManagerPage::class)->call('toggle', 'stock_transfers');
        $this->assertTrue($registry->isEnabled('stock_transfers'));
        $this->assertTrue($registry->isEnabled('warehouses_multi'));
    }

    public function test_s7_module_manager_is_super_admin_only(): void
    {
        $this->actingAs(User::factory()->create())->get(ModuleManagerPage::getUrl())->assertForbidden();
        $this->actingAs($this->superAdmin())->get(ModuleManagerPage::getUrl())->assertOk()->assertSee('data-gsap="flip-grid"', false);
    }

    public function test_s7_settings_pages_render(): void
    {
        $this->definitions();
        $this->actingAs($this->superAdmin());

        $this->get(UiStudioPage::getUrl())->assertOk()->assertSee('INV/'.now()->format('Y/m').'/0001');
        $this->get(CompanySettingsPage::getUrl())->assertOk();
        $this->get(CustomFieldDefinitionResource::getUrl())->assertOk()->assertSee('ply_rating');

        Livewire::test(CompanySettingsPage::class)
            ->set('data.npwp_16', '01.234.567')
            ->call('save')
            ->assertHasErrors(['data.npwp_16']);

        app(ModuleRegistryInterface::class)->toggle('custom_fields', false);
        $this->get(CustomFieldDefinitionResource::getUrl())->assertForbidden();
    }

    public function test_s7_ui_studio_rejects_pattern_without_counter(): void
    {
        $this->actingAs($this->superAdmin());

        Livewire::test(UiStudioPage::class)
            ->set('data.patterns.quotation', 'INV/{YYYY}/{MM}')
            ->call('save')
            ->assertHasErrors(['data.patterns.quotation']);

        Livewire::test(UiStudioPage::class)
            ->set('data.patterns.quotation', 'FAK/{YY}{MM}/{00000}')
            ->set('data.brand_primary_hex', '#1d4ed8')
            ->call('save')
            ->assertHasNoErrors();

        $ui = UiPreference::current();
        $this->assertSame('FAK/{YY}{MM}/{00000}', $ui->doc_numbering_patterns_json['quotation']);
        $this->assertSame('#1D4ED8', $ui->brand_primary_hex);
    }

    public function test_s7_dashboard_and_widgets_render(): void
    {
        $user = $this->superAdmin();
        $warehouse = Warehouse::query()->create(['code' => 'JKT', 'name' => 'Jakarta HQ', 'is_default' => true]);
        $customer = Customer::query()->create(['code' => 'C001', 'name' => 'PT Maju Ban']);
        $product = Product::query()->create(['sku' => 'KUM-1956515', 'name' => 'Kumho 195/65R15', 'buy_price_wac' => '450000.00', 'min_stock_alert' => 10]);
        $product->stockLevels()->create(['warehouse_id' => $warehouse->id, 'qty_on_hand' => 4]);
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV/2026/12/0001', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => InvoiceStatus::Sent, 'issue_date' => now()->subDays(40), 'due_date' => now()->subDays(10),
            'finalized_at' => now(), 'dpp_tax_base' => '10000000.00', 'grand_total' => '11100000.00', 'cogs_total' => '7000000.00',
        ]);
        $invoice->items()->create(['product_id' => $product->id, 'qty' => 4, 'unit_price' => '2500000.00']);

        $this->actingAs($user)->withSession(['onboarding.prompted' => true])->get('/admin')->assertOk();

        Livewire::test(KpiOverviewWidget::class)->assertOk()->assertSee('data-gsap="kpi"', false)->assertSee('Rp 11.100.000');
        Livewire::test(RevenueCogsChartWidget::class)->assertOk();
        Livewire::test(TopSkusWidget::class)->assertOk()->assertSee('KUM-1956515');
        Livewire::test(ReorderAlertsWidget::class)->assertOk()->assertSee('KUM-1956515');
        Livewire::test(ArAgingWidget::class)->assertOk()->assertSee('PT Maju Ban')->assertSee('Rp 11.100.000');
    }
}
