<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Exceptions\UnbalancedJournalException;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Services\JournalEngineService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateJournalEntry extends CreateRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected static ?string $title = 'Adjusting journal';

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(JournalEngineService::class)->postManual($data['description'], $data['entry_date'], array_values($data['lines'] ?? []));
        } catch (UnbalancedJournalException $e) {
            throw ValidationException::withMessages(['data.lines' => $e->getMessage()]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
