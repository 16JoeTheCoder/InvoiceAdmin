@extends('pdf.layout')

@section('title', 'Surat Transfer Stok')

@section('doc_meta')
    <table style="width:auto; margin-left:auto">
        <tr><td class="label">No.</td><td style="padding-left:8pt">{{ $transfer->number }}</td></tr>
        <tr><td class="label">Tanggal</td><td style="padding-left:8pt">{{ $transfer->transfer_date?->format('d/m/Y') }}</td></tr>
        @if ($transfer->shipped_at)
            <tr><td class="label">Dikirim</td><td style="padding-left:8pt">{{ $transfer->shipped_at->format('d/m/Y H:i') }}</td></tr>
        @endif
    </table>
@endsection

@section('content')
    <table style="margin-bottom:10pt">
        <tr>
            <td style="width:49%; vertical-align:top" class="box">
                <div class="label">Dari gudang</div>
                <strong>{{ $transfer->fromWarehouse->name }}</strong> ({{ $transfer->fromWarehouse->code }})<br>
                <span class="muted">{!! nl2br(e($transfer->fromWarehouse->address)) !!}</span>
            </td>
            <td style="width:2%"></td>
            <td style="width:49%; vertical-align:top" class="box">
                <div class="label">Ke gudang</div>
                <strong>{{ $transfer->toWarehouse->name }}</strong> ({{ $transfer->toWarehouse->code }})<br>
                <span class="muted">{!! nl2br(e($transfer->toWarehouse->address)) !!}</span>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width:6%">No</th>
                <th style="width:20%">SKU</th>
                <th>Nama barang</th>
                <th style="width:12%">DOT</th>
                <th class="num" style="width:12%">Qty</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($transfer->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product->sku }}</td>
                    <td>{{ $item->product->name }}@if ($item->product->tire_size) <span class="muted">· {{ $item->product->tire_size }}</span>@endif</td>
                    <td>{{ $item->batch?->dot_code ?? '—' }}</td>
                    <td class="num">{{ $item->qty }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals" style="width:40%; margin-left:auto; margin-top:6pt">
        <tr class="grand">
            <td>Total unit</td>
            <td class="num">{{ $transfer->items->sum('qty') }}</td>
        </tr>
    </table>

    @if ($transfer->notes)
        <p class="muted" style="margin-top:10pt">Catatan: {{ $transfer->notes }}</p>
    @endif

    @include('pdf._signature', ['leftLabel' => 'Pengirim', 'rightLabel' => 'Penerima'])
@endsection
