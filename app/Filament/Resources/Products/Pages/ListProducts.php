<?php

namespace App\Filament\Resources\Products\Pages;

use App\Filament\Resources\Products\ProductResource;
use App\Services\CatalogSpreadsheetService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')
                ->authorize(fn (): bool => (bool) (auth()->user()?->can('products.create') && auth()->user()?->can('products.edit') && auth()->user()?->can('stock.edit')))
                ->label('Import')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->modalDescription('Columns: '.implode(', ', CatalogSpreadsheetService::COLUMNS).'. Rows upsert by SKU; qty sets the warehouse stock through an adjustment movement.')
                ->schema([
                    FileUpload::make('file')
                        ->label('CSV or XLSX file')
                        ->disk('local')
                        ->directory('catalog-imports')
                        ->storeFileNamesIn('file_name')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->required(),
                ])
                ->action(function (array $data) {
                    $disk = Storage::disk('local');
                    $format = Str::lower(pathinfo((string) ($data['file_name'] ?? $data['file']), PATHINFO_EXTENSION)) === 'csv' ? 'csv' : 'xlsx';
                    try {
                        $summary = app(CatalogSpreadsheetService::class)->import($disk->path($data['file']), $format);
                    } finally {
                        $disk->delete($data['file']);
                    }

                    $body = "{$summary['created']} created, {$summary['updated']} updated, {$summary['adjusted']} stock adjustments.";
                    if ($summary['errors'] !== []) {
                        $body .= ' Skipped: '.implode(' ', array_slice($summary['errors'], 0, 5));
                    }
                    Notification::make()
                        ->title($summary['errors'] === [] ? 'Catalog imported' : 'Catalog imported with skipped rows')
                        ->body($body)
                        ->status($summary['errors'] === [] ? 'success' : 'warning')
                        ->persistent($summary['errors'] !== [])
                        ->send();
                }),
            Action::make('export')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('products.export'))
                ->label('Export')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->schema([
                    Radio::make('format')->options(['xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV'])->default('xlsx')->inline()->required(),
                ])
                ->action(function (array $data) {
                    $path = app(CatalogSpreadsheetService::class)->export($data['format']);

                    return response()->download($path, 'kairos-catalog-'.now()->format('Y-m-d').'.'.$data['format'])->deleteFileAfterSend();
                }),
            CreateAction::make(),
        ];
    }
}
