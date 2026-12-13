<?php

namespace App\Filament\Resources\Quotations\Pages;

use App\Filament\Resources\Quotations\QuotationActions;
use App\Filament\Resources\Quotations\QuotationResource;
use App\Services\CommercialFlowService;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuotation extends EditRecord
{
    protected static string $resource = QuotationResource::class;

    public function getSubheading(): ?string
    {
        return $this->record->number.' · '.ucfirst($this->record->status);
    }

    protected function getHeaderActions(): array
    {
        return [
            QuotationActions::pdf(),
            ActionGroup::make([
                QuotationActions::send(),
                QuotationActions::convertToSalesOrder(),
                QuotationActions::convertToInvoice(),
                QuotationActions::whatsApp(),
                DeleteAction::make()->visible(fn () => $this->record->status === 'draft'),
            ])->label('More')->button(),
        ];
    }

    protected function afterSave(): void
    {
        app(CommercialFlowService::class)->recalculate($this->record);
    }
}
