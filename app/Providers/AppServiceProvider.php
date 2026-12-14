<?php

namespace App\Providers;

use App\Contracts\CoretaxBppuXmlExporterInterface;
use App\Contracts\CoretaxXmlExporterInterface;
use App\Contracts\CustomFieldRendererInterface;
use App\Contracts\ImportLandedCostInterface;
use App\Contracts\JournalEngineInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Contracts\StockLedgerInterface;
use App\Contracts\TaxCalculatorInterface;
use App\Services\CoretaxBppuXmlExporterService;
use App\Services\CoretaxXmlExporterService;
use App\Services\CustomFieldRendererService;
use App\Services\ImportLandedCostService;
use App\Services\JournalEngineService;
use App\Services\ModuleRegistry;
use App\Services\StockLedgerService;
use App\Services\TaxCalculatorService;
use App\Support\I18n\TranslatedNotification;
use App\Support\I18n\TranslatedSection;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use App\Support\TrustedDevices;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;

class AppServiceProvider extends ServiceProvider
{
    /** Frozen contract => implementation map (Phase 0). */
    public array $singletons = [
        ModuleRegistryInterface::class => ModuleRegistry::class,
        TaxCalculatorInterface::class => TaxCalculatorService::class,
        StockLedgerInterface::class => StockLedgerService::class,
        ImportLandedCostInterface::class => ImportLandedCostService::class,
        JournalEngineInterface::class => JournalEngineService::class,
        CoretaxXmlExporterInterface::class => CoretaxXmlExporterService::class,
        CoretaxBppuXmlExporterInterface::class => CoretaxBppuXmlExporterService::class,
        CustomFieldRendererInterface::class => CustomFieldRendererService::class,
    ];

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // Signing out behind Cloudflare Access also ends the Access (Google) session.
        $this->app->bind(\Filament\Auth\Http\Responses\Contracts\LogoutResponse::class, \App\Http\Responses\AccessLogoutResponse::class);

        // ID/EN interface: every label, section and notification goes through lang/<locale>.json.
        // English strings are the keys, so an untranslated string simply stays English.
        $this->app->bind(Section::class, TranslatedSection::class);
        $this->app->bind(Notification::class, TranslatedNotification::class);
        $translate = function ($component): void {
            if (method_exists($component, 'translateLabel')) {
                $component->translateLabel();
            }
        };
        Component::configureUsing($translate);
        Column::configureUsing($translate);
        BaseFilter::configureUsing($translate);
        Action::configureUsing($translate);

        // After signing out on a trusted device, show the normal sign-in for 12 hours instead of signing straight back in.
        Event::listen(Logout::class, function (): void {
            if (request()->cookie(TrustedDevices::COOKIE)) {
                Cookie::queue(TrustedDevices::SKIP_COOKIE, '1', 12 * 60, null, null, request()->isSecure() ?: null, true, false, 'lax');
            }
        });
        Event::listen(Login::class, fn () => Cookie::queue(Cookie::forget(TrustedDevices::SKIP_COOKIE)));
    }
}
