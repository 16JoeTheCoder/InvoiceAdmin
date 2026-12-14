<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\NavGroup;
use BackedEnum;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

/** ERP users. Active users' emails are also the Cloudflare Access (Google sign-in) allow list. */
class UserResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $modelLabel = 'user';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120),
            TextInput::make('email')->email()->required()->maxLength(190)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (string $state) => Str::lower(trim($state)))
                ->helperText(__('They sign in with Google using this email.')),
            Select::make('role')->label('Role')->options(array_combine(RoleSeeder::ROLES, RoleSeeder::ROLES))
                ->required()->default('Sales')
                ->afterStateHydrated(fn (Select $c, ?User $record) => $c->state($record?->roles->first()?->name ?? 'Sales'))
                ->disabled(fn (?User $record) => $record?->is(auth()->user())),
            Toggle::make('active')->default(true)
                ->helperText(__('Off removes their access at once, here and at the Google sign-in.'))
                ->disabled(fn (?User $record) => $record?->is(auth()->user())),
            TextInput::make('password')->password()->revealable()->minLength(12)->maxLength(190)
                ->label('Password (optional)')
                ->helperText(__('Only for signing in without Google. Leave empty to keep it as it is.'))
                ->dehydrated(fn (?string $state) => filled($state)),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('roles.name')->label('Role')->badge(),
                IconColumn::make('active')->boolean(),
                TextColumn::make('created_at')->label('Added')->date('d M Y'),
            ])
            ->recordActions([
                EditAction::make()->using(fn (User $record, array $data) => self::save($record, $data))
                    ->after(fn ($livewire) => $livewire->warnIfSyncFailed()),
                Action::make('deactivate')->label('Deactivate')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->visible(fn (User $r) => $r->active && ! $r->is(auth()->user()))
                    ->requiresConfirmation()
                    ->modalDescription(__('They lose access at once, here and at the Google sign-in.'))
                    ->action(fn (User $r) => $r->update(['active' => false]))
                    ->after(fn ($livewire) => $livewire->warnIfSyncFailed()),
                DeleteAction::make()->visible(fn (User $r) => ! $r->is(auth()->user()))
                    ->after(fn ($livewire) => $livewire->warnIfSyncFailed()),
            ]);
    }

    /** Create or update a user and their single role. */
    public static function save(?User $user, array $data): User
    {
        $role = $data['role'] ?? null;
        unset($data['role']);
        if (! $user && blank($data['password'] ?? null)) {
            $data['password'] = Str::random(64); // Google-only user: an unusable random password
        }
        $user ??= new User;
        $user->fill($data)->save();
        if ($role && ! $user->is(auth()->user())) {
            $user->syncRoles([\Spatie\Permission\Models\Role::findOrCreate($role, 'web')]);
        }

        return $user;
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
