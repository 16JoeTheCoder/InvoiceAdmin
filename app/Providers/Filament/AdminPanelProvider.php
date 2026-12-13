<?php

namespace App\Providers\Filament;

use App\Models\UiPreference;
use App\Support\NavGroup;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Http\Middleware\NoIndex;

class AdminPanelProvider extends PanelProvider
{
    private ?UiPreference $uiPreference = null;

    private bool $uiLoaded = false;

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->spa()
            ->brandName('Kairos ERP')
            ->font('IBM Plex Sans')
            ->colors(fn (): array => $this->brandColors())
            ->darkMode()
            ->defaultThemeMode(ThemeMode::tryFrom((string) $this->ui()?->default_theme_mode) ?? ThemeMode::System)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->unsavedChangesAlerts()
            ->navigationGroups(array_map(
                fn (string $group) => NavigationGroup::make($group)
                    ->label(($this->ui()?->navigation_labels_json[$group] ?? null) ?: $group)
                    ->collapsible(),
                NavGroup::all(),
            ))
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.hooks.brand-tokens')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => Blade::render("@vite('resources/js/kairos-motion.js')"))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
                NoIndex::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /** UI preferences, or null while the DB is not migrated yet (fresh install / build step). */
    protected function ui(): ?UiPreference
    {
        if ($this->uiLoaded === false) {
            $this->uiLoaded = true;
            try {
                $this->uiPreference = Schema::hasTable('ui_preferences') ? UiPreference::current() : null;
            } catch (\Throwable) {
                $this->uiPreference = null;
            }
        }

        return $this->uiPreference;
    }

    /** @return array<string, mixed> */
    protected function brandColors(): array
    {
        $primary = $this->ui()?->brand_primary_hex ?: '#2F5BEA';
        $accent = $this->ui()?->brand_accent_hex ?: '#0E9F6E';

        return [
            'primary' => Color::hex($primary),
            'success' => Color::hex($accent),
            'gray' => Color::Slate,
            'info' => Color::Sky,
            'warning' => Color::Amber,
            'danger' => Color::Rose,
        ];
    }
}
