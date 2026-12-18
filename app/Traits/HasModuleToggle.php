<?php

namespace App\Traits;

use App\Contracts\ModuleRegistryInterface;

/**
 * Attach to every non-core Resource / Page / Widget.
 * The using class declares:  protected static ?string $moduleKey = 'double_entry_gl';
 * and optionally:            protected static ?string $modulePermission = 'accounting.view';  (Super Admin always passes)
 * Resources need no $modulePermission: their model policy already asks the roles matrix.
 *
 * Disabled module => hidden from navigation AND canAccess() false (Filament returns 403 on direct URL).
 * Widgets additionally implement:  public static function canView(): bool { return static::isModuleEnabled(); }
 */
trait HasModuleToggle
{
    public static function isModuleEnabled(): bool
    {
        $key = static::$moduleKey ?? null;
        if ($key !== null && ! app(ModuleRegistryInterface::class)->isEnabled($key)) {
            return false;
        }

        return static::passesModulePermission();
    }

    public static function passesModulePermission(): bool
    {
        $permission = property_exists(static::class, 'modulePermission') ? static::$modulePermission : null;

        return $permission === null || (bool) auth()->user()?->can($permission);
    }

    public static function shouldRegisterNavigation(array $parameters = []): bool
    {
        return static::canAccess($parameters);
    }

    public static function canAccess(array $parameters = []): bool
    {
        if (! static::isModuleEnabled()) {
            return false;
        }

        return method_exists(static::class, 'canViewAny') ? static::canViewAny() : true;
    }
}
