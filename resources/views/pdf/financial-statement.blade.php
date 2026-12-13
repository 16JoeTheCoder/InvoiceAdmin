@extends('pdf.layout')

@php
    use App\Support\MoneyMath;
    $n = $report['numericFrom'];
    $cell = fn ($v, $i) => $i >= $n ? ($v === null ? '' : MoneyMath::idr($v, false, false)) : ($v ?? '');
    $span = count($report['columns']);
@endphp

@section('title', $report['title'])

@section('doc_meta')
    <span class="muted">{{ $report['period'] }}</span><br>
    <span class="muted">Dicetak {{ now()->format('d/m/Y H:i') }} · dalam Rupiah</span>
@endsection

@section('content')
    <table class="items">
        <thead>
            <tr>
                @foreach ($report['columns'] as $i => $column)
                    <th @if ($i >= $n) class="num" style="text-align:right" @endif>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($report['blocks'] as $block)
                @if ($block['heading'])
                    <tr><td colspan="{{ $span }}" style="font-weight:bold; padding-top:9pt; border-bottom:0">{{ $block['heading'] }}</td></tr>
                @endif
                @foreach ($block['rows'] as $row)
                    <tr>
                        @foreach ($row as $i => $value)
                            <td @if ($i >= $n) class="num" @endif>{{ $cell($value, $i) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                @if ($block['total'])
                    <tr>
                        @foreach ($block['total'] as $i => $value)
                            <td @if ($i >= $n) class="num" @endif style="font-weight:bold">{{ $cell($value, $i) }}</td>
                        @endforeach
                    </tr>
                @endif
            @empty
                <tr><td colspan="{{ $span }}" class="muted">{{ $report['note'] ?? 'Tidak ada transaksi pada periode ini.' }}</td></tr>
            @endforelse
        </tbody>
        @if ($report['grandTotal'])
            <tfoot>
                <tr>
                    @foreach ($report['grandTotal'] as $i => $value)
                        <td @if ($i >= $n) class="num" @endif style="font-weight:bold; font-size:10pt; border-top:0.6pt solid #1b2230; border-bottom:2pt double #1b2230">{{ $cell($value, $i) }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>

    @if ($report['note'] && $report['blocks'])
        <p style="color:#e11d48; margin-top:8pt">{{ $report['note'] }}</p>
    @endif
@endsection
