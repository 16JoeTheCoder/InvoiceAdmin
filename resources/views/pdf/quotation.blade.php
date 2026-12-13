@extends('pdf.layout')
{{-- Quotation (Penawaran Harga) and sales order. Data: $doc (Quotation|SalesOrder with items.product, customer, salesRep), optional $title. --}}
@php
    use App\Support\MoneyMath as M;
    $isQuote = $doc instanceof \App\Models\Quotation;
    $docTitle = $title ?? ($isQuote ? 'Penawaran Harga' : 'Pesanan Penjualan');
    $date = $isQuote ? $doc->issue_date : $doc->order_date;
@endphp

@section('title', $docTitle)

@section('doc_meta')
    <table style="width:auto; margin-left:auto">
        <tr><td class="label">No.</td><td class="num"><strong>{{ $doc->number }}</strong></td></tr>
        <tr><td class="label">Tanggal</td><td class="num">{{ $date?->format('d M Y') }}</td></tr>
        @if ($isQuote && $doc->valid_until)
            <tr><td class="label">Berlaku s/d</td><td class="num">{{ $doc->valid_until->format('d M Y') }}</td></tr>
        @endif
        @if ($doc->salesRep)
            <tr><td class="label">Sales</td><td class="num">{{ $doc->salesRep->name }}</td></tr>
        @endif
    </table>
@endsection

@section('content')
    <div class="box" style="margin-bottom:10pt">
        <div class="label">Kepada</div>
        <strong>{{ $doc->customer->name }}</strong><br>
        <span class="muted">{!! nl2br(e($doc->customer->address)) !!}</span>
        @if ($doc->customer->npwp_16)<br><span class="muted">NPWP {{ $doc->customer->npwp_16 }}</span>@endif
    </div>

    <table class="items">
        <thead>
            <tr>
                <th style="width:5%">#</th>
                <th>Barang</th>
                <th class="num" style="width:9%">Qty</th>
                <th class="num" style="width:17%">Harga</th>
                <th class="num" style="width:14%">Diskon</th>
                <th class="num" style="width:18%">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($doc->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->description ?: $item->product->name }}<br><span class="muted" style="font-size:7.5pt">{{ $item->product->sku }}{{ $item->product->tire_size ? ' · '.$item->product->tire_size : '' }}</span></td>
                    <td class="num">{{ $item->qty }}</td>
                    <td class="num">{{ M::idr($item->unit_price, symbol: false) }}</td>
                    <td class="num">{{ M::idr($item->discount, symbol: false) }}</td>
                    <td class="num">{{ M::idr($item->line_total, symbol: false) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width:46%; margin-left:auto; margin-top:8pt">
        <tr><td>Subtotal</td><td class="num">{{ M::idr($doc->subtotal) }}</td></tr>
        @if (M::gt($doc->discount_total, '0'))
            <tr><td>Diskon</td><td class="num">-{{ M::idr($doc->discount_total) }}</td></tr>
        @endif
        <tr><td>PPN</td><td class="num">{{ M::idr($doc->vat_amount) }}</td></tr>
        <tr class="grand"><td>Total</td><td class="num">{{ M::idr($doc->grand_total) }}</td></tr>
    </table>

    <div style="margin-top:14pt">
        <div class="label">Syarat &amp; ketentuan</div>
        <ul style="margin:3pt 0 0 12pt; padding:0">
            @if ($isQuote)
                <li>Penawaran berlaku sampai {{ $doc->valid_until?->format('d M Y') ?? '14 hari sejak tanggal penawaran' }}.</li>
            @endif
            <li>Harga satuan belum termasuk PPN; PPN dihitung sesuai ketentuan yang berlaku.</li>
            <li>Pembayaran {{ $doc->customer->payment_terms_days }} hari setelah tanggal faktur.</li>
            <li>Ketersediaan stok dapat berubah sewaktu-waktu sebelum pesanan dikonfirmasi.</li>
        </ul>
        @if ($doc->notes)
            <p class="muted" style="margin-top:6pt">{!! nl2br(e($doc->notes)) !!}</p>
        @endif
    </div>
@endsection

@section('signature')
    @include('pdf._signature', ['leftLabel' => 'Disetujui oleh', 'rightLabel' => 'Hormat kami'])
@endsection
