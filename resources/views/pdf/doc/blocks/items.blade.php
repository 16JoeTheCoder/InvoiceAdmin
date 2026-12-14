@php
    use App\Support\DocFormat;
    $cols = $b['columns'] ?? ['no', 'description', 'qty', 'price', 'total'];
    $names = $mode === 'sj' ? \App\Services\DocumentTemplateLibrary::SJ_COLUMNS : \App\Services\DocumentTemplateLibrary::INVOICE_COLUMNS;
    $labels = ($b['labels'] ?? []) + array_map('mb_strtoupper', $names);
    if ($mode === 'sj') { $labels = ($b['labels'] ?? []) + $names; }
    $widths = array_intersect_key(['no' => 6, 'sku' => 14, 'dot' => 8, 'qty' => 7, 'unit' => 9, 'price' => 17, 'discount' => 13, 'total' => 19, 'remark' => 20], array_flip($cols));
    $fixed = array_sum($widths);
    if ($fixed > 64) { $widths = array_map(fn ($w) => round($w * 64 / $fixed, 1), $widths); }
    $money = fn ($v) => DocFormat::number($v, $s);
    $acct = DocFormat::accounting($s);
    $grid = (bool) ($b['grid'] ?? true);
    $filler = max(0, (int) ($b['min_rows'] ?? 0) - count($doc['items']));
    $isMoney = fn ($c) => in_array($c, ['price', 'discount', 'total'], true);
@endphp
<table class="{{ $grid ? 'grid' : 'lines' }}" style="margin-bottom:6pt">
    <thead><tr>
        @foreach ($cols as $c)
            <th style="{{ isset($widths[$c]) ? 'width:'.$widths[$c].'%;' : '' }}text-align:{{ $grid || in_array($c, ['no', 'qty', 'unit'], true) ? 'center' : ($isMoney($c) ? 'right' : 'left') }}">{{ $labels[$c] ?? $c }}</th>
        @endforeach
    </tr></thead>
    <tbody>
    @foreach ($doc['items'] as $item)
        <tr>
            @foreach ($cols as $c)
                @if ($isMoney($c))
                    <td class="num">@if ($acct)<span style="float:left">Rp</span>@endif{{ $acct ? $money($item[$c]) : DocFormat::money($item[$c], $s) }}</td>
                @elseif ($c === 'qty')
                    <td class="c">{{ $item['qty'] }}</td>
                @elseif ($c === 'unit')
                    <td class="c">{{ $s['unit_label'] ?? $item['unit'] }}</td>
                @elseif ($c === 'no')
                    <td class="c">{{ $item['no'] }}</td>
                @else
                    <td>{{ $item[$c] ?? '' }}</td>
                @endif
            @endforeach
        </tr>
    @endforeach
    @for ($i = 0; $i < $filler; $i++)
        <tr>@foreach ($cols as $c)<td>&nbsp;</td>@endforeach</tr>
    @endfor
    @if ($b['total_qty'] ?? false)
        @php $span = max(1, (int) array_search('qty', $cols, true)); @endphp
        <tr>
            <td colspan="{{ $span }}">Total :</td>
            @foreach (array_slice($cols, $span) as $c)
                @if ($c === 'qty')<td class="c">{{ $doc['total_qty'] }}</td>
                @elseif ($c === 'unit')<td class="c">{{ $s['unit_label'] ?? 'PCS' }}</td>
                @else<td></td>@endif
            @endforeach
        </tr>
    @endif
    </tbody>
</table>
