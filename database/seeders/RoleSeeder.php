<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Roles and permissions. Safe to run on every deploy: defaults are applied only to roles that are new
 * (or on the very first run), so toggles made in Roles & Permissions are never overwritten.
 */
class RoleSeeder extends Seeder
{
    public const ROLES = Permissions::BUILT_IN;

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $firstRun = Permission::query()->count() === 0;
        foreach (Permissions::all() as $name) {
            Permission::findOrCreate($name, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $name) {
            $role = Role::findOrCreate($name, 'web');
            if ($firstRun || $role->wasRecentlyCreated || $name === Permissions::SUPER_ADMIN) {
                $role->syncPermissions(Permissions::defaultsFor($name));
            }
        }
    }
}
