@extends('pdf.layout')
{{-- Statement of account. Data from CommercialFlowService::statementData(). --}}
@php use App\Support\MoneyMath as M; @endphp

@section('title', 'Rekening Koran Piutang')

@section('doc_meta')
    <table style="width:auto; margin-left:auto">
        <tr><td class="label">Pelanggan</td><td class="num"><strong>{{ $customer->code }}</strong></td></tr>
        <tr><td class="label">Periode</td><td class="num">{{ $from->format('d M Y') }} – {{ $to->format('d M Y') }}</td></tr>
        <tr><td class="label">Dicetak</td><td class="num">{{ now()->format('d M Y') }}</td></tr>
    </table>
@endsection

@section('content')
    <div class="box" style="margin-bottom:10pt">
        <strong>{{ $customer->name }}</strong><br>
        <span class="muted">{!! nl2br(e($customer->address)) !!}</span>
    </div>

    <table class="items">
        <thead>
            <tr>
                <th style="width:13%">Tanggal</th>
                <th style="width:14%">Jenis</th>
                <th>Referensi</th>
                <th class="num" style="width:16%">Debit</th>
                <th class="num" style="width:16%">Kredit</th>
                <th class="num" style="width:17%">Saldo</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $from->format('d M Y') }}</td>
                <td colspan="4">Saldo awal</td>
                <td class="num">{{ M::idr($opening, symbol: false) }}</td>
            </tr>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['date']->format('d M Y') }}</td>
                    <td>{{ $row['type'] }}</td>
                    <td>{{ $row['ref'] }}</td>
                    <td class="num">{{ M::isZero($row['debit']) ? '' : M::idr($row['debit'], symbol: false) }}</td>
                    <td class="num">{{ M::isZero($row['credit']) ? '' : M::idr($row['credit'], symbol: false) }}</td>
                    <td class="num">{{ M::idr($row['balance'], symbol: false) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">Tidak ada transaksi pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals" style="width:46%; margin-left:auto; margin-top:8pt">
        <tr class="grand"><td>Saldo akhir</td><td class="num">{{ M::idr($closing) }}</td></tr>
    </table>

    <div class="label" style="margin-top:16pt">Umur piutang per {{ $to->format('d M Y') }}</div>
    <table class="items" style="margin-top:3pt">
        <thead>
            <tr>
                @foreach ($aging as $bucket => $amount)<th class="num">{{ $bucket }}</th>@endforeach
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                @foreach ($aging as $amount)<td class="num">{{ M::idr($amount, symbol: false) }}</td>@endforeach
                <td class="num"><strong>{{ M::idr($agingTotal, symbol: false) }}</strong></td>
            </tr>
        </tbody>
    </table>
@endsection
