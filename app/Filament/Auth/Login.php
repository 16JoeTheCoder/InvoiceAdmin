<?php

namespace App\Filament\Auth;

use App\Support\TrustedDevices;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/** Filament sign-in plus "Trust this device", applied only after password AND authenticator code both pass. */
class Login extends BaseLogin
{
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getRememberFormComponent(),
            Checkbox::make('trust_device')
                ->label(__('Trust this device'))
                ->helperText(__('Opens straight to the dashboard here for 90 days. Only for a private computer, like the office PC at home.'))
                ->live(),
            TextInput::make('device_name')
                ->label(__('Device name'))
                ->placeholder(fn () => TrustedDevices::guessName(request()))
                ->maxLength(60)
                ->visible(fn (Get $get): bool => (bool) $get('trust_device')),
        ]);
    }

    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();
        $user = Filament::auth()->user();

        if ($response && $user && ($this->data['trust_device'] ?? false)) {
            if (! $user->can('settings.view')) {
                Notification::make()->title(__('Your role does not allow trusted devices.'))->warning()->send();
            } elseif (filled($user->app_authentication_secret)) {
                TrustedDevices::trust($user, (string) ($this->data['device_name'] ?? ''), request());
            } else {
                Notification::make()->title(__('Set up two-factor sign-in first, then trust this device from Trusted devices.'))->warning()->send();
            }
        }

        return $response;
    }
}
