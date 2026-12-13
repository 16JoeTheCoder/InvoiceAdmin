@extends('pdf.layout')
@use('App\Support\MoneyMath')
@php
    $customer = $invoice->customer;
    $date = $payment?->payment_date ?? today();
@endphp

@section('title', 'Kwitansi')

@section('doc_meta')
    <strong>KW-{{ $invoice->invoice_number }}{{ $payment ? '-'.$payment->id : '' }}</strong><br>
    <span class="muted">Tanggal</span> {{ $date->format('d/m/Y') }}
@endsection

@section('content')
    <table style="margin-top:6pt">
        <tr>
            <td style="width:28%; padding:6pt 0" class="muted">Sudah terima dari</td>
            <td style="padding:6pt 0"><strong>{{ $customer->name }}</strong></td>
        </tr>
        <tr>
            <td style="padding:6pt 0" class="muted">Uang sejumlah</td>
            <td style="padding:6pt 0" class="box"><em>{{ ucfirst(app(\App\Services\TerbilangService::class)->spell((string) $amount)) }}</em></td>
        </tr>
        <tr>
            <td style="padding:6pt 0" class="muted">Untuk pembayaran</td>
            <td style="padding:6pt 0">
                Untuk pembayaran invoice {{ $invoice->invoice_number }} tanggal {{ $invoice->issue_date->format('d/m/Y') }}
                @if ($payment?->bank_ref)<br><span class="muted">Ref. {{ $payment->bank_ref }}</span>@endif
            </td>
        </tr>
    </table>

    <table class="totals" style="width:50%; margin-top:14pt">
        <tr class="grand"><td>Jumlah</td><td class="num">{{ MoneyMath::idr($amount) }}</td></tr>
    </table>

    @include('pdf._signature', ['leftLabel' => 'Penyetor', 'rightLabel' => 'Penerima'])
@endsection
