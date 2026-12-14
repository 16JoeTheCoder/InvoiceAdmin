{{-- One print job = one A4 PDF. $pages: list of ['kind' => invoice|sj, 'tpl' => DocumentTemplate, 'copy' => ?string]. --}}
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $doc['number'] }}</title>
<style>
    @page { margin: 12mm 13mm; }
    body { margin: 0; color: #15191F; line-height: 1.35; }
    .sheet { position: relative; }
    .break { page-break-after: always; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .c { text-align: center; }
    .muted { color: #59616D; }
    .mark { position: absolute; left: 0; right: 0; text-align: center; font-weight: bold; color: #9aa1ab; opacity: .28; }
    .half { position: relative; height: 128mm; overflow: hidden; }
    .cut { border-top: 0.6pt dashed #b8bec7; margin: 4mm 0 5mm; }
    .grid td, .grid th { border: 0.6pt solid #2a2f36; padding: 3pt 4pt; }
    .lines td { border-bottom: 0.4pt solid #dde1e6; padding: 4pt 4pt; }
    .lines th { border-bottom: 0.8pt solid #15191F; padding: 4pt; text-align: left; }
    .box { border: 0.8pt solid #2a2f36; padding: 4pt 6pt; }
    .stamp { font-size: 22pt; font-weight: bold; letter-spacing: 1pt; }
    .bullets { margin: 2pt 0 0; padding-left: 12pt; }
    .bullets li { margin: 0 0 2pt; }
</style>
</head>
<body>
@foreach ($pages as $p)
    @php
        $tpl = $p['tpl'];
        $s = ($tpl->settings_json ?? []) + ['accent' => '#1F4E86', 'font_size' => 9.5];
        $font = ($s['font'] ?? 'sans') === 'serif' ? "'DejaVu Serif', serif" : "'DejaVu Sans', sans-serif";
        $last = $loop->last;
    @endphp
    @if ($p['kind'] === 'sj')
        @php $twoUp = (bool) ($s['two_up'] ?? true); @endphp
        @foreach ([null, $s['copy_label'] ?? 'COPY'] as $copy)
            <div class="{{ $twoUp ? 'half' : 'sheet' }}" style="font-family: {{ $font }}; font-size: {{ $s['font_size'] }}pt">
                @include('pdf.doc.body', ['mode' => 'sj', 'copy' => $copy])
            </div>
            @if ($twoUp && $copy === null)<div class="cut"></div>@endif
            @if (! $twoUp && ! ($last && $copy !== null))<div class="break"></div>@endif
        @endforeach
        @if ($twoUp && ! $last)<div class="break"></div>@endif
    @else
        <div class="sheet" style="font-family: {{ $font }}; font-size: {{ $s['font_size'] }}pt">
            @include('pdf.doc.body', ['mode' => 'invoice', 'copy' => $p['copy']])
        </div>
        @unless ($last)<div class="break"></div>@endunless
    @endif
@endforeach
</body>
</html>
