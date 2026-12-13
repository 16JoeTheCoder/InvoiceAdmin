<?php

namespace App\Filament\Resources\SalesReps\Pages;

use App\Filament\Resources\SalesReps\SalesRepResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSalesRep extends CreateRecord
{
    protected static string $resource = SalesRepResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return SalesRepResource::normalizeTiers($data);
    }
}
