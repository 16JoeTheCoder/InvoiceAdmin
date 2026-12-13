<?php

namespace App\Filament\Resources\WithholdingTaxRecords\Pages;

use App\Filament\Resources\WithholdingTaxRecords\WithholdingTaxRecordResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWithholdingTaxRecords extends ManageRecords
{
    protected static string $resource = WithholdingTaxRecordResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Record withholding'),
        ];
    }
}
