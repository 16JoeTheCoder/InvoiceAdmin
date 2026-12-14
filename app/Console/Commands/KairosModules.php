<?php

namespace App\Console\Commands;

use App\Contracts\ModuleRegistryInterface;
use App\Support\ModuleCatalog;
use Illuminate\Console\Command;

class KairosModules extends Command
{
    protected $signature = 'kairos:modules {preset : essentials, minimal or full} {--once : Only apply if no preset was applied before}';

    protected $description = 'Apply a module preset (Essentials is the start view for new companies)';

    public function handle(ModuleRegistryInterface $registry): int
    {
        $preset = (string) $this->argument('preset');
        if (! in_array($preset, ModuleCatalog::presets(), true)) {
            $this->error('Unknown preset. Use: '.implode(', ', ModuleCatalog::presets()));

            return self::FAILURE;
        }

        $marker = storage_path('app/.modules-preset');
        if ($this->option('once') && is_file($marker)) {
            $this->info('A preset was applied before ('.trim((string) file_get_contents($marker)).'); nothing changed.');

            return self::SUCCESS;
        }

        $registry->applyPreset($preset);
        file_put_contents($marker, $preset.' '.now()->toIso8601String());
        $this->info("Applied {$preset}: ".implode(', ', ModuleCatalog::presetKeys($preset)));

        return self::SUCCESS;
    }
}
