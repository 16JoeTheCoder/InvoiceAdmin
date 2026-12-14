<?php

namespace App\Filament\Resources\DocumentTemplates\Pages;

use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Services\DocumentTemplateLibrary;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditDocumentTemplate extends EditRecord
{
    protected static string $resource = DocumentTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Preview PDF')->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn () => route('kairos.templates.preview', $this->record))->openUrlInNewTab(),
            DocumentTemplateResource::makeDefaultAction(),
            DeleteAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        if ($this->record->is_default) {
            app(DocumentTemplateLibrary::class)->makeDefault($this->record);
        }
    }
}
