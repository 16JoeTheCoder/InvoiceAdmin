<?php

namespace App\Filament\Resources\PriceLists\Pages;

use App\Filament\Resources\PriceLists\PriceListActions;
use App\Filament\Resources\PriceLists\PriceListResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPriceList extends EditRecord
{
    protected static string $resource = PriceListResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PriceListActions::fill()->after(fn () => $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->record]), navigate: true)),
            PriceListActions::pdf(),
            DeleteAction::make(),
        ];
    }
}
