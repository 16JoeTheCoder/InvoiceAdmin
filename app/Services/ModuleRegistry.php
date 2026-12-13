<?php

namespace App\Services;

use App\Contracts\ModuleRegistryInterface;
use App\Models\ErpModule;
use App\Support\ModuleCatalog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ModuleRegistry implements ModuleRegistryInterface
{
    /** @var array<string, bool>|null per-request memo */
    protected ?array $states = null;

    public function isEnabled(string $key): bool
    {
        return $this->states()[$key] ?? true;
    }

    public function toggle(string $key, ?bool $enabled = null): bool
    {
        $this->sync();
        $module = ErpModule::query()->where('key', $key)->firstOrFail();
        if ($module->is_core) {
            return true;
        }
        $module->update(['is_enabled' => $enabled ?? ! $module->is_enabled]);
        $this->states = null;

        return $module->is_enabled;
    }

    public function applyPreset(string $preset): void
    {
        $this->sync();
        foreach (ErpModule::query()->where('is_core', false)->get() as $module) {
            $on = $preset === ModuleCatalog::PRESET_FULL || in_array($module->key, ModuleCatalog::MINIMAL_KEYS, true);
            $module->update(['is_enabled' => $on]);
        }
        $this->states = null;
    }

    public function allGrouped(): Collection
    {
        $this->sync();

        return ErpModule::query()->orderBy('sort_order')->get()->groupBy('category');
    }

    public function sync(): void
    {
        $existing = ErpModule::query()->pluck('key')->all();
        $order = 0;
        foreach (ModuleCatalog::definitions() as $key => $def) {
            $order++;
            if (in_array($key, $existing, true)) {
                continue;
            }
            ErpModule::query()->create([
                'key' => $key,
                'name' => $def['name'],
                'category' => $def['category'],
                'description' => $def['description'],
                'is_enabled' => true,
                'is_core' => false,
                'sort_order' => $order,
                'settings_json' => ['depends_on' => $def['depends_on']],
            ]);
        }
        $this->states = null;
    }

    /** @return array<string, bool> */
    protected function states(): array
    {
        if ($this->states === null) {
            $this->states = Schema::hasTable('erp_modules')
                ? ErpModule::query()->pluck('is_enabled', 'key')->map(fn ($v) => (bool) $v)->all()
                : [];
        }

        return $this->states;
    }
}
