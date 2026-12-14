<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Number formatting for printed documents, driven by template settings (not by the interface language). */
final class DocFormat
{
    /** @param array<string, mixed> $settings */
    public static function number(string|int|null $value, array $settings, ?bool $decimals = null): string
    {
        $comma = ($settings['number_format'] ?? 'dot') === 'comma';
        $decimals ??= (bool) ($settings['decimals'] ?? false);
        $v = BigDecimal::of((string) ($value ?? '0'))->toScale(2, RoundingMode::HalfUp);
        // Whole rupiah unless the template asks for cents.
        $places = $decimals ? 2 : 0;
        $f = (float) (string) $v;

        return $comma
            ? number_format($f, $places, '.', ',')
            : number_format($f, $places, ',', '.');
    }

    /** "Rp 5,895,000" or, accounting style, a pair [symbol, number] for two cells. */
    public static function money(string|int|null $value, array $settings): string
    {
        $n = self::number($value, $settings);

        return str_starts_with($n, '-') ? '-Rp '.ltrim($n, '-') : 'Rp '.$n;
    }

    public static function accounting(array $settings): bool
    {
        return ($settings['currency_style'] ?? 'plain') === 'accounting';
    }
}
