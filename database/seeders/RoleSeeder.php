<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** The four ERP roles. Access per role lives in app/Policies (models) and $moduleRoles (pages). */
class RoleSeeder extends Seeder
{
    public const ROLES = ['Super Admin', 'Finance', 'Warehouse', 'Sales'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
    }
}
