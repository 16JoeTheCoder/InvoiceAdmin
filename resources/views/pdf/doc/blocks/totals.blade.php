@php
    use App\Support\DocFormat;
    $t = $doc['totals'];
    $rows = $b['rows'] ?? ['subtotal', 'discount', 'dpp', 'other_tax_base', 'vat', 'grand_total'];
    $names = ($b['labels'] ?? []) + \App\Services\DocumentTemplateLibrary::TOTAL_ROWS;
    $acct = DocFormat::accounting($s);
    $shade = (bool) ($b['shade'] ?? false);
    $skip = fn ($k) => in_array($k, ['discount', 'rounding', 'paid', 'balance'], true) && ltrim(DocFormat::number($t[$k] ?? 0, $s), '-') === DocFormat::number(0, $s)
        || ($k === 'balance' && \App\Support\MoneyMath::isZero($t['paid'] ?? 0));
    $label = fn ($k) => match ($k) {
        'discount' => $names['discount'].($t['discount_percent'] ? ' '.$t['discount_percent'].'%' : ''),
        'vat' => $names['vat'].(isset($b['labels']['vat']) ? '' : ''),
        'other_tax_base' => $b['labels']['other_tax_base'] ?? $t['other_tax_base_label'],
        default => $names[$k] ?? $k,
    };
@endphp
<table style="margin-top:2pt">
    <tr>
        <td style="width:50%; padding-right:10pt">
            @if (($b['show_bank'] ?? true) && $company->bank_account)
                <div style="margin-top:14pt; font-weight:bold; text-decoration:underline">{{ $b['bank_title'] ?? 'Billing Information' }}</div>
                <div>{{ $company->bank_name ? $company->bank_name.' Account' : 'Account' }}: {{ $company->bank_account }}</div>
                <div>{{ $company->bank_holder ?: $company->name }}</div>
            @endif
            @if ($b['show_terbilang'] ?? false)
                <div class="muted" style="margin-top:8pt; font-size:7.5pt">Terbilang</div>
                <em>{{ ucfirst(app(\App\Services\TerbilangService::class)->spell((string) $t['grand_total'])) }}</em>
            @endif
        </td>
        <td style="width:50%">
            <table style="{{ $shade ? 'background:#E3E5E8; border:0.6pt solid #2a2f36' : '' }}">
                @foreach ($rows as $k)
                    @continue($skip($k))
                    @php $grand = $k === 'grand_total'; $v = $k === 'discount' ? $t['discount'] : ($t[$k] ?? '0'); @endphp
                    <tr style="{{ $grand && ! $shade ? 'border-top:0.8pt solid #15191F' : '' }}">
                        <td style="padding:1.5pt 4pt; font-weight: {{ $shade || $grand ? 'bold' : 'normal' }}">{{ $label($k) }}</td>
                        @if ($acct)
                            <td style="padding:1.5pt 2pt; width:12%; font-weight:bold">Rp</td>
                            <td class="num" style="padding:1.5pt 4pt; font-weight:bold">{{ DocFormat::number($v, $s) }}</td>
                        @else
                            <td class="num" style="padding:1.5pt 4pt; {{ $grand ? 'font-weight:bold; font-size:'.($s['font_size'] + 1.5).'pt' : '' }}">{{ $k === 'discount' ? '-' : '' }}{{ DocFormat::money($v, $s) }}</td>
                        @endif
                    </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
