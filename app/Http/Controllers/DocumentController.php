<?php

namespace App\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Services\DocumentRenderer;
use App\Services\DocumentTemplateLibrary;
use App\Support\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Inline PDFs: template previews and invoice print packs. */
class DocumentController extends Controller
{
    public function preview(Request $request, DocumentTemplate $template, DocumentRenderer $renderer, DocumentTemplateLibrary $library)
    {
        Gate::authorize('view', $template);
        $latest = $request->boolean('real') ? Invoice::query()->whereNotNull('finalized_at')->latest('id')->first() : null;
        $doc = $latest && Gate::allows('view', $latest) ? $renderer->invoiceData($latest) : DocumentRenderer::sampleData();

        $parts = $template->type === 'surat_jalan' ? ['sj'] : ['invoice', 'invoice_copy'];
        $sj = $template->type === 'surat_jalan' ? $template : $library->defaultFor('surat_jalan');

        return $this->inline($renderer->pdf($renderer->packHtml($doc, $template->type === 'invoice' ? $template : $library->defaultFor('invoice'), $sj, $parts)), 'preview-'.$template->id.'.pdf');
    }

    public function invoice(Request $request, Invoice $invoice, DocumentRenderer $renderer)
    {
        Gate::authorize('view', $invoice);
        $parts = array_values(array_intersect(explode(',', (string) $request->query('parts', 'invoice,invoice_copy,sj')), array_keys(DocumentRenderer::PARTS)));

        return $this->inline($renderer->invoicePack($invoice, $parts ?: ['invoice']), Pdf::filename($invoice->invoice_number, 'PACK'), $request->boolean('download'));
    }

    private function inline(string $bytes, string $name, bool $download = false)
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
