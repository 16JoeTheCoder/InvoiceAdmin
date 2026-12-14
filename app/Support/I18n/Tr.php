<?php

namespace App\Support\I18n;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Interface translation helper. Strings are English keys looked up in lang/<locale>.json.
 * A string with no entry stays English, so a missing translation can never break a screen.
 */
final class Tr
{
    public static function str(string|Htmlable|null $value): string|Htmlable|null
    {
        if (! is_string($value) || $value === '' || app()->getLocale() === 'en') {
            return $value;
        }

        return __($value);
    }
}
