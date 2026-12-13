<?php

namespace App\Filament\Resources\SalesReps\Pages;

use App\Filament\Resources\SalesReps\SalesRepResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSalesRep extends EditRecord
{
    protected static string $resource = SalesRepResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return SalesRepResource::normalizeTiers($data);
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
