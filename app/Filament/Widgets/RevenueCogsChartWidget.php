<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\MoneyMath;
use Filament\Widgets\ChartWidget;

class RevenueCogsChartWidget extends ChartWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    protected static ?int $sort = 2;

    public function getHeading(): ?string
    {
        return __('Revenue vs COGS');
    }

    protected ?string $description = 'Finalized DPP and cost of goods sold, last 12 months';

    protected int|string|array $columnSpan = 'full';

    protected ?string $maxHeight = '280px';

    protected ?string $pollingInterval = null;

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $months = collect(range(0, 11))->mapWithKeys(fn ($i) => [$start->copy()->addMonths($i)->format('Y-m') => ['dpp' => [], 'cogs' => []]])->all();

        Invoice::query()
            ->whereNotNull('finalized_at')
            ->where('status', '!=', InvoiceStatus::Void)
            ->where('issue_date', '>=', $start->toDateString())
            ->toBase()
            ->get(['issue_date', 'dpp_tax_base', 'cogs_total'])
            ->each(function ($row) use (&$months) {
                $key = substr((string) $row->issue_date, 0, 7);
                if (isset($months[$key])) {
                    $months[$key]['dpp'][] = $row->dpp_tax_base;
                    $months[$key]['cogs'][] = $row->cogs_total;
                }
            });

        return [
            'datasets' => [
                ['label' => __('Revenue (DPP)'), 'data' => array_values(array_map(fn ($m) => MoneyMath::round(MoneyMath::sum($m['dpp']), 0), $months))],
                ['label' => __('COGS'), 'data' => array_values(array_map(fn ($m) => MoneyMath::round(MoneyMath::sum($m['cogs']), 0), $months)), 'backgroundColor' => '#94A3B8', 'borderColor' => '#94A3B8'],
            ],
            'labels' => array_map(fn ($k) => now()->createFromFormat('Y-m-d', $k.'-01')->format('M y'), array_keys($months)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['position' => 'bottom']],
            'scales' => ['y' => ['beginAtZero' => true]],
        ];
    }
}
