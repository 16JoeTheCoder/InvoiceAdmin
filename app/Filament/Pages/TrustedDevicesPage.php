<?php

namespace App\Filament\Pages;

use App\Models\TrustedDevice;
use App\Support\NavGroup;
use App\Support\TrustedDevices;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use UnitEnum;

/** Each user's own trusted browsers. Opening this page from a trusted sign-in asks for the password first. */
class TrustedDevicesPage extends Page implements HasTable
{
    use \App\Filament\Concerns\TranslatesPageLabels;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Trusted devices';

    protected static ?string $title = 'Trusted devices';

    protected static ?string $slug = 'settings/trusted-devices';

    protected static ?int $navigationSort = 35;

    protected string $view = 'filament.pages.trusted-devices-page';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('settings.view');
    }

    public function table(Table $table): Table
    {
        $currentId = TrustedDevices::current(request())?->getKey();

        return $table
            ->query(TrustedDevice::query()->where('user_id', auth()->id())->latest('last_used_at'))
            ->columns([
                TextColumn::make('name')->label('Device')->weight('medium')
                    ->description(fn (TrustedDevice $d) => $d->getKey() === $currentId ? __('This device') : null),
                TextColumn::make('last_used_at')->label('Last used')->since()->dateTimeTooltip(),
                TextColumn::make('last_ip')->label('Last IP')->fontFamily('mono')->placeholder('—'),
                TextColumn::make('expires_at')->label('Trusted until')->date('d M Y'),
            ])
            ->recordActions([
                Action::make('remove')->label('Remove')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (TrustedDevice $record) => $record->delete()),
            ])
            ->emptyStateHeading(__('No trusted devices'))
            ->emptyStateDescription(__('Tick "Trust this device" when you sign in, or use the button above on this computer.'))
            ->paginated(false);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('trust')->label('Trust this device')->icon(Heroicon::OutlinedShieldCheck)
                ->visible(fn () => filled(auth()->user()?->app_authentication_secret))
                ->schema([
                    TextInput::make('name')->label('Device name')->default(fn () => TrustedDevices::guessName(request()))->required()->maxLength(60),
                ])
                ->action(function (array $data) {
                    TrustedDevices::trust(auth()->user(), $data['name'], request());
                    Notification::make()->title(__('This device is trusted for 90 days'))->success()->send();
                }),
            Action::make('removeAll')->label('Remove all')->color('danger')->icon(Heroicon::OutlinedNoSymbol)
                ->requiresConfirmation()
                ->modalDescription(__('Every device will need the password and authenticator code again.'))
                ->action(function () {
                    TrustedDevices::revokeAll(auth()->user());
                    Notification::make()->title(__('All trusted devices removed'))->success()->send();
                }),
        ];
    }
}
