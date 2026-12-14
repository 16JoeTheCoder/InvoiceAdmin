{{-- An imported .xlsx grid. The {{item.*}} row repeats per invoice line. --}}
@php
    use App\Services\SheetTemplate;
    $total = array_sum($sheet['cols']) ?: 1;
    $itemsRow = $sheet['items_row'];
    $render = [];
    foreach ($sheet['rows'] as $i => $row) {
        if ($i === $itemsRow) {
            foreach ($doc['items'] as $item) { $render[] = [$row, $item]; }
        } else {
            $render[] = [$row, null];
        }
    }
    $border = fn ($w) => $w === 2 ? '1.2pt solid #15191F' : '0.6pt solid #2a2f36';
@endphp
<table style="table-layout:fixed; font-size: {{ $s['font_size'] ?? 9 }}pt">
    <colgroup>@foreach ($sheet['cols'] as $w)<col style="width: {{ round($w / $total * 100, 3) }}%">@endforeach</colgroup>
    @foreach ($render as [$row, $item])
        <tr style="{{ $row['h'] ? 'height:'.$row['h'].'pt' : '' }}">
            @foreach ($row['cells'] as $cell)
                @continue(! empty($cell['skip']))
                @php
                    $b = $cell['border'] ?? [];
                    $style = collect([
                        isset($b['t']) ? 'border-top:'.$border($b['t']) : null,
                        isset($b['r']) ? 'border-right:'.$border($b['r']) : null,
                        isset($b['b']) ? 'border-bottom:'.$border($b['b']) : null,
                        isset($b['l']) ? 'border-left:'.$border($b['l']) : null,
                        ! empty($cell['fill']) ? 'background:'.$cell['fill'] : null,
                        ! empty($cell['color']) ? 'color:'.$cell['color'] : null,
                        ! empty($cell['b']) ? 'font-weight:bold' : null,
                        ! empty($cell['i']) ? 'font-style:italic' : null,
                        ! empty($cell['u']) ? 'text-decoration:underline' : null,
                        ! empty($cell['sz']) ? 'font-size:'.$cell['sz'].'pt' : null,
                        ! empty($cell['align']) ? 'text-align:'.$cell['align'] : null,
                        'padding:1pt 3pt',
                    ])->filter()->implode(';');
                @endphp
                <td @if (($cell['cs'] ?? 1) > 1) colspan="{{ $cell['cs'] }}" @endif @if (($cell['rs'] ?? 1) > 1) rowspan="{{ $cell['rs'] }}" @endif style="{{ $style }}">{!! nl2br(e(SheetTemplate::fill((string) ($cell['v'] ?? ''), $doc, $s, $item))) !!}</td>
            @endforeach
        </tr>
    @endforeach
</table>
