<?php

namespace App\Traits;

use App\Contracts\ModuleRegistryInterface;

/**
 * Attach to every non-core Resource / Page / Widget.
 * The using class declares:  protected static ?string $moduleKey = 'double_entry_gl';
 * and optionally:            protected static array $moduleRoles = ['Finance'];  (Super Admin always passes)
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

        return static::passesModuleRoles();
    }

    public static function passesModuleRoles(): bool
    {
        $roles = property_exists(static::class, 'moduleRoles') ? static::$moduleRoles : [];
        if ($roles === []) {
            return true;
        }
        $user = auth()->user();
        if ($user === null || ! method_exists($user, 'hasAnyRole')) {
            return false;
        }

        return $user->hasAnyRole(['Super Admin', ...$roles]);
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
