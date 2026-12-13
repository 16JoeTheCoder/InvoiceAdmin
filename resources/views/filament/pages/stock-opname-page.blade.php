<x-filament-panels::page>
    {{ $this->form }}

    @php
        $rows = $this->getRows();
        $summary = $this->getSummary();
        $emptyHeading = new \Illuminate\Support\HtmlString('<span data-gsap="split">Nothing to count here yet</span>');
    @endphp

    @if ($rows->isEmpty())
        <x-filament::empty-state
            icon="heroicon-o-clipboard-document-check"
            :heading="$emptyHeading"
            :description="filled($this->data['search'] ?? null) ? 'No product matches that search — clear it to see the full list.' : 'Pick a warehouse with products, or add products to the catalog first.'"
        >
            <x-slot name="footer">
                <x-filament::button tag="a" :href="\App\Filament\Resources\Products\ProductResource::getUrl('create')" icon="heroicon-o-plus">
                    Create first product
                </x-filament::button>
            </x-slot>
        </x-filament::empty-state>
    @else
        <dl class="flex flex-wrap gap-x-10 gap-y-3" data-gsap="stagger">
            <div>
                <dt class="text-sm" style="color: var(--k-muted)">Lines with variance</dt>
                <dd class="kairos-num text-2xl font-semibold" data-gsap="kpi" data-value="{{ $summary['lines'] }}">{{ $summary['lines'] }}</dd>
            </div>
            <div>
                <dt class="text-sm" style="color: var(--k-muted)">Net units</dt>
                <dd class="kairos-num text-2xl font-semibold" data-gsap="kpi" data-value="{{ $summary['units'] }}">{{ $summary['units'] > 0 ? '+' : '' }}{{ $summary['units'] }}</dd>
            </div>
            <div>
                <dt class="text-sm" style="color: var(--k-muted)">Variance value at WAC</dt>
                <dd class="kairos-num text-2xl font-semibold">{{ \App\Support\MoneyMath::idr($summary['value']) }}</dd>
            </div>
        </dl>

        <div class="fi-ta">
            <div class="fi-ta-ctn">
                <div class="fi-ta-content-ctn">
                    <table class="fi-ta-table">
                        <thead>
                            <tr>
                                <th class="fi-ta-header-cell">SKU</th>
                                <th class="fi-ta-header-cell">Product</th>
                                <th class="fi-ta-header-cell" style="text-align: end">System</th>
                                <th class="fi-ta-header-cell" style="text-align: end; width: 9rem">Counted</th>
                                <th class="fi-ta-header-cell" style="text-align: end">Variance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr
                                    class="fi-ta-row"
                                    wire:key="opname-{{ $row->id }}"
                                    x-data="{ c: @js((string) ($counts[$row->id] ?? '')), system: {{ $row->system }} }"
                                >
                                    <td class="fi-ta-cell"><span class="fi-ta-text font-mono">{{ $row->sku }}</span></td>
                                    <td class="fi-ta-cell">
                                        <span class="fi-ta-text">{{ $row->name }}@if ($row->tire_size) <span style="color: var(--k-muted)">· {{ $row->tire_size }}</span>@endif</span>
                                    </td>
                                    <td class="fi-ta-cell kairos-num" style="text-align: end"><span class="fi-ta-text">{{ $row->system }}</span></td>
                                    <td class="fi-ta-cell" style="text-align: end">
                                        <x-filament::input.wrapper>
                                            <x-filament::input
                                                type="number"
                                                min="0"
                                                step="1"
                                                inputmode="numeric"
                                                class="kairos-num text-end"
                                                aria-label="Counted qty for {{ $row->sku }}"
                                                wire:model.blur="counts.{{ $row->id }}"
                                                x-on:input="c = $event.target.value"
                                                x-on:keydown.enter.prevent="$el.closest('tr').nextElementSibling?.querySelector('input')?.focus()"
                                            />
                                        </x-filament::input.wrapper>
                                    </td>
                                    <td class="fi-ta-cell kairos-num" style="text-align: end">
                                        <span
                                            class="fi-ta-text font-semibold"
                                            x-text="c === '' ? '–' : ((c - system) > 0 ? '+' : '') + (c - system)"
                                            x-bind:style="c === '' || c - system === 0 ? 'color: var(--k-muted)' : (c - system > 0 ? 'color: var(--success-600)' : 'color: var(--danger-600)')"
                                        >–</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
