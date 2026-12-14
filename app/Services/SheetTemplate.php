<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Support\DocFormat;
use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the first sheet of an .xlsx file into a printable grid (cells, merges, widths, bold/italic,
 * size, colours, fills, borders, alignment) and fills {{placeholders}} at print time.
 * The row that contains {{item.…}} repeats once per invoice line.
 */
class SheetTemplate
{
    public const MAX_ROWS = 80;

    public const MAX_COLS = 16;

    public const PLACEHOLDERS = [
        'number', 'date', 'due_date', 'terms', 'trx_code', 'customer.name', 'customer.address', 'customer.tax_id', 'ship_to.address',
        'subtotal', 'discount', 'discount_percent', 'dpp', 'other_tax_base', 'vat', 'rounding', 'grand_total', 'paid', 'balance', 'terbilang',
        'company.name', 'company.address', 'company.bank_name', 'company.bank_account', 'company.bank_holder', 'notes', 'status_stamp', 'total_qty',
        'item.no', 'item.sku', 'item.description', 'item.dot', 'item.qty', 'item.unit', 'item.price', 'item.discount', 'item.total',
    ];

    /** @return array{cols: list<float>, rows: list<array{h: ?float, cells: list<array<string, mixed>>}>, items_row: ?int, placeholders: list<string>} */
    public static function parse(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This file is not a readable .xlsx workbook.');
        }
        try {
            $sheetPath = self::firstSheetPath($zip);
            $sheet = self::xml($zip, $sheetPath) ?? throw new RuntimeException('The workbook has no sheet.');
            $strings = self::sharedStrings($zip);
            $styles = self::styles($zip);
        } finally {
            $zip->close();
        }

        // Cells by [row][col]
        $grid = [];
        $heights = [];
        $maxRow = 0;
        $maxCol = 0;
        foreach ($sheet->sheetData->row ?? [] as $row) {
            $r = (int) $row['r'];
            if ($r > self::MAX_ROWS) {
                break;
            }
            if (isset($row['ht'])) {
                $heights[$r] = (float) $row['ht'];
            }
            foreach ($row->c as $c) {
                [$col, $rr] = self::ref((string) $c['r']);
                if ($col > self::MAX_COLS) {
                    continue;
                }
                $value = match ((string) $c['t']) {
                    's' => $strings[(int) $c->v] ?? '',
                    'inlineStr' => self::text($c->is),
                    'b' => ((string) $c->v) === '1' ? 'TRUE' : 'FALSE',
                    default => self::plainNumber((string) $c->v),
                };
                $style = $styles[(int) ($c['s'] ?? 0)] ?? [];
                $grid[$rr][$col] = ['v' => $value] + $style;
                if ($value !== '' || ! empty($style['fill']) || ! empty($style['border'])) {
                    $maxRow = max($maxRow, $rr);
                    $maxCol = max($maxCol, $col);
                }
            }
        }

        // Merges
        foreach ($sheet->mergeCells->mergeCell ?? [] as $m) {
            [$a, $b] = array_pad(explode(':', (string) $m['ref']), 2, null);
            if (! $b) {
                continue;
            }
            [$c1, $r1] = self::ref($a);
            [$c2, $r2] = self::ref($b);
            if ($r1 > self::MAX_ROWS || $c1 > self::MAX_COLS) {
                continue;
            }
            $grid[$r1][$c1] ??= ['v' => ''];
            $grid[$r1][$c1]['cs'] = min($c2, self::MAX_COLS) - $c1 + 1;
            $grid[$r1][$c1]['rs'] = min($r2, self::MAX_ROWS) - $r1 + 1;
            for ($r = $r1; $r <= min($r2, self::MAX_ROWS); $r++) {
                for ($c = $c1; $c <= min($c2, self::MAX_COLS); $c++) {
                    if ($r !== $r1 || $c !== $c1) {
                        $grid[$r][$c] = ['skip' => true];
                    }
                }
            }
            $maxRow = max($maxRow, min($r2, self::MAX_ROWS));
            $maxCol = max($maxCol, min($c2, self::MAX_COLS));
        }

        // Column widths (Excel character units, default 8.43)
        $cols = array_fill(1, max(1, $maxCol), 8.43);
        foreach ($sheet->cols->col ?? [] as $col) {
            for ($i = (int) $col['min']; $i <= min((int) $col['max'], $maxCol); $i++) {
                $cols[$i] = (float) $col['width'];
            }
        }

        $rows = [];
        $itemsRow = null;
        $found = [];
        for ($r = 1; $r <= $maxRow; $r++) {
            $cells = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $cell = $grid[$r][$c] ?? ['v' => ''];
                if (isset($cell['v']) && preg_match_all('/\{\{\s*([a-z_.]+)\s*\}\}/', $cell['v'], $m)) {
                    $found = [...$found, ...$m[1]];
                    if ($itemsRow === null && preg_grep('/^item\./', $m[1])) {
                        $itemsRow = $r - 1;
                    }
                }
                $cells[] = $cell;
            }
            $rows[] = ['h' => $heights[$r] ?? null, 'cells' => $cells];
        }

        return ['cols' => array_values($cols), 'rows' => $rows, 'items_row' => $itemsRow, 'placeholders' => array_values(array_unique($found))];
    }

    /** Replace {{placeholders}} with document values. Unknown keys are left visible so mistakes show on the preview. */
    public static function fill(string $text, array $doc, array $settings, ?array $item = null): string
    {
        if (! str_contains($text, '{{')) {
            return $text;
        }
        $company = CompanySetting::current();
        $money = fn ($v) => DocFormat::number($v, $settings);
        $t = $doc['totals'];
        $values = [
            'number' => $doc['number'], 'date' => $doc['date'], 'due_date' => $doc['due_date'], 'terms' => $doc['terms'], 'trx_code' => $doc['trx_code'],
            'customer.name' => $doc['bill_to']['name'], 'customer.address' => $doc['bill_to']['address'], 'customer.tax_id' => $doc['bill_to']['tax_id'],
            'ship_to.address' => $doc['ship_to']['address'],
            'subtotal' => $money($t['subtotal']), 'discount' => $money($t['discount']), 'discount_percent' => $t['discount_percent'],
            'dpp' => $money($t['dpp']), 'other_tax_base' => $money($t['other_tax_base']), 'vat' => $money($t['vat']),
            'rounding' => $money($t['rounding']), 'grand_total' => $money($t['grand_total']), 'paid' => $money($t['paid']), 'balance' => $money($t['balance']),
            'terbilang' => ucfirst(app(TerbilangService::class)->spell((string) $t['grand_total'])),
            'company.name' => $company->name, 'company.address' => $company->address, 'company.bank_name' => $company->bank_name,
            'company.bank_account' => $company->bank_account, 'company.bank_holder' => $company->bank_holder,
            'notes' => $doc['notes'], 'status_stamp' => match ($doc['status']) { 'paid' => 'PAID', 'void' => 'VOID', default => '' },
            'total_qty' => (string) $doc['total_qty'],
        ];
        if ($item) {
            foreach (['no', 'sku', 'description', 'dot', 'qty', 'unit'] as $k) {
                $values["item.$k"] = (string) ($item[$k] ?? '');
            }
            foreach (['price', 'discount', 'total'] as $k) {
                $values["item.$k"] = $money($item[$k] ?? 0);
            }
        }

        return preg_replace_callback('/\{\{\s*([a-z_.]+)\s*\}\}/', fn ($m) => array_key_exists($m[1], $values) ? (string) ($values[$m[1]] ?? '') : $m[0], $text);
    }

    private static function firstSheetPath(ZipArchive $zip): string
    {
        $wb = self::xml($zip, 'xl/workbook.xml');
        $rels = self::xml($zip, 'xl/_rels/workbook.xml.rels');
        if ($wb && $rels) {
            $rid = (string) ($wb->sheets->sheet[0]->attributes('r', true)['id'] ?? '');
            foreach ($rels->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function xml(ZipArchive $zip, string $name): ?SimpleXMLElement
    {
        $raw = $zip->getFromName($name);
        if ($raw === false || strlen($raw) > 20_000_000) {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_use_internal_errors($prev);

        return $xml ?: null;
    }

    /** @return list<string> */
    private static function sharedStrings(ZipArchive $zip): array
    {
        $xml = self::xml($zip, 'xl/sharedStrings.xml');
        $out = [];
        foreach ($xml->si ?? [] as $si) {
            $out[] = self::text($si);
        }

        return $out;
    }

    private static function text(?SimpleXMLElement $node): string
    {
        if (! $node) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $s = '';
        foreach ($node->r ?? [] as $run) {
            $s .= (string) $run->t;
        }

        return $s;
    }

    /** @return list<array<string, mixed>> style per cellXfs index */
    private static function styles(ZipArchive $zip): array
    {
        $xml = self::xml($zip, 'xl/styles.xml');
        if (! $xml) {
            return [];
        }
        $fonts = [];
        foreach ($xml->fonts->font ?? [] as $f) {
            $fonts[] = array_filter([
                'b' => isset($f->b) && (string) ($f->b['val'] ?? '1') !== '0',
                'i' => isset($f->i) && (string) ($f->i['val'] ?? '1') !== '0',
                'u' => isset($f->u),
                'sz' => isset($f->sz) ? (float) $f->sz['val'] : null,
                'color' => self::color($f->color ?? null),
            ]);
        }
        $fills = [];
        foreach ($xml->fills->fill ?? [] as $f) {
            $fills[] = ((string) ($f->patternFill['patternType'] ?? '')) === 'solid' ? self::color($f->patternFill->fgColor ?? null) : null;
        }
        $borders = [];
        foreach ($xml->borders->border ?? [] as $b) {
            $set = [];
            foreach (['top' => 't', 'right' => 'r', 'bottom' => 'b', 'left' => 'l'] as $side => $k) {
                $style = (string) ($b->{$side}['style'] ?? '');
                if ($style !== '') {
                    $set[$k] = in_array($style, ['medium', 'thick', 'double'], true) ? 2 : 1;
                }
            }
            $borders[] = $set;
        }
        $out = [];
        foreach ($xml->cellXfs->xf ?? [] as $xf) {
            $font = $fonts[(int) $xf['fontId']] ?? [];
            $align = (string) ($xf->alignment['horizontal'] ?? '');
            $out[] = array_filter($font + [
                'fill' => $fills[(int) $xf['fillId']] ?? null,
                'border' => $borders[(int) $xf['borderId']] ?? [],
                'align' => in_array($align, ['left', 'center', 'right'], true) ? $align : null,
                'wrap' => (string) ($xf->alignment['wrapText'] ?? '') === '1',
            ]);
        }

        return $out;
    }

    private static function color(?SimpleXMLElement $c): ?string
    {
        $rgb = $c ? (string) ($c['rgb'] ?? '') : '';

        return preg_match('/^[0-9A-F]{8}$/i', $rgb) ? '#'.substr($rgb, 2) : null;
    }

    /** @return array{0: int, 1: int} [column, row], 1-based */
    private static function ref(string $ref): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', strtoupper($ref), $m);
        $col = 0;
        foreach (str_split($m[1] ?? 'A') as $ch) {
            $col = $col * 26 + (ord($ch) - 64);
        }

        return [$col, (int) ($m[2] ?? 1)];
    }

    private static function plainNumber(string $v): string
    {
        return is_numeric($v) && str_contains($v, 'E') ? rtrim(rtrim(sprintf('%.10F', (float) $v), '0'), '.') : $v;
    }
}
