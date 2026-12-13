@extends('pdf.layout')
@php use App\Support\MoneyMath; @endphp

@section('title', 'Rekonsiliasi SPT Masa PPN')

@section('doc_meta')
    <span class="muted">Masa pajak</span> <strong>{{ $summary['label'] }}</strong><br>
    <span class="muted">Dicetak {{ now()->format('d/m/Y H:i') }}</span>
@endsection

@section('content')
    <table class="items">
        <thead>
            <tr>
                <th>Kode transaksi</th>
                <th class="num">Faktur</th>
                <th class="num">DPP</th>
                <th class="num">DPP Nilai Lain</th>
                <th class="num">PPN</th>
                <th class="num">Retur</th>
                <th class="num">PPN neto</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($summary['breakdown'] as $row)
                <tr>
                    <td>{{ $row['trx_code'] }}</td>
                    <td class="num">{{ $row['count'] }}</td>
                    <td class="num">{{ MoneyMath::idr($row['dpp'], symbol: false) }}</td>
                    <td class="num">{{ MoneyMath::idr($row['other_tax_base'], symbol: false) }}</td>
                    <td class="num">{{ MoneyMath::idr($row['vat_amount'], symbol: false) }}</td>
                    <td class="num">{{ MoneyMath::idr(MoneyMath::neg($row['credit_note_vat']), symbol: false) }}</td>
                    <td class="num">{{ MoneyMath::idr($row['net_vat'], symbol: false) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Tidak ada faktur keluaran pada masa ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals" style="width:55%; margin:14pt 0 0 auto">
        <tr><td>PPN Keluaran ({{ $summary['invoice_count'] }} faktur)</td><td class="num">{{ MoneyMath::idr($summary['output_vat']) }}</td></tr>
        <tr><td>Dikurangi PPN atas retur</td><td class="num">{{ MoneyMath::idr(MoneyMath::neg($summary['credit_note_vat'])) }}</td></tr>
        <tr><td>PPN Masukan dapat dikreditkan</td><td class="num">{{ MoneyMath::idr(MoneyMath::neg($summary['ppn_masukan'])) }}</td></tr>
        <tr class="grand"><td>{{ $summary['position'] }}</td><td class="num">{{ MoneyMath::idr(MoneyMath::abs($summary['net'])) }}</td></tr>
    </table>

    <p class="muted" style="margin-top:14pt; font-size:7.5pt">
        PPN Masukan tidak dapat dikreditkan: {{ MoneyMath::idr($summary['non_creditable_vat']) }}.
        Dokumen ini adalah rekonsiliasi internal dan bukan SPT Masa PPN resmi.
    </p>
@endsection
