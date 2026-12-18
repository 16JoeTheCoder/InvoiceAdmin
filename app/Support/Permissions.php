<?php

namespace App\Support;

/** The permission catalogue: every "<group>.<action>" the Roles & Permissions screen can toggle. */
final class Permissions
{
    public const SUPER_ADMIN = 'Super Admin';

    public const STAFF = 'Staff';

    /** Roles the seeder owns: they can't be renamed or deleted. */
    public const BUILT_IN = [self::SUPER_ADMIN, self::STAFF, 'Finance', 'Warehouse', 'Sales'];

    /** Groups only Super Admin ever holds; shown in the matrix but not toggleable. */
    public const LOCKED_GROUPS = ['roles'];

    public const ACTION_LABELS = [
        'view' => 'View', 'create' => 'Create', 'edit' => 'Edit', 'delete' => 'Delete',
        'void' => 'Void / cancel', 'export' => 'Export', 'manage' => 'Manage',
    ];

    /** group => [label, actions] */
    public const GROUPS = [
        'dashboard' => ['Dashboard', ['view']],
        'invoices' => ['Invoices, credit notes, surat jalan', ['view', 'create', 'edit', 'delete', 'void']],
        'quotations' => ['Quotations, sales orders, sales reps', ['view', 'create', 'edit', 'delete', 'void']],
        'customers' => ['Customers', ['view', 'create', 'edit', 'delete', 'export']],
        'products' => ['Products and price lists', ['view', 'create', 'edit', 'delete', 'export']],
        'stock' => ['Stock, warehouses, transfers, opname', ['view', 'create', 'edit', 'delete', 'void']],
        'purchase_orders' => ['Purchase orders and suppliers', ['view', 'create', 'edit', 'delete', 'void']],
        'payments' => ['Payments', ['view', 'create', 'edit', 'delete']],
        'accounting' => ['Accounting, expenses, bank reconciliation', ['view', 'create', 'edit', 'delete', 'void']],
        'coretax' => ['Coretax and tax', ['view', 'create', 'edit', 'delete', 'export']],
        'reports' => ['Reports and financial statements', ['view', 'export']],
        'users' => ['Users', ['view', 'create', 'edit', 'delete']],
        'roles' => ['Roles and permissions', ['view', 'manage']],
        'settings' => ['Settings, document templates, trusted devices', ['view', 'manage']],
        'modules' => ['Modules', ['manage']],
        'backups' => ['Backups', ['manage']],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        $all = [];
        foreach (self::GROUPS as $group => [, $actions]) {
            foreach ($actions as $action) {
                $all[] = "{$group}.{$action}";
            }
        }

        return $all;
    }

    /**
     * What a freshly seeded role starts with. Super Admin passes every check anyway.
     *
     * @return list<string>
     */
    public static function defaultsFor(string $role): array
    {
        $map = match ($role) {
            self::SUPER_ADMIN => null,
            // Daily operations only: no deleting, voiding, exporting, users, settings, modules or backups.
            self::STAFF => [
                'dashboard' => 'view', 'invoices' => 'view create edit', 'quotations' => 'view create edit',
                'customers' => 'view create edit', 'products' => 'view create edit', 'payments' => 'view create edit',
                'stock' => 'view',
            ],
            'Finance' => [
                'dashboard' => 'view', 'invoices' => 'view create edit delete void', 'quotations' => 'view create edit delete void',
                'customers' => 'view create edit delete export', 'products' => 'view', 'stock' => 'view',
                'purchase_orders' => 'view create edit delete void', 'payments' => 'view create edit delete',
                'accounting' => 'view create edit delete void', 'coretax' => 'view create edit delete export',
                'reports' => 'view export', 'settings' => 'view',
            ],
            'Warehouse' => [
                'dashboard' => 'view', 'invoices' => 'view', 'quotations' => 'view', 'customers' => 'view',
                'products' => 'view create edit delete', 'stock' => 'view create edit delete void',
                'purchase_orders' => 'view create edit delete void', 'settings' => 'view',
            ],
            'Sales' => [
                'dashboard' => 'view', 'invoices' => 'view create edit delete', 'quotations' => 'view create edit delete void',
                'customers' => 'view create edit delete', 'products' => 'view', 'stock' => 'view', 'payments' => 'view',
                'settings' => 'view',
            ],
            default => [],
        };

        if ($map === null) {
            return self::all();
        }

        $out = [];
        foreach ($map as $group => $actions) {
            foreach (explode(' ', $actions) as $action) {
                $out[] = "{$group}.{$action}";
            }
        }

        return $out;
    }
}
