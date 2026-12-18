<?php

namespace App\Filament\Pages;

use App\Services\BackupManagerService;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Number;
use UnitEnum;

class BackupManagerPage extends Page implements HasTable
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasModuleToggle;
    use InteractsWithTable;

    protected static ?string $moduleKey = 'backup_manager';

    protected static ?string $modulePermission = 'backups.manage';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Backups';

    protected static ?string $title = 'Backup manager';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.backup-manager-page';

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => app(BackupManagerService::class)->listBackups())
            ->columns([
                TextColumn::make('name')->label('File')->fontFamily('mono'),
                TextColumn::make('type')->badge()->color(fn (string $state) => $state === 'Database' ? 'info' : 'gray'),
                TextColumn::make('size')
                    ->formatStateUsing(fn (int $state) => Number::fileSize($state, precision: 1))
                    ->alignEnd()
                    ->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('created_at')
                    ->label('Created')
                    ->formatStateUsing(fn (int $state) => date('d M Y H:i', $state)),
            ])
            ->recordActions([
                Action::make('download')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(function (array $record) {
                        $path = app(BackupManagerService::class)->path($record['name']);
                        if ($path === null) {
                            Notification::make()->title('Backup file no longer exists')->danger()->send();

                            return null;
                        }

                        return response()->download($path);
                    }),
                Action::make('delete')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record) => "Delete {$record['name']}?")
                    ->action(function (array $record) {
                        app(BackupManagerService::class)->delete($record['name']);
                        Notification::make()->title('Backup deleted')->success()->send();
                    }),
            ])
            ->emptyStateHeading(__('No backups yet'))
            ->emptyStateDescription(__('Create a database dump before month-end closing or any bulk import.'))
            ->emptyStateIcon(Heroicon::OutlinedCircleStack)
            ->emptyStateActions([$this->dumpAction()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->dumpAction(),
            Action::make('media')
                ->label('Create media zip')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('gray')
                ->action(fn () => $this->run(fn (BackupManagerService $s) => $s->createMediaArchive(), 'Media archive created')),
        ];
    }

    protected function dumpAction(): Action
    {
        return Action::make('dump')
            ->label('Create DB dump')
            ->icon(Heroicon::OutlinedCircleStack)
            ->action(fn () => $this->run(fn (BackupManagerService $s) => $s->createDatabaseDump(), 'Database dump created'));
    }

    private function run(\Closure $task, string $title): void
    {
        try {
            $path = $task(app(BackupManagerService::class));
            Notification::make()->title($title)->body(basename($path))->success()->send();
        } catch (\Throwable $e) {
            report($e);
            Notification::make()->title('Backup failed')->body($e->getMessage())->danger()->send();
        }
    }
}
