{{-- Include with @include('pdf._signature', ['leftLabel' => 'Penerima', 'rightLabel' => 'Hormat kami']) --}}
@php
    $stamp = \App\Support\Pdf::assetPath($ui->pdf_stamp_path ?? null);
    $signature = \App\Support\Pdf::assetPath($ui->pdf_signature_path ?? null);
@endphp
<table class="sign" style="margin-top:18pt">
    <tr>
        <td style="width:50%; text-align:center">
            <div class="label">{{ $leftLabel ?? 'Penerima' }}</div>
            <br><br><br>(..................................)
        </td>
        <td style="width:50%; text-align:center">
            <div class="label">{{ $rightLabel ?? 'Hormat kami' }}</div>
            @if ($stamp)<img src="{{ $stamp }}">@endif
            @if ($signature)<img src="{{ $signature }}">@endif
            <br>{{ $company->name }}
        </td>
    </tr>
</table>
