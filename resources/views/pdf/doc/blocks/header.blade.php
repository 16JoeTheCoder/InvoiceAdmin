@php
    $logo = $company->pdfLogoPath();
    $isMark = $logo && str_ends_with($logo, '.svg');
    $meta = $b['meta'] ?? ['date', 'number'];
    $labels = ['date' => '', 'number' => 'No: ', 'terms' => 'Terms: ', 'due_date' => 'Due: ', 'trx_code' => 'Kode: '];
    $values = ['date' => $mode === 'sj' ? $doc['sj_date'] : $doc['date'], 'number' => $mode === 'sj' ? $doc['sj_number'] : $doc['number'], 'terms' => $doc['terms'], 'due_date' => $doc['due_date'], 'trx_code' => $doc['trx_code']];
    $compact = (bool) ($b['compact'] ?? false);
@endphp
<table style="margin-bottom: {{ $compact ? 4 : 8 }}pt">
    <tr>
        <td style="width:60%">
            @if ($logo && ! $isMark)
                <img src="{{ $logo }}" style="max-height: {{ $compact ? 22 : 42 }}pt"><br>
            @else
                @if ($isMark)<img src="{{ $logo }}" style="height: {{ $compact ? 14 : 22 }}pt; width: {{ $compact ? 14 : 22 }}pt; margin-bottom: 2pt"><br>@endif
                <div style="font-weight:bold; font-size: {{ $compact ? 11 : 15 }}pt; color: {{ $s['accent'] }}">{{ $compact ? $company->name : mb_strtoupper($company->name) }}</div>
            @endif
            @if (filled($b['tagline'] ?? null) && (! $logo || $isMark))
                <div style="font-size:7pt; letter-spacing:3pt; color: {{ $s['accent'] }}">{{ $b['tagline'] }}</div>
            @endif
            @if ($b['show_contacts'] ?? false)
                <div style="border-top:0.8pt solid #15191F; margin-top:5pt; padding-top:5pt">
                    @if ($company->sales_email ?: $company->email)<span style="color: {{ $s['accent'] }}; text-decoration: underline">{{ $company->sales_email ?: $company->email }}</span><br>@endif
                    @if ($company->sales_whatsapp ?: $company->phone)Whatsapp: {{ $company->sales_whatsapp ?: $company->phone }}@endif
                </div>
            @endif
        </td>
        <td style="width:40%; text-align:right">
            <div style="font-size: {{ $compact ? 15 : 20 }}pt; font-weight: bold; letter-spacing: .5pt; {{ $compact ? 'text-decoration: underline;' : '' }}">{{ $b['title'] ?? 'INVOICE' }}</div>
            <div style="margin-top: {{ $compact ? 4 : 14 }}pt; {{ $compact ? 'font-weight:bold' : '' }}">
                @foreach ($meta as $m)
                    @if (filled($values[$m] ?? null)){{ $labels[$m] ?? '' }}{{ $values[$m] }}<br>@endif
                @endforeach
            </div>
        </td>
    </tr>
</table>
