<?php

namespace App\Filament\Pages;

use App\Contracts\ModuleRegistryInterface;
use App\Models\ErpModule;
use App\Support\ModuleCatalog;
use App\Support\NavGroup;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

class ModuleManagerPage extends Page
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Modules';

    protected static ?string $title = 'Modules';

    protected static ?string $slug = 'settings/modules';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.module-manager-page';

    /** What switching a module on adds to the panel. */
    public const IMPACT = [
        'warehouses_multi' => 'Adds the Warehouses menu and a warehouse picker on stock documents.',
        'stock_opname' => 'Adds the Stock opname counting page.',
        'stock_transfers' => 'Adds Stock transfers with printable transfer slips.',
        'dot_batch_tracking' => 'Adds Product batches and aging alerts on the dashboard.',
        'import_landed_cost' => 'Adds the landed-cost repeater on purchase orders.',
        'purchase_orders' => 'Adds Purchase orders and Suppliers.',
        'quotations_so' => 'Adds Penawaran and Sales orders.',
        'credit_notes' => 'Adds Credit notes for sales returns.',
        'price_lists' => 'Adds Dealer price lists on customers.',
        'sales_commissions' => 'Adds Sales reps and commission accrual on paid invoices.',
        'surat_jalan' => 'Adds Surat Jalan printing from invoices.',
        'klikbca_recon' => 'Adds the Bank reconciliation page.',
        'double_entry_gl' => 'Adds Accounts, Journal entries and financial statements.',
        'expenses_ap' => 'Adds Expenses and Vendor bills.',
        'coretax_faktur' => 'Adds the Coretax e-Faktur XML export.',
        'coretax_bppu' => 'Adds Withholding tax records and e-Bupot export.',
        'ppn_netting' => 'Adds the Input VAT register and Tax summary.',
        'backup_manager' => 'Adds the Backup manager page.',
        'custom_fields' => 'Adds Custom fields to products, customers, invoices and expenses.',
        'api_access' => 'Adds API keys under Studio & Settings, a read-only REST API and an MCP endpoint for AI assistants.',
    ];

    #[Url]
    public string $category = 'all';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Admin');
    }

    /** @return Collection<int, ErpModule> */
    public function getModules(): Collection
    {
        return app(ModuleRegistryInterface::class)->allGrouped()->flatten(1)->values();
    }

    /** @return list<string> */
    public function getCategories(): array
    {
        return array_values(array_unique(array_column(ModuleCatalog::definitions(), 'category')));
    }

    public function setCategory(string $category): void
    {
        $this->category = $category;
    }

    public function toggle(string $key): void
    {
        abort_unless(array_key_exists($key, ModuleCatalog::definitions()), 404);
        $registry = app(ModuleRegistryInterface::class);
        $enable = ! $registry->isEnabled($key);

        $changed = $enable ? $this->withDependencies($key) : $this->withDependants($key);
        foreach ($changed as $k) {
            $registry->toggle($k, $enable);
        }

        $names = array_map(fn ($k) => __(ModuleCatalog::definitions()[$k]['name']), $changed);
        Notification::make()
            ->title(__($enable ? 'Switched on: :names' : 'Switched off: :names', ['names' => implode(', ', $names)]))
            ->success()
            ->send();

        $this->redirect(static::getUrl(['category' => $this->category]), navigate: true);
    }

    public function applyPreset(string $preset): void
    {
        abort_unless(in_array($preset, ModuleCatalog::presets(), true), 404);
        app(ModuleRegistryInterface::class)->applyPreset($preset);

        Notification::make()
            ->title(match ($preset) {
                ModuleCatalog::PRESET_FULL => __('Full Enterprise ERP enabled'),
                ModuleCatalog::PRESET_ESSENTIALS => __('Essentials enabled'),
                default => __('Minimal mode enabled'),
            })
            ->success()
            ->send();

        $this->redirect(static::getUrl(), navigate: true);
    }

    /** @return list<string> $key first, then everything it needs (transitively). */
    protected function withDependencies(string $key): array
    {
        $result = [$key];
        foreach (ModuleCatalog::definitions()[$key]['depends_on'] as $dep) {
            $result = [...$result, ...$this->withDependencies($dep)];
        }

        return array_values(array_unique($result));
    }

    /** @return list<string> $key first, then every module that needs it (transitively). */
    protected function withDependants(string $key): array
    {
        $result = [$key];
        foreach (ModuleCatalog::definitions() as $k => $def) {
            if (in_array($key, $def['depends_on'], true)) {
                $result = [...$result, ...$this->withDependants($k)];
            }
        }

        return array_values(array_unique($result));
    }
}
