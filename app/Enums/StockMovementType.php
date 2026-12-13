<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StockMovementType: string implements HasColor, HasLabel
{
    case PoReceive = 'po_receive';
    case InvoiceDeduct = 'invoice_deduct';
    case ReturnIn = 'return_in';
    case Adjustment = 'adjustment';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';

    public function getLabel(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PoReceive, self::ReturnIn, self::TransferIn => 'success',
            self::InvoiceDeduct, self::TransferOut => 'danger',
            self::Adjustment => 'warning',
        };
    }
}
