<?php

namespace Database\Seeders;

use App\Contracts\ModuleRegistryInterface;
use App\Models\CompanySetting;
use App\Models\UiPreference;
use Illuminate\Database\Seeder;

/**
 * Production-safe base data: roles, chart of accounts, module rows, settings rows.
 * Demo data lives in KairosDemoSeeder (php artisan db:seed --class=KairosDemoSeeder).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, ChartOfAccountsSeeder::class]);

        app(ModuleRegistryInterface::class)->sync();
        CompanySetting::current();
        UiPreference::current();
    }
}
