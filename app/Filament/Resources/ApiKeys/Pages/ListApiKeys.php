<?php

namespace App\Filament\Resources\ApiKeys\Pages;

use App\Filament\Resources\ApiKeys\ApiKeyResource;
use App\Models\ApiKey;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class ListApiKeys extends ListRecords
{
    protected static string $resource = ApiKeyResource::class;

    public ?string $newToken = null;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newKey')->label('New API key')->icon(Heroicon::OutlinedPlus)
                ->visible(fn () => ApiKeyResource::canCreate())
                ->schema([
                    TextInput::make('name')->label('What is it for?')->placeholder(__('e.g. Claude assistant, Google Sheets'))->required()->maxLength(80),
                    CheckboxList::make('scopes')->label('Can read')->required()
                        ->options(collect(ApiKey::SCOPES)->map(fn ($l) => __($l))->all())
                        ->default(array_keys(ApiKey::SCOPES)),
                    DatePicker::make('expires_at')->label('Expires')->minDate(now()->addDay())->helperText(__('Leave empty for no expiry. You can revoke a key at any time.')),
                ])
                ->action(function (array $data): void {
                    [$key, $token] = ApiKey::issue($data['name'], $data['scopes'], filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->endOfDay() : null, auth()->id());
                    activity('api')->performedOn($key)->withProperties(['scopes' => $key->scopes_json])->log('API key created');

                    Notification::make()
                        ->title(__('Copy this key now. It will not be shown again.'))
                        ->body(new HtmlString('<code class="kairos-token">'.e($token).'</code><br>'.e(__('REST: :url', ['url' => url('/api/v1/summary')])).'<br>'.e(__('MCP: :url', ['url' => url('/api/v1/mcp')]))))
                        ->success()
                        ->persistent()
                        ->send();
                }),
        ];
    }
}
