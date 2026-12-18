<?php

namespace App\Filament\Resources\DocumentTemplates\Pages;

use App\Filament\Resources\DocumentTemplates\DocumentTemplateResource;
use App\Models\DocumentTemplate;
use App\Services\DocumentTemplateLibrary;
use App\Services\SheetTemplate;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ListDocumentTemplates extends ListRecords
{
    protected static string $resource = DocumentTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('library')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('settings.manage'))->label('Add ready-made')->icon(Heroicon::OutlinedSparkles)->color('gray')
                ->schema([
                    Select::make('preset')->label('Template')->required()->native(false)
                        ->options(collect(DocumentTemplateLibrary::presets())->map(fn ($p) => $p['name'])->all()),
                ])
                ->action(function (array $data) {
                    $preset = DocumentTemplateLibrary::presets()[$data['preset']];
                    $t = DocumentTemplate::query()->create([
                        'name' => $preset['name'], 'type' => $preset['type'], 'source' => 'builder',
                        'blocks_json' => $preset['blocks'], 'settings_json' => $preset['settings'] + ['preset' => $data['preset']],
                    ]);
                    $this->redirect(DocumentTemplateResource::getUrl('edit', ['record' => $t]), navigate: true);
                }),
            Action::make('importXlsx')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('settings.manage'))->label('Import from Excel')->icon(Heroicon::OutlinedTableCells)->color('gray')
                ->modalDescription(__('Upload an .xlsx invoice design. Write {{number}}, {{date}}, {{customer.name}}, {{grand_total}} and so on in the cells; the row with {{item.description}} repeats for every line. From Google Sheets: File → Download → Microsoft Excel.'))
                ->schema([
                    TextInput::make('name')->required()->maxLength(100),
                    Select::make('type')->options(['invoice' => 'Invoice', 'surat_jalan' => 'Surat jalan'])->default('invoice')->required()->native(false),
                    FileUpload::make('file')->label('.xlsx file')->required()->disk('local')->directory('template-imports')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->maxSize(5120),
                ])
                ->action(function (array $data) {
                    $path = Storage::disk('local')->path($data['file']);
                    try {
                        $sheet = SheetTemplate::parse($path);
                    } catch (Throwable $e) {
                        Notification::make()->title('Could not read that file')->body($e->getMessage())->danger()->send();

                        return;
                    } finally {
                        Storage::disk('local')->delete($data['file']);
                    }
                    $t = DocumentTemplate::query()->create([
                        'name' => $data['name'], 'type' => $data['type'], 'source' => 'xlsx', 'sheet_json' => $sheet,
                        'settings_json' => ['number_format' => 'comma', 'font_size' => 9, 'copy_label' => 'COPY', 'two_up' => $data['type'] === 'surat_jalan'],
                    ]);
                    $found = count($sheet['placeholders']);
                    Notification::make()->title('Template imported')
                        ->body($found ? "Found {$found} placeholders".($sheet['items_row'] !== null ? ' and the item row.' : '. No {{item.…}} row, so lines will not print.') : 'No {{placeholders}} found yet. Add them in Excel and import again.')
                        ->{$found && $sheet['items_row'] !== null ? 'success' : 'warning'}()->persistent()->send();
                    $this->redirect(DocumentTemplateResource::getUrl('edit', ['record' => $t]), navigate: true);
                }),
            CreateAction::make()->label('Build new'),
        ];
    }
}
