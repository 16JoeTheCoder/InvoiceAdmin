<x-filament-panels::page>
    @php($summary = $this->getSummary())

    @if ($summary['count'] > 0)
        <dl style="display:flex; gap:2.5rem; margin:0">
            <div>
                <dt style="font-size:0.75rem; color:var(--k-muted)">Unmatched transfers</dt>
                <dd class="kairos-num" style="margin:0; font-size:1.75rem; font-weight:600" data-gsap="kpi" data-value="{{ $summary['count'] }}">{{ $summary['count'] }}</dd>
            </div>
            <div>
                <dt style="font-size:0.75rem; color:var(--k-muted)">Awaiting reconciliation</dt>
                <dd class="kairos-num" style="margin:0; font-size:1.75rem; font-weight:600" data-gsap="kpi" data-value="{{ $summary['total'] }}">{{ \App\Support\MoneyMath::idr($summary['total']) }}</dd>
            </div>
        </dl>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
