@extends('pdf.layout')
{{-- Dealer price list, grouped by brand then tire size. Data: $priceList with items.product. Landscape. --}}
@php
    use App\Support\MoneyMath as M;
    $groups = $priceList->items
        ->sortBy(fn ($i) => [$i->product->brand ?? '', $i->product->tire_size ?? '', $i->product->sku])
        ->groupBy(fn ($i) => $i->product->brand ?: 'Lainnya');
@endphp

@section('title', 'Daftar Harga')

@section('doc_meta')
    <table style="width:auto; margin-left:auto">
        <tr><td class="label">Kategori</td><td class="num"><strong>{{ $priceList->name }}</strong></td></tr>
        <tr><td class="label">Kode</td><td class="num">{{ $priceList->code }}</td></tr>
        <tr><td class="label">Berlaku</td><td class="num">{{ now()->format('d M Y') }}</td></tr>
    </table>
@endsection

@section('content')
    @forelse ($groups as $brand => $items)
        <div style="font-size:10.5pt; font-weight:bold; margin:{{ $loop->first ? '0' : '12pt' }} 0 3pt">{{ $brand }}</div>
        <table class="items">
            <thead>
                <tr>
                    <th style="width:16%">Ukuran</th>
                    <th style="width:16%">SKU</th>
                    <th>Nama barang</th>
                    <th style="width:12%">Load/Speed</th>
                    <th class="num" style="width:16%">Harga (belum PPN)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td>{{ $item->product->tire_size }}</td>
                        <td>{{ $item->product->sku }}</td>
                        <td>{{ $item->product->name }}</td>
                        <td>{{ $item->product->load_speed_index }}</td>
                        <td class="num">{{ M::idr($item->price) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="muted">Belum ada barang pada daftar harga ini.</p>
    @endforelse
@endsection
