<?php

namespace App\Filament\Pages;

use BackedEnum;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Asked before sensitive pages when this session was opened by a trusted device (no password typed yet). */
class ConfirmPasswordPage extends Page implements HasSchemas
{
    use InteractsWithSchemas;
    use WithRateLimiting;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'confirm-password';

    protected static ?string $title = 'Confirm your password';

    protected static string|BackedEnum|null $navigationIcon = null;

    protected string $view = 'filament.pages.confirm-password-page';

    #[Url]
    public string $return = '';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('password')->label(__('Password'))->password()->revealable()->required()->autocomplete('current-password'),
        ]);
    }

    public function confirm(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $e) {
            throw ValidationException::withMessages(['data.password' => __('Too many tries. Wait :s seconds.', ['s' => $e->secondsUntilAvailable])]);
        }

        if (! Hash::check((string) ($this->form->getState()['password'] ?? ''), (string) auth()->user()->getAuthPassword())) {
            throw ValidationException::withMessages(['data.password' => __('That password is not right.')]);
        }

        session()->put('auth.password_confirmed_at', time());
        // Only same-site paths: never redirect to another host.
        $target = str_starts_with($this->return, '/') && ! str_starts_with($this->return, '//') ? $this->return : filament()->getUrl();
        $this->redirect($target);
    }
}
