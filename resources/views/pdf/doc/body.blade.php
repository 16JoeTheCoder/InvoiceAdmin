{{-- One document body: an imported sheet, or the template's blocks in order. --}}
@if ($copy)
    <div class="mark" style="top: {{ $mode === 'sj' ? '42%' : '40%' }}; font-size: {{ $mode === 'sj' ? 30 : 54 }}pt">{{ $copy }}</div>
@endif
@if ($mode === 'invoice' && $stamp === 'DRAFT')
    <div class="mark" style="top: 30%; font-size: 64pt; color:#c8102e">DRAFT</div>
@endif
@if (($tpl->source ?? null) === 'xlsx' && ! empty($tpl->sheet_json))
    @include('pdf.doc.sheet', ['sheet' => $tpl->sheet_json])
@else
    @foreach ($tpl->blocks_json ?? [] as $block)
        @includeIf('pdf.doc.blocks.'.$block['type'], ['b' => $block['data'] ?? []])
    @endforeach
@endif
