<?php

namespace App\Filament\Resources\Quotations\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;

class QuotationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components(SalesDocumentBuilder::components([
            DatePicker::make('issue_date')->label('Quotation date')->default(now())->required(),
            DatePicker::make('valid_until')->label('Valid until')->default(now()->addDays(14))->afterOrEqual('issue_date'),
        ]));
    }
}
