<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum LandedCostType: string implements HasLabel
{
    case Freight = 'freight';
    case CustomsDuty = 'customs_duty';
    case PortTrucking = 'port_trucking';
    case Pph22Import = 'pph22_import';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Freight => 'Freight',
            self::CustomsDuty => 'Customs duty (Bea Masuk)',
            self::PortTrucking => 'Port & trucking',
            self::Pph22Import => 'PPh 22 import',
            self::Other => 'Other',
        };
    }
}
