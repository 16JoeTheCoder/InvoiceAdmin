@extends('pdf.layout')
@use('App\Support\MoneyMath')
@php
    $paid = $invoice->status === \App\Enums\InvoiceStatus::Paid;
    $void = $invoice->status === \App\Enums\InvoiceStatus::Void;
    $watermark = $paid ? 'LUNAS' : ($void ? 'BATAL' : 'BELUM LUNAS');
    $watermarkTone = $paid ? 'paid' : 'unpaid';
    $customer = $invoice->customer;
    $isFull = $invoice->trx_code === \App\Enums\TrxCode::Full;
@endphp

@section('title', 'Invoice')

@section('doc_meta')
    <strong>{{ $invoice->invoice_number }}</strong><br>
    <span class="muted">Tanggal</span> {{ $invoice->issue_date->format('d/m/Y') }}<br>
    <span class="muted">Jatuh tempo</span> {{ $invoice->due_date->format('d/m/Y') }}<br>
    <span class="muted">Kode transaksi</span> {{ $invoice->trx_code?->value }}
    @if ($invoice->nsfp_number)<br><span class="muted">NSFP</span> {{ $invoice->nsfp_number }}@endif
@endsection

@section('content')
    <table style="margin-bottom:10pt">
        <tr>
            <td style="width:58%; vertical-align:top" class="box">
                <div class="label">Kepada</div>
                <strong>{{ $customer->name }}</strong><br>
                <span class="muted">{!! nl2br(e($customer->address)) !!}</span>
                @if ($customer->id_type === 'TIN' && $customer->npwp_16)
                    <br>NPWP {{ $customer->npwp_16 }}
                    @if ($customer->nitku_22)<br>NITKU {{ $customer->nitku_22 }}@endif
                @elseif ($customer->id_number)
                    <br>{{ $customer->id_type }} {{ $customer->id_number }}
                @endif
            </td>
            <td style="width:42%"></td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th>Produk</th>
                <th style="width:10%">DOT</th>
                <th class="num" style="width:8%">Qty</th>
                <th class="num" style="width:16%">Harga</th>
                <th class="num" style="width:13%">Diskon</th>
                <th class="num" style="width:17%">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product->sku }} · {{ $item->description ?: $item->product->name }}</td>
                    <td>{{ $item->batch?->dot_code ?? '-' }}</td>
                    <td class="num">{{ $item->qty }}</td>
                    <td class="num">{{ MoneyMath::idr($item->unit_price, symbol: false) }}</td>
                    <td class="num">{{ MoneyMath::isZero($item->discount) ? '-' : MoneyMath::idr($item->discount, symbol: false) }}</td>
                    <td class="num">{{ MoneyMath::idr($item->line_total, symbol: false) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top:8pt">
        <tr>
            <td style="width:52%; vertical-align:top; padding-right:12pt">
                <div class="label">Terbilang</div>
                <em>{{ ucfirst(app(\App\Services\TerbilangService::class)->spell((string) $invoice->grand_total)) }}</em>

                @if ($company->bank_account)
                    <div class="box" style="margin-top:10pt">
                        <div class="label">Pembayaran melalui transfer</div>
                        {{ $company->bank_name }}<br>
                        No. rekening <strong>{{ $company->bank_account }}</strong><br>
                        a.n. {{ $company->bank_holder }}<br>
                        <span class="muted">Cantumkan nomor invoice pada berita transfer.</span>
                    </div>
                @endif
            </td>
            <td style="width:48%; vertical-align:top">
                <table class="totals">
                    <tr><td>Subtotal</td><td class="num">{{ MoneyMath::idr($invoice->subtotal) }}</td></tr>
                    @unless (MoneyMath::isZero($invoice->discount_total))
                        <tr><td>Diskon</td><td class="num">-{{ MoneyMath::idr($invoice->discount_total) }}</td></tr>
                    @endunless
                    <tr><td>DPP</td><td class="num">{{ MoneyMath::idr($invoice->dpp_tax_base) }}</td></tr>
                    <tr><td>{{ $isFull ? 'DPP (nilai penuh)' : 'DPP Nilai Lain (11/12)' }}</td><td class="num">{{ MoneyMath::idr($invoice->other_tax_base) }}</td></tr>
                    <tr><td>PPN {{ rtrim(rtrim((string) $invoice->vat_rate, '0'), '.') }}%</td><td class="num">{{ MoneyMath::idr($invoice->vat_amount) }}</td></tr>
                    <tr class="grand"><td>Total</td><td class="num">{{ MoneyMath::idr($invoice->grand_total) }}</td></tr>
                    @if (MoneyMath::gt($invoice->paid_amount, 0))
                        <tr><td class="muted">Dibayar</td><td class="num muted">{{ MoneyMath::idr($invoice->paid_amount) }}</td></tr>
                        <tr><td><strong>Sisa tagihan</strong></td><td class="num"><strong>{{ MoneyMath::idr($invoice->balanceDue()) }}</strong></td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    @if ($invoice->notes)
        <p class="muted" style="margin-top:10pt">{!! nl2br(e($invoice->notes)) !!}</p>
    @endif

    @include('pdf._signature', ['leftLabel' => 'Penerima', 'rightLabel' => 'Hormat kami'])
@endsection
