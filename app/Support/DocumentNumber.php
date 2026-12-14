<?php

namespace App\Support;

use App\Models\UiPreference;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Document numbering from UI Studio patterns, e.g. INV/{YYYY}/{MM}/{0000}.
 * Tokens: {YYYY} {YY} {MM} {DD} and a run of zeros in braces for the sequence ({0000} = 4 digits).
 * The sequence resets whenever the rendered prefix (before the counter) changes, i.e. per month for the default patterns.
 */
final class DocumentNumber
{
    /** @var array<string, array{0: string, 1: string, 2: string}> docType => [default pattern, table, column] */
    public const TYPES = [
        'invoice' => ['INV/{YYYY}/{MM}/{0000}', 'invoices', 'invoice_number'],
        'delivery_note' => ['SJ/{YYYY}/{MM}/{0000}', 'delivery_notes', 'number'],
        'quotation' => ['QUO/{YYYY}/{MM}/{0000}', 'quotations', 'number'],
        'sales_order' => ['SO/{YYYY}/{MM}/{0000}', 'sales_orders', 'number'],
        'credit_note' => ['CN/{YYYY}/{MM}/{0000}', 'credit_notes', 'number'],
        'purchase_order' => ['PO/{YYYY}/{MM}/{0000}', 'purchase_orders', 'number'],
        'stock_transfer' => ['TRF/{YYYY}/{MM}/{0000}', 'stock_transfers', 'number'],
        'journal_entry' => ['JV/{YYYY}/{MM}/{00000}', 'journal_entries', 'number'],
        'expense' => ['EXP/{YYYY}/{MM}/{0000}', 'expenses', 'number'],
        'vendor_bill' => ['BILL/{YYYY}/{MM}/{0000}', 'vendor_bills', 'number'],
    ];

    public static function pattern(string $docType): string
    {
        $patterns = UiPreference::current()->doc_numbering_patterns_json ?? [];

        return $patterns[$docType] ?? self::TYPES[$docType][0];
    }

    public static function next(string $docType, ?CarbonInterface $date = null): string
    {
        if ($docType === 'invoice') {
            return InvoiceNumber::preview($date); // continuous counter from Company settings
        }
        [, $table, $column] = self::TYPES[$docType];
        $date ??= now();
        $pattern = self::pattern($docType);

        $rendered = strtr($pattern, [
            '{YYYY}' => $date->format('Y'),
            '{YY}' => $date->format('y'),
            '{MM}' => $date->format('m'),
            '{DD}' => $date->format('d'),
        ]);

        if (! preg_match('/\{(0+)\}/', $rendered, $m, PREG_OFFSET_CAPTURE)) {
            $rendered .= '/{0000}';
            preg_match('/\{(0+)\}/', $rendered, $m, PREG_OFFSET_CAPTURE);
        }
        $width = strlen($m[1][0]);
        $prefix = substr($rendered, 0, $m[0][1]);
        $suffix = substr($rendered, $m[0][1] + strlen($m[0][0]));

        $last = DB::table($table)
            ->where($column, 'like', str_replace(['%', '_'], ['\%', '\_'], $prefix).'%')
            ->orderByDesc('id')
            ->value($column);

        $seq = 1;
        if (is_string($last) && preg_match('/^'.preg_quote($prefix, '/').'(\d+)/', $last, $mm)) {
            $seq = ((int) $mm[1]) + 1;
        }

        do {
            $candidate = $prefix.str_pad((string) $seq, $width, '0', STR_PAD_LEFT).$suffix;
            $seq++;
        } while (DB::table($table)->where($column, $candidate)->exists());

        return $candidate;
    }
}
