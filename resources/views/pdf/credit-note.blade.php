@extends('pdf.layout')
{{-- Nota Retur. Data: $creditNote (with items.product, customer, invoice). --}}
@php use App\Support\MoneyMath as M; $cn = $creditNote; @endphp

@section('title', 'Nota Retur')

@section('doc_meta')
    <table style="width:auto; margin-left:auto">
        <tr><td class="label">No.</td><td class="num"><strong>{{ $cn->number }}</strong></td></tr>
        <tr><td class="label">Tanggal</td><td class="num">{{ $cn->issue_date?->format('d M Y') }}</td></tr>
        <tr><td class="label">Atas faktur</td><td class="num">{{ $cn->invoice->invoice_number }}</td></tr>
        <tr><td class="label">Status</td><td class="num">{{ $cn->status === 'posted' ? 'Diposting' : 'Draft' }}</td></tr>
    </table>
@endsection

@section('content')
    <div class="box" style="margin-bottom:10pt">
        <div class="label">Pembeli</div>
        <strong>{{ $cn->customer->name }}</strong><br>
        <span class="muted">{!! nl2br(e($cn->customer->address)) !!}</span>
        @if ($cn->customer->npwp_16)<br><span class="muted">NPWP {{ $cn->customer->npwp_16 }}</span>@endif
        @if ($cn->reason)<br><br><span class="label">Alasan retur</span><br>{{ $cn->reason }}@endif
    </div>

    <table class="items">
        <thead>
            <tr>
                <th style="width:5%">#</th>
                <th>Barang dikembalikan</th>
                <th class="num" style="width:10%">Qty</th>
                <th class="num" style="width:20%">Harga satuan</th>
                <th class="num" style="width:20%">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($cn->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product->name }}<br><span class="muted" style="font-size:7.5pt">{{ $item->product->sku }}</span></td>
                    <td class="num">{{ $item->qty }}</td>
                    <td class="num">{{ M::idr($item->unit_price, symbol: false) }}</td>
                    <td class="num">{{ M::idr(M::mul($item->unit_price, (string) $item->qty), symbol: false) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width:46%; margin-left:auto; margin-top:8pt">
        <tr><td>Harga jual (DPP)</td><td class="num">{{ M::idr($cn->subtotal) }}</td></tr>
        <tr><td>DPP Nilai Lain</td><td class="num">{{ M::idr($cn->other_tax_base) }}</td></tr>
        <tr><td>PPN dikembalikan</td><td class="num">{{ M::idr($cn->vat_amount) }}</td></tr>
        <tr class="grand"><td>Total retur</td><td class="num">{{ M::idr($cn->grand_total) }}</td></tr>
    </table>
@endsection

@section('signature')
    @include('pdf._signature', ['leftLabel' => 'Pembeli', 'rightLabel' => 'Penjual'])
@endsection
