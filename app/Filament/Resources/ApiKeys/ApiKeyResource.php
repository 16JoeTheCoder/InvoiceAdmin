<?php

namespace App\Filament\Resources\ApiKeys;

use App\Filament\Resources\ApiKeys\Pages\ListApiKeys;
use App\Models\ApiKey;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ApiKeyResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;
    use HasModuleToggle;

    protected static ?string $moduleKey = 'api_access';

    protected static ?string $model = ApiKey::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'API keys';

    protected static ?string $modelLabel = 'API key';

    protected static ?int $navigationSort = 40;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(),
                TextColumn::make('prefix')->label('Key starts with')->fontFamily('mono')->copyable(),
                TextColumn::make('scopes_json')->label('Can read')->badge()
                    ->formatStateUsing(fn (string $state) => __(ApiKey::SCOPES[$state] ?? $state)),
                TextColumn::make('last_used_at')->label('Last used')->since()->placeholder(__('Never')),
                TextColumn::make('use_count')->label('Calls')->numeric()->alignEnd(),
                TextColumn::make('expires_at')->label('Expires')->date('d M Y')->placeholder(__('No expiry')),
                TextColumn::make('status')->badge()
                    ->state(fn (ApiKey $r) => $r->revoked_at ? __('Revoked') : ($r->isActive() ? __('Active') : __('Expired')))
                    ->color(fn (ApiKey $r) => $r->isActive() ? 'success' : 'gray'),
            ])
            ->recordActions([
                Action::make('revoke')->label('Revoke')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (ApiKey $r) => $r->revoked_at === null && static::canDelete($r))
                    ->requiresConfirmation()
                    ->modalDescription(__('Anything using this key stops working at once. This cannot be undone.'))
                    ->action(function (ApiKey $r): void {
                        $r->update(['revoked_at' => now()]);
                        activity('api')->performedOn($r)->log('API key revoked');
                    }),
                DeleteAction::make()->visible(fn (ApiKey $r) => $r->revoked_at !== null),
            ])
            ->emptyStateIcon(Heroicon::OutlinedKey)
            ->emptyStateHeading(__('No API keys yet'))
            ->emptyStateDescription(__('Make a read-only key to connect an AI assistant over MCP, a spreadsheet or another app.'));
    }

    public static function getPages(): array
    {
        return ['index' => ListApiKeys::route('/')];
    }
}
