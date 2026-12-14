@php
    $band = (bool) ($b['band'] ?? false);
    $boxed = (bool) ($b['boxed'] ?? false);
    $bill = $doc['bill_to'];
    $ship = $doc['ship_to'];
@endphp
@if ($boxed)
    <table style="margin-bottom:8pt"><tr><td style="width:55%" class="box">
        <strong>{{ $b['bill_label'] ?? 'Kepada Yth,' }}</strong><br>
        <strong>{{ $bill['name'] }}</strong><br>{!! nl2br(e($ship['address'])) !!}
    </td><td></td></tr></table>
@else
    <table style="margin-bottom:10pt">
        <tr style="{{ $band ? 'background:#E3E5E8' : '' }}">
            <td style="width:50%; padding:3pt 4pt; font-weight:bold">{{ $b['bill_label'] ?? 'Bill To:' }}</td>
            <td style="width:50%; padding:3pt 4pt; font-weight:bold">@if ($b['show_ship_to'] ?? true){{ $b['ship_label'] ?? 'Ship To:' }}@endif</td>
        </tr>
        <tr>
            <td style="padding:4pt">
                <strong>{{ $bill['name'] }}</strong>
                @unless ($b['show_ship_to'] ?? true)<br>{!! nl2br(e($bill['address'])) !!}@endunless
                @if (($b['show_tax_id'] ?? false) && $bill['tax_id'])<br><span class="muted">{{ $bill['tax_id'] }}</span>@endif
            </td>
            <td style="padding:4pt">@if ($b['show_ship_to'] ?? true){!! nl2br(e($ship['address'])) !!}@endif</td>
        </tr>
    </table>
@endif
