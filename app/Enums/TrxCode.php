<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** DJP Coretax transaction codes (PMK 131/2024). */
enum TrxCode: string implements HasLabel
{
    case Standard = '04'; // non-luxury goods: DPP Nilai Lain = 11/12 x DPP, PPN 12% (effective 11%)
    case Full = '01';     // luxury / full base: PPN 12% x DPP
    case Exempt = '08';   // exempt / not collected

    public function getLabel(): string
    {
        return match ($this) {
            self::Standard => '04 · DPP Nilai Lain (11/12)',
            self::Full => '01 · Full base',
            self::Exempt => '08 · Exempt',
        };
    }
}
