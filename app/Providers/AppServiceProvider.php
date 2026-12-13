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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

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
    }
}
