<?php

namespace App\Filament\Resources\SalesOrders\Schemas;

use App\Filament\Resources\Quotations\Schemas\SalesDocumentBuilder;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;

class SalesOrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components(SalesDocumentBuilder::components([
            DatePicker::make('order_date')->label('Order date')->default(now())->required(),
        ]));
    }
}
