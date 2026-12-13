<?php

namespace App\Filament\Resources\SalesReps\Pages;

use App\Filament\Resources\SalesReps\SalesRepResource;
use App\Models\CommissionLedger;
use App\Support\MoneyMath as M;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;

class ListSalesReps extends ListRecords
{
    protected static string $resource = SalesRepResource::class;

    /** Month summary, no widget: accrued vs approved vs paid for the current period. */
    public function getSubheading(): string|Htmlable|null
    {
        $totals = CommissionLedger::query()
            ->where('period', now()->format('Y-m'))
            ->get(['status', 'amount'])
            ->groupBy('status')
            ->map(fn ($rows) => M::sum($rows->pluck('amount')));

        $part = fn (string $label, string $status) => '<span>'.$label.' <strong class="kairos-num">'.e(M::idr($totals[$status] ?? '0')).'</strong></span>';

        return new HtmlString('<span data-gsap="stagger" style="display:inline-flex;gap:1.5rem;flex-wrap:wrap">'
            .'<span>'.e(now()->translatedFormat('F Y')).'</span>'
            .$part('Accrued', 'accrued')
            .$part('Approved', 'approved')
            .$part('Paid', 'paid')
            .'</span>');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
