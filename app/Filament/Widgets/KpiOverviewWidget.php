<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\StockLevel;
use App\Support\MoneyMath;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class KpiOverviewWidget extends StatsOverviewWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $month = Invoice::query()
            ->whereNotNull('finalized_at')
            ->where('status', '!=', InvoiceStatus::Void)
            ->where('issue_date', '>=', now()->startOfMonth()->toDateString())
            ->where('issue_date', '<', now()->startOfMonth()->addMonth()->toDateString())
            ->toBase()
            ->get(['dpp_tax_base', 'cogs_total']);

        $revenue = MoneyMath::sum($month->pluck('dpp_tax_base'));
        $cogs = MoneyMath::sum($month->pluck('cogs_total'));
        $margin = MoneyMath::isZero($revenue) ? '0.00' : MoneyMath::div(MoneyMath::mul(MoneyMath::sub($revenue, $cogs), 100, 6), $revenue, 1);

        $open = Invoice::query()
            ->whereIn('status', InvoiceStatus::open())
            ->toBase()
            ->get(['grand_total', 'paid_amount', 'due_date']);

        $outstanding = MoneyMath::sum($open->map(fn ($i) => MoneyMath::sub($i->grand_total, $i->paid_amount)));
        $today = now()->toDateString();
        $overdue = $open->filter(fn ($i) => substr((string) $i->due_date, 0, 10) < $today)->count();

        $valuation = MoneyMath::sum(
            StockLevel::query()
                ->join('products', 'products.id', '=', 'stock_levels.product_id')
                ->where('stock_levels.qty_on_hand', '>', 0)
                ->toBase()
                ->get(['stock_levels.qty_on_hand', 'products.buy_price_wac'])
                ->map(fn ($r) => MoneyMath::mul($r->buy_price_wac, (int) $r->qty_on_hand)),
        );

        return [
            $this->kpi('Revenue this month', $revenue, 'idr')
                ->description(__('Finalized DPP, excl. void'))
                ->icon(Heroicon::OutlinedBanknotes),
            $this->kpi('Gross margin', $margin, 'percent')
                ->description(__('(DPP − COGS) ÷ DPP, this month'))
                ->descriptionColor(MoneyMath::lt($margin, '0') ? 'danger' : 'gray')
                ->icon(Heroicon::OutlinedChartBar),
            $this->kpi('Outstanding receivables', $outstanding, 'idr')
                ->description($overdue === 0 ? __('Nothing overdue') : __('Overdue invoices: :count', ['count' => $overdue]))
                ->descriptionColor($overdue === 0 ? 'success' : 'danger')
                ->icon(Heroicon::OutlinedClock),
            $this->kpi('Inventory valuation', $valuation, 'idr')
                ->description(__('On hand × weighted average cost'))
                ->icon(Heroicon::OutlinedCube),
        ];
    }

    protected function kpi(string $label, string $value, string $format): Stat
    {
        $display = $format === 'percent'
            ? str_replace('.', ',', MoneyMath::round($value, 1)).'%'
            : MoneyMath::idr(MoneyMath::round($value, 0));

        return Stat::make(__($label), $display)->extraAttributes([
            'data-gsap' => 'kpi',
            'data-value' => MoneyMath::round($value, $format === 'percent' ? 1 : 0),
            'data-format' => $format,
            'class' => 'kairos-num',
        ]);
    }
}
