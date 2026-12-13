@php
    use App\Support\MoneyMath;
    $s = $this->getSummary();
    $tone = match ($s['position']) {
        'Kurang Bayar' => 'text-danger-600 dark:text-danger-400',
        'Lebih Bayar' => 'text-success-600 dark:text-success-400',
        default => 'text-gray-950 dark:text-white',
    };
@endphp
<x-filament-panels::page>
    <div class="max-w-xs">
        {{ $this->form }}
    </div>

    <div data-gsap="stagger" class="grid gap-6">
        <x-filament::section>
            <dl class="grid gap-6 sm:grid-cols-3">
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">PPN Keluaran</dt>
                    <dd class="kairos-num mt-1 text-2xl font-semibold text-gray-950 dark:text-white" data-gsap="kpi" data-value="{{ $s['ppn_keluaran'] }}">{{ MoneyMath::idr($s['ppn_keluaran']) }}</dd>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $s['invoice_count'] }} faktur · retur {{ MoneyMath::idr($s['credit_note_vat']) }}</p>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">PPN Masukan (dapat dikreditkan)</dt>
                    <dd class="kairos-num mt-1 text-2xl font-semibold text-gray-950 dark:text-white" data-gsap="kpi" data-value="{{ $s['ppn_masukan'] }}">{{ MoneyMath::idr($s['ppn_masukan']) }}</dd>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $s['input_count'] }} dokumen · tidak dikreditkan {{ MoneyMath::idr($s['non_creditable_vat']) }}</p>
                </div>
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $s['position'] }}</dt>
                    <dd class="kairos-num mt-1 text-2xl font-semibold {{ $tone }}" data-gsap="kpi" data-value="{{ MoneyMath::abs($s['net']) }}">{{ MoneyMath::idr(MoneyMath::abs($s['net'])) }}</dd>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Masa {{ $s['label'] }}</p>
                </div>
            </dl>
        </x-filament::section>

        <x-filament::section heading="Per kode transaksi">
            @if ($s['breakdown'] === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">No finalized invoices or posted credit notes in {{ $s['label'] }}.</p>
            @else
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-gray-500 dark:border-white/10 dark:text-gray-400">
                            <th class="py-2 font-medium">Kode</th>
                            <th class="py-2 text-end font-medium">Faktur</th>
                            <th class="py-2 text-end font-medium">DPP</th>
                            <th class="py-2 text-end font-medium">DPP Nilai Lain</th>
                            <th class="py-2 text-end font-medium">PPN</th>
                            <th class="py-2 text-end font-medium">Retur</th>
                            <th class="py-2 text-end font-medium">PPN neto</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($s['breakdown'] as $row)
                            <tr class="border-b border-gray-100 dark:border-white/5">
                                <td class="py-2 font-mono">{{ $row['trx_code'] }}</td>
                                <td class="kairos-num py-2 text-end">{{ $row['count'] }}</td>
                                <td class="kairos-num py-2 text-end">{{ MoneyMath::idr($row['dpp']) }}</td>
                                <td class="kairos-num py-2 text-end">{{ MoneyMath::idr($row['other_tax_base']) }}</td>
                                <td class="kairos-num py-2 text-end">{{ MoneyMath::idr($row['vat_amount']) }}</td>
                                <td class="kairos-num py-2 text-end">{{ MoneyMath::idr(MoneyMath::neg($row['credit_note_vat'])) }}</td>
                                <td class="kairos-num py-2 text-end">{{ MoneyMath::idr($row['net_vat']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            <table class="mt-6 w-full text-sm">
                <tbody>
                    <tr><td class="py-1.5">PPN Keluaran</td><td class="kairos-num py-1.5 text-end">{{ MoneyMath::idr($s['ppn_keluaran']) }}</td></tr>
                    <tr><td class="py-1.5">PPN Masukan</td><td class="kairos-num py-1.5 text-end">{{ MoneyMath::idr(MoneyMath::neg($s['ppn_masukan'])) }}</td></tr>
                    <tr class="kairos-ledger-total font-semibold">
                        <td class="py-2">{{ $s['position'] }}</td>
                        <td class="kairos-num py-2 text-end {{ $tone }}">{{ MoneyMath::idr($s['net']) }}</td>
                    </tr>
                </tbody>
            </table>
        </x-filament::section>
    </div>
</x-filament-panels::page>
