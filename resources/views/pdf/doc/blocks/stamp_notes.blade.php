@php
    $notes = array_values(array_filter(array_map('trim', explode("\n", (string) ($b['notes'] ?? '')))));
    if (filled($doc['notes'])) { $notes = [...$notes, ...array_filter(array_map('trim', explode("\n", $doc['notes'])))]; }
    $signature = \App\Support\Pdf::assetPath($ui->pdf_signature_path ?? null);
    $stampImg = \App\Support\Pdf::assetPath($ui->pdf_stamp_path ?? null);
    $stampColor = $stamp === 'VOID' ? '#59616D' : '#C8102E';
@endphp
<table style="margin-top:6pt">
    <tr>
        <td style="width:50%; text-align:center; vertical-align:bottom; padding-bottom:4pt">
            @if (filled($b['signature_label'] ?? null))
                @if ($signature)<img src="{{ $signature }}" style="max-height:40pt"><br>@endif
                {{ $b['signature_label'] }}
            @endif
        </td>
        <td style="width:50%">
            @if (($b['show_stamp'] ?? true) && in_array($stamp, ['PAID', 'VOID'], true))
                <div class="stamp" style="color: {{ $stampColor }}">{{ $stamp }}</div>
            @endif
            @if ($stampImg && ($b['show_stamp'] ?? true))<img src="{{ $stampImg }}" style="max-height:46pt">@endif
            @if ($notes)
                <div style="margin-top:4pt">{{ $b['notes_title'] ?? 'Notes:' }}</div>
                <ul class="bullets" style="font-size: {{ $s['font_size'] - 1.5 }}pt">@foreach ($notes as $n)<li>{{ $n }}</li>@endforeach</ul>
            @endif
        </td>
    </tr>
</table>
