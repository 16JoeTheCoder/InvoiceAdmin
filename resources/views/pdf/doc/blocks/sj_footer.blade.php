@php
    $remarks = array_values(array_filter(array_map('trim', explode("\n", (string) ($b['remarks'] ?? '')))));
    $footer = array_values(array_filter(array_map('trim', explode("\n", (string) ($b['footer'] ?? '')))));
    foreach ([$doc['notes'] ?? null, $doc['sj_notes'] ?? null] as $extra) {
        if (filled($extra)) { $footer = [...$footer, ...array_filter(array_map('trim', explode("\n", $extra)))]; }
    }
@endphp
@if ($remarks)
    <table class="grid" style="margin-top:-6pt">
        @foreach ($remarks as $r)
            <tr>
                @if ($loop->first)<td rowspan="{{ count($remarks) }}" style="width:22%; vertical-align:middle; padding-left:18pt">Keterangan :</td>@endif
                <td>&#8226; {{ $r }}</td>
            </tr>
        @endforeach
    </table>
@endif
<table style="margin-top:8pt; font-size: {{ $s['font_size'] - 2 }}pt">
    <tr>
        <td style="width:58%">@foreach ($footer as $f){{ $f }}<br>@endforeach</td>
        <td style="width:21%; text-align:center; font-size: {{ $s['font_size'] }}pt">{{ $b['left_sign'] ?? 'Penerima,' }}</td>
        <td style="width:21%; text-align:center; font-size: {{ $s['font_size'] }}pt">{{ $b['right_sign'] ?? 'Hormat Kami,' }}</td>
    </tr>
</table>
