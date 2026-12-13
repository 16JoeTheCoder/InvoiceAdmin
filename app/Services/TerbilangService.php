<?php

namespace App\Services;

use App\Support\MoneyMath;

/** Indonesian amount-in-words for Kwitansi / invoice "Terbilang" lines. */
class TerbilangService
{
    private const UNITS = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

    private const SCALES = ['', 'ribu', 'juta', 'miliar', 'triliun', 'kuadriliun'];

    public function spell(string $amount): string
    {
        $value = MoneyMath::round($amount);
        $negative = str_starts_with($value, '-');
        [$int, $frac] = explode('.', ltrim($value, '-'));

        $words = $this->integer($int).' rupiah';
        if ((int) $frac > 0) {
            $words .= ' '.$this->below1000((int) $frac).' sen';
        }

        return ($negative ? 'minus ' : '').$words;
    }

    private function integer(string $digits): string
    {
        $digits = ltrim($digits, '0');
        if ($digits === '') {
            return 'nol';
        }

        $groups = array_reverse(str_split(strrev($digits), 3));
        $count = count($groups);
        $parts = [];
        foreach ($groups as $i => $reversed) {
            $n = (int) strrev($reversed);
            $scale = $count - 1 - $i;
            if ($n === 0) {
                continue;
            }
            if ($n === 1 && $scale === 1) {
                $parts[] = 'seribu';

                continue;
            }
            $parts[] = trim($this->below1000($n).' '.self::SCALES[$scale]);
        }

        return implode(' ', $parts);
    }

    private function below1000(int $n): string
    {
        if ($n < 12) {
            return self::UNITS[$n];
        }
        if ($n < 20) {
            return self::UNITS[$n - 10].' belas';
        }
        if ($n < 100) {
            return trim(self::UNITS[intdiv($n, 10)].' puluh '.self::UNITS[$n % 10]);
        }
        $hundreds = intdiv($n, 100) === 1 ? 'seratus' : self::UNITS[intdiv($n, 100)].' ratus';

        return trim($hundreds.' '.$this->below1000($n % 100));
    }
}
