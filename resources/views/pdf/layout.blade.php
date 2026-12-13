{{-- Frozen A4 layout shared by every PDF. Child views: @extends('pdf.layout') and fill @section('content').
     Optional: @section('title'), @section('doc_meta') (right-hand header block), $watermark (string). --}}
@php
    $style = $ui->pdf_template_style ?? 'executive_minimal';
    $brand = $ui->brand_primary_hex ?? '#2F5BEA';
    $logo = \App\Support\Pdf::assetPath($company->logo_path);
    $stamp = \App\Support\Pdf::assetPath($ui->pdf_stamp_path);
    $signature = \App\Support\Pdf::assetPath($ui->pdf_signature_path);
    $compact = $style === 'compact_b2b';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>@yield('title', 'Document')</title>
<style>
    @page { margin: {{ $compact ? '14mm 12mm' : '18mm 16mm' }}; }
    * { font-family: 'DejaVu Sans', sans-serif; }
    body { font-size: {{ $compact ? '8.5pt' : '9.5pt' }}; color: #1b2230; line-height: 1.4; }
    h1 { font-size: 15pt; margin: 0 0 2pt; color: {{ $style === 'classic_corporate' ? $brand : '#0f1726' }}; letter-spacing: .2pt; }
    .muted { color: #5b6476; }
    .num { text-align: right; white-space: nowrap; }
    table { width: 100%; border-collapse: collapse; }
    .header td { vertical-align: top; }
    .rule { border-top: {{ $style === 'classic_corporate' ? '2pt solid '.$brand : '0.6pt solid #c9cfda' }}; margin: 8pt 0 10pt; }
    .items th { text-align: left; font-size: 8pt; color: #5b6476; font-weight: normal; border-bottom: 0.6pt solid #c9cfda; padding: 4pt 4pt; }
    .items td { padding: {{ $compact ? '3pt' : '5pt' }} 4pt; border-bottom: 0.4pt solid #e3e7ee; }
    .totals td { padding: 3pt 4pt; }
    .totals .grand td { font-weight: bold; font-size: 10.5pt; border-top: 0.6pt solid #1b2230; border-bottom: 2pt double #1b2230; }
    .box { border: 0.6pt solid #c9cfda; padding: 6pt 8pt; }
    .label { font-size: 7.5pt; color: #5b6476; }
    .watermark { position: fixed; top: 38%; left: 8%; width: 84%; text-align: center; font-size: 64pt; font-weight: bold; color: rgba(14,159,110,.10); transform: rotate(-24deg); }
    .watermark.unpaid { color: rgba(225,29,72,.09); }
    .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7pt; color: #5b6476; border-top: 0.4pt solid #e3e7ee; padding-top: 3pt; }
    .sign td { vertical-align: bottom; height: 70pt; }
    .sign img { max-height: 56pt; }
</style>
@stack('styles')
</head>
<body>
@isset($watermark)
    <div class="watermark {{ ($watermarkTone ?? '') === 'unpaid' ? 'unpaid' : '' }}">{{ $watermark }}</div>
@endisset

<table class="header">
    <tr>
        <td style="width:58%">
            @if ($logo)<img src="{{ $logo }}" style="max-height:38pt; margin-bottom:4pt"><br>@endif
            <strong style="font-size:11pt">{{ $company->name }}</strong><br>
            <span class="muted">{!! nl2br(e($company->address)) !!}</span><br>
            <span class="muted">
                @if ($company->phone) Tel {{ $company->phone }} @endif
                @if ($company->email) · {{ $company->email }} @endif
            </span><br>
            @if ($company->npwp_16)<span class="muted">NPWP {{ $company->npwp_16 }}</span>@endif
        </td>
        <td style="width:42%; text-align:right">
            <h1>@yield('title')</h1>
            @yield('doc_meta')
        </td>
    </tr>
</table>
<div class="rule"></div>

@yield('content')

@hasSection('signature')
    @yield('signature')
@endif

<div class="footer">
    {{ $ui->pdf_footer_terms ?: 'Barang yang sudah dibeli tidak dapat dikembalikan tanpa persetujuan tertulis.' }}
</div>
</body>
</html>
