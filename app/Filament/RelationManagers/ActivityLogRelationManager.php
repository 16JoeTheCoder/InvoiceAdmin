<?php

namespace App\Filament\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Activity;

/** Read-only audit timeline for any model using Spatie's LogsActivity. */
class ActivityLogRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Activity';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedClock;

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return method_exists($ownerRecord, 'activities');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('causer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('event')->badge()->color(fn (?string $state) => match ($state) {
                    'created' => 'success',
                    'deleted' => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('description')->wrap(),
                TextColumn::make('causer.name')->label('By')->placeholder(__('System')),
                TextColumn::make('changes')
                    ->label('Changed')
                    ->state(fn (Activity $record) => implode(', ', array_keys((array) ($record->changes()->get('attributes') ?? []))))
                    ->placeholder(__('-'))
                    ->wrap()
                    ->limit(80),
            ])
            ->paginated([10, 25])
            ->emptyStateHeading(__('No activity yet'))
            ->emptyStateDescription(__('Edits, status changes and payments will appear here.'));
    }
}
