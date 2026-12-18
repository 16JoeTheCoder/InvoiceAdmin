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
use App\Http\Controllers\PaletteController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\OnboardingPrompt;
use App\Http\Middleware\SignInTrustedDevice;
use App\Models\CompanySetting;
use Illuminate\Support\Facades\Route;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use App\Http\Middleware\SetLocale;
use App\Support\ThemeCatalog;

class AdminPanelProvider extends PanelProvider
{
    private ?UiPreference $uiPreference = null;

    private bool $uiLoaded = false;

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('') // the ERP is the whole site; old /admin links 301 here (routes/web.php)
            ->login(\App\Filament\Auth\Login::class)
            ->profile(isSimple: false)
            // Two-factor sign-in with an authenticator app (TOTP) and recovery codes; required unless KAIROS_MFA_REQUIRED=false.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: (bool) config('app.mfa_required', true))
            ->multiFactorAuthenticationRequiredMiddlewareName(\App\Http\Middleware\RequireMfaUnlessGoogle::class)
            ->spa()
            ->brandName('Kairos ERP')
            ->brandLogo(fn () => ($company = $this->company()) ? view('filament.hooks.brand-logo', ['company' => $company]) : null)
            ->brandLogoHeight('2rem')
            ->favicon(fn () => $this->company()?->faviconUrl())
            ->font('IBM Plex Sans')
            ->colors(fn (): array => ThemeCatalog::filamentColors())
            ->darkMode()
            ->defaultThemeMode(ThemeMode::tryFrom((string) $this->ui()?->default_theme_mode) ?? ThemeMode::System)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->maxContentWidth(Width::Full)
            ->sidebarCollapsibleOnDesktop()
            ->unsavedChangesAlerts()
            // Keyed by the English group name, so resources still match when the label is translated or renamed.
            ->navigationGroups(collect(NavGroup::all())->mapWithKeys(fn (string $group) => [
                $group => NavigationGroup::make(fn (): string => ($this->ui()?->navigation_labels_json[$group] ?? null) ?: __($group))
                    ->collapsible(),
            ])->all())
            ->renderHook(PanelsRenderHook::CONTENT_START, fn (): string => view('filament.hooks.onboarding-banner')->render())
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): string => view('filament.hooks.brand-tokens')->render())
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn (): string => view('filament.hooks.google-error')->render())
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): string => view('filament.hooks.google-login')->render())
            ->globalSearch(false) // Ctrl+K opens the command palette instead
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn (): string => view('filament.hooks.palette-trigger')->render().view('filament.hooks.preferences')->render())
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => view('filament.hooks.palette')->render().Blade::render("@vite(['resources/js/kairos-motion.js', 'resources/js/kairos-palette.js'])"))
            ->authenticatedRoutes(function (): void {
                Route::get('palette', PaletteController::class)->middleware('throttle:120,1')->name('palette');
                Route::get('files/{type}/{id}', PrivateFileController::class)->whereNumber('id')->name('file');
                Route::get('onboarding/snooze', function () {
                    session()->put('onboarding.snoozed', true);

                    return redirect()->back(fallback: filament()->getUrl());
                })->name('onboarding.snooze');
            })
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
                SignInTrustedDevice::class,
                AuthenticateSession::class,
                SetLocale::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
                NoIndex::class,
            ])
            ->persistentMiddleware([SetLocale::class])
            ->authMiddleware([
                Authenticate::class,
                OnboardingPrompt::class,
            ]);
    }

    /** Company settings, or null while the DB is not migrated yet. */
    protected function company(): ?CompanySetting
    {
        try {
            return Schema::hasTable('company_settings') ? CompanySetting::current() : null;
        } catch (\Throwable) {
            return null;
        }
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
}
