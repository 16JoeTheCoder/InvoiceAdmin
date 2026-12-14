<?php

namespace App\Support\Palette;

use App\Support\MoneyMath;
use Brick\Math\RoundingMode;

/**
 * Turns what someone types into Ctrl+K into a structured intent. Pure: no database.
 * Understands English and Indonesian, Rupiah shorthand (5,9jt, 12rb, Rp 5.895.000), quantities (2x, 4 pcs)
 * and tire sizes (205/55R16).
 */
final class CommandParser
{
    /** entity => words that name it (lowercase, EN + ID) */
    public const ENTITIES = [
        'invoice' => ['invoice', 'invoices', 'inv', 'faktur', 'tagihan', 'nota'],
        'customer' => ['customer', 'customers', 'cust', 'pelanggan', 'konsumen', 'dealer'],
        'product' => ['product', 'products', 'produk', 'sku', 'ban', 'tire', 'tyre', 'barang'],
        'supplier' => ['supplier', 'suppliers', 'pemasok', 'vendor'],
        'purchase_order' => ['po', 'purchase', 'pembelian'],
        'quotation' => ['quotation', 'quote', 'penawaran'],
        'payment' => ['payment', 'payments', 'pembayaran', 'bayar'],
        'expense' => ['expense', 'expenses', 'biaya', 'pengeluaran'],
    ];

    private const CREATE_WORDS = ['new', 'create', 'add', 'make', 'buat', 'bikin', 'tambah', 'baru'];

    private const FILLER = ['for', 'to', 'untuk', 'ke', 'with', 'dengan', 'a', 'an', 'the', 'of', 'at', 'final', 'price', 'harga', 'total', 'akhir', 'qty', 'jumlah', 'pcs', 'unit', 'units', 'buah', 'x'];

    /**
     * @return array{
     *     raw: string, create: bool, entity: ?string, amount: ?string, qty: ?int, size: ?string,
     *     status: ?string, theme: ?string, locale: ?string, mode: ?string, terms: string
     * }
     */
    public static function parse(string $input): array
    {
        $raw = trim(preg_replace('/\s+/u', ' ', $input) ?? '');
        $text = mb_strtolower($raw);

        $size = null;
        if (preg_match('/\b(\d{3})\s*\/\s*(\d{2})\s*z?r\s*(\d{2})\b/i', $text, $m)) {
            $size = "{$m[1]}/{$m[2]}R{$m[3]}";
            $text = str_replace($m[0], ' ', $text);
        }

        $qty = null;
        if (preg_match('/(?:\b(\d{1,4})\s*(?:x|pcs|pc|unit|units|buah|biji)\b)|(?:\bx\s*(\d{1,4})\b)|(?:\b(?:qty|jumlah)\s*(\d{1,4})\b)/u', $text, $m)) {
            $qty = (int) ($m[1] ?: ($m[2] ?? '') ?: ($m[3] ?? ''));
            $text = str_replace($m[0], ' ', $text);
        }

        [$amount, $text] = self::extractAmount($text);

        $status = null;
        foreach (['overdue' => ['overdue', 'late', 'jatuh tempo', 'telat', 'terlambat'], 'unpaid' => ['unpaid', 'open', 'belum bayar', 'belum lunas', 'outstanding'], 'draft' => ['draft', 'draf']] as $key => $words) {
            foreach ($words as $w) {
                if (preg_match('/\b'.preg_quote($w, '/').'\b/u', $text)) {
                    $status ??= $key;
                    $text = preg_replace('/\b'.preg_quote($w, '/').'\b/u', ' ', $text) ?? $text;
                }
            }
        }

        $theme = null;
        if (preg_match('/\b(?:theme|tema)\s+(steel|ledger|harbour|harbor|asphalt|mono|custom)\b/u', $text, $m)) {
            $theme = $m[1] === 'harbor' ? 'harbour' : $m[1];
        }
        $locale = match (true) {
            (bool) preg_match('/\b(bahasa( indonesia)?|indonesian|indonesia)\b/u', $text) => 'id',
            (bool) preg_match('/\b(english|inggris)\b/u', $text) => 'en',
            default => null,
        };
        $mode = match (true) {
            (bool) preg_match('/\b(dark|gelap)( mode)?\b/u', $text) => 'dark',
            (bool) preg_match('/\b(light|terang)( mode)?\b/u', $text) => 'light',
            default => null,
        };

        $words = preg_split('/[\s,;]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $create = false;
        $entity = null;
        $rest = [];
        foreach ($words as $w) {
            if (in_array($w, self::CREATE_WORDS, true)) {
                $create = true;

                continue;
            }
            $hit = self::entityFor($w);
            if ($hit !== null && $entity === null) {
                $entity = $hit;

                continue;
            }
            if ($hit === 'purchase_order' || in_array($w, ['order', 'pesanan'], true) && $entity === 'purchase_order') {
                continue;
            }
            if (in_array($w, self::FILLER, true)) {
                continue;
            }
            $rest[] = $w;
        }

        return [
            'raw' => $raw,
            'create' => $create,
            'entity' => $entity,
            'amount' => $amount,
            'qty' => $qty ?: null,
            'size' => $size,
            'status' => $status,
            'theme' => $theme,
            'locale' => $theme === null && $mode === null && count($rest) <= 2 ? $locale : null,
            'mode' => $mode,
            'terms' => trim(implode(' ', $rest)),
        ];
    }

    public static function entityFor(string $word): ?string
    {
        foreach (self::ENTITIES as $entity => $words) {
            if (in_array($word, $words, true)) {
                return $entity;
            }
        }

        return null;
    }

    /**
     * Finds one Rupiah amount and returns it as a plain decimal string (no separators), plus the text without it.
     * Indonesian dots are thousands separators; a comma is the decimal mark. "5,9jt" = 5,900,000.
     *
     * @return array{0: ?string, 1: string}
     */
    public static function extractAmount(string $text): array
    {
        $pattern = '/(?:rp\.?\s*)?(\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d+)?)\s*(jt|juta|m|mio|million|rb|ribu|k|thousand|miliar|milyar|b|billion)?\b/u';
        if (! preg_match_all($pattern, $text, $all, PREG_SET_ORDER)) {
            return [null, $text];
        }
        foreach ($all as $m) {
            $hasRp = str_starts_with(ltrim($m[0]), 'rp');
            $unit = $m[2] ?? '';
            $number = $m[1];
            $grouped = (bool) preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $number);
            if (! $hasRp && $unit === '' && ! $grouped && strlen(preg_replace('/\D/', '', $number) ?? '') < 5) {
                continue; // plain small numbers are quantities or document numbers, not money
            }
            $plain = $grouped ? str_replace(['.', ','], ['', '.'], $number) : str_replace(',', '.', $number);
            $multiplier = match ($unit) {
                'jt', 'juta', 'm', 'mio', 'million' => '1000000',
                'rb', 'ribu', 'k', 'thousand' => '1000',
                'miliar', 'milyar', 'b', 'billion' => '1000000000',
                default => '1',
            };
            $value = (string) MoneyMath::of($plain)->multipliedBy($multiplier)->toScale(2, RoundingMode::HalfUp);
            $value = str_ends_with($value, '.00') ? substr($value, 0, -3) : $value;

            return [$value, str_replace($m[0], ' ', $text)];
        }

        return [null, $text];
    }
}
