<?php

namespace App\Filament\Resources\InputVatRecords\Pages;

use App\Filament\Resources\InputVatRecords\InputVatRecordResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageInputVatRecords extends ManageRecords
{
    protected static string $resource = InputVatRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Record input VAT'),
        ];
    }
}
