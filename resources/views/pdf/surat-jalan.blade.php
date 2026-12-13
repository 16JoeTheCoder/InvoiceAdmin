@extends('pdf.layout')
@php
    $invoice = $note->invoice;
    $customer = $invoice->customer;
@endphp

@section('title', 'Surat Jalan')

@section('doc_meta')
    <strong>{{ $note->number }}</strong><br>
    <span class="muted">Tanggal kirim</span> {{ $note->delivery_date->format('d/m/Y') }}<br>
    <span class="muted">Invoice</span> {{ $invoice->invoice_number }}
@endsection

@section('content')
    <table style="margin-bottom:10pt">
        <tr>
            <td style="width:58%; vertical-align:top" class="box">
                <div class="label">Dikirim kepada</div>
                <strong>{{ $customer->name }}</strong><br>
                <span class="muted">{!! nl2br(e($customer->address)) !!}</span>
                @if ($customer->phone)<br>Tel {{ $customer->phone }}@endif
            </td>
            <td style="width:42%; vertical-align:top; padding-left:12pt">
                <div class="label">Pengemudi</div>
                {{ $note->driver_name ?: '-' }}<br>
                <div class="label" style="margin-top:4pt">No. polisi</div>
                {{ $note->vehicle_plate ?: '-' }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width:5%">#</th>
                <th style="width:22%">Kode</th>
                <th>Nama barang</th>
                <th style="width:12%">DOT</th>
                <th class="num" style="width:10%">Qty</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product->sku }}</td>
                    <td>{{ $item->description ?: $item->product->name }}</td>
                    <td>{{ $item->batch?->dot_code ?? '-' }}</td>
                    <td class="num">{{ $item->qty }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="4"><strong>Total</strong></td>
                <td class="num"><strong>{{ $invoice->items->sum('qty') }}</strong></td>
            </tr>
        </tbody>
    </table>

    @if ($note->notes)
        <p class="muted" style="margin-top:10pt">{!! nl2br(e($note->notes)) !!}</p>
    @endif

    <p class="muted" style="margin-top:10pt">Barang telah diterima dalam keadaan baik dan jumlah yang sesuai.</p>

    @include('pdf._signature', ['leftLabel' => 'Penerima', 'rightLabel' => 'Pengirim'])
@endsection
