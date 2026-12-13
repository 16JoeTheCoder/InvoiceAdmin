@php
    use App\Support\MoneyMath;
    $report = $this->getReport();
    $n = $report['numericFrom'];
    $cell = fn ($v, $i) => $i >= $n ? ($v === null ? '' : MoneyMath::idr($v)) : ($v ?? '');
    $hasRows = collect($report['blocks'])->contains(fn ($b) => count($b['rows']) > 0);
@endphp

<x-filament-panels::page>
    <style>
        .kfs-table { width: 100%; border-collapse: collapse; font-size: .8125rem; }
        .kfs-table th { text-align: left; font-weight: 500; color: var(--k-muted, #5B6476); padding: 8px 12px; border-bottom: 1px solid var(--k-hairline, #E3E7EE); }
        .kfs-table td { padding: 8px 12px; border-bottom: 1px solid var(--k-hairline, #E3E7EE); }
        .kfs-table .kfs-num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums lining-nums; }
        .kfs-table .kfs-code { font-family: 'IBM Plex Mono', ui-monospace, monospace; white-space: nowrap; }
        .kfs-table .kfs-heading td { padding-top: 20px; font-weight: 600; border-bottom: 0; }
        .kfs-table .kfs-subtotal td { font-weight: 600; }
        .kfs-panel { background: var(--k-surface, #fff); border: 1px solid var(--k-hairline, #E3E7EE); border-radius: 12px; overflow-x: auto; }
    </style>

    {{ $this->form }}

    <x-filament::tabs label="Statements">
        @foreach (\App\Filament\Pages\AccountingStatementsPage::TYPES as $key => $label)
            <x-filament::tabs.item :active="$tab === $key" wire:click="setTab('{{ $key }}')">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    <div class="kfs-panel" data-gsap="stagger" wire:key="report-{{ $tab }}">
        <div style="padding: 16px 16px 4px">
            <h2 style="font-size: 1rem; font-weight: 600; letter-spacing: -0.02em">{{ $report['title'] }}</h2>
            <p class="kairos-muted">{{ $report['period'] }}</p>
        </div>

        @if (! $hasRows && $report['type'] !== 'balance_sheet')
            <div style="padding: 32px 16px; text-align: center">
                <p data-gsap="split" style="font-weight: 600">
                    {{ $report['note'] ?? 'No postings in this period' }}
                </p>
                @unless ($report['note'])
                    <p class="kairos-muted" style="margin: 4px 0 16px">Widen the period, or record an adjusting journal.</p>
                    <x-filament::button tag="a" :href="\App\Filament\Resources\JournalEntries\JournalEntryResource::getUrl('create')" icon="heroicon-o-plus">
                        Record adjusting journal
                    </x-filament::button>
                @endunless
            </div>
        @else
            <table class="kfs-table">
                <thead>
                    <tr>
                        @foreach ($report['columns'] as $i => $column)
                            <th @class(['kfs-num' => $i >= $n])>{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                @foreach ($report['blocks'] as $block)
                    <tbody data-gsap-item>
                        @if ($block['heading'])
                            <tr class="kfs-heading"><td colspan="{{ count($report['columns']) }}">{{ $block['heading'] }}</td></tr>
                        @endif
                        @foreach ($block['rows'] as $row)
                            <tr>
                                @foreach ($row as $i => $value)
                                    <td @class(['kfs-num kairos-num' => $i >= $n, 'kfs-code' => $i === 0])>{{ $cell($value, $i) }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                        @if ($block['total'])
                            <tr class="kfs-subtotal">
                                @foreach ($block['total'] as $i => $value)
                                    <td @class(['kfs-num kairos-num' => $i >= $n])>{{ $cell($value, $i) }}</td>
                                @endforeach
                            </tr>
                        @endif
                    </tbody>
                @endforeach
                @if ($report['grandTotal'])
                    <tfoot>
                        <tr>
                            @foreach ($report['grandTotal'] as $i => $value)
                                <td @class(['kairos-ledger-total', 'kfs-num' => $i >= $n])>{{ $cell($value, $i) }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
            @if ($report['note'])
                <p style="padding: 12px 16px; color: #E11D48">{{ $report['note'] }}</p>
            @endif
        @endif
    </div>
</x-filament-panels::page>
