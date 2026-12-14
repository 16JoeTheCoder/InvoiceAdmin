<div style="margin: 4pt 0; text-align: {{ $b['align'] ?? 'left' }}">{!! nl2br(e(\App\Services\SheetTemplate::fill((string) ($b['content'] ?? ''), $doc, $s))) !!}</div>
