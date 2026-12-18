<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\NavGroup;
use App\Support\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** ERP users. Only people listed here (and active) can sign in, by password or with Google. */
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
                ->dehydrateStateUsing(fn (string $state) => Str::lower(trim($state))),
            Select::make('role')->label('Role')->options(fn () => self::roleOptions())
                ->required()->default(Permissions::STAFF)
                ->afterStateHydrated(fn (Select $component, ?User $record) => $component->state($record?->roles->first()?->name ?? Permissions::STAFF))
                ->disabled(fn (?User $record) => (bool) $record?->is(auth()->user())),
            Toggle::make('active')->default(true)
                ->helperText(__('Off removes their access at once.'))
                ->disabled(fn (?User $record) => (bool) ($record?->is(auth()->user()) || $record?->isLastSuperAdmin())),
            TextInput::make('password')->password()->revealable()->minLength(12)->maxLength(190)
                ->required(fn (?User $record) => $record === null)
                ->helperText(fn (?User $record) => $record ? __('Leave empty to keep the current password.') : null)
                ->dehydrated(fn (?string $state) => filled($state)),
            TextEntry::make('google_status')->label('Google account')
                ->state(fn (?User $record) => filled($record?->google_id) ? __('Linked') : __('Not linked'))
                ->badge()->color(fn (?User $record) => filled($record?->google_id) ? 'success' : 'gray')
                ->visible(fn (?User $record) => $record !== null),
            Actions::make([
                Action::make('disconnectGoogle')->label('Disconnect Google')->color('danger')->icon(Heroicon::OutlinedLinkSlash)
                    ->requiresConfirmation()
                    ->modalDescription(__('They can link it again by signing in with Google using this email.'))
                    ->action(function (User $record): void {
                        abort_unless(self::canEdit($record), 403);
                        $record->disconnectGoogle();
                        Notification::make()->success()->title(__('Google account disconnected'))->send();
                    }),
            ])->visible(fn (?User $record) => filled($record?->google_id)),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->with('roles'))
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(),
                TextColumn::make('email')->searchable()->copyable(),
                TextColumn::make('roles.name')->label('Role')->badge(),
                TextColumn::make('google')->label('Google')->badge()
                    ->state(fn (User $record) => filled($record->google_id) ? __('Linked') : __('Not linked'))
                    ->color(fn (User $record) => filled($record->google_id) ? 'success' : 'gray'),
                IconColumn::make('active')->boolean(),
                TextColumn::make('created_at')->label('Added')->date('d M Y'),
            ])
            ->recordActions([
                EditAction::make()->using(fn (User $record, array $data) => self::save($record, $data)),
                Action::make('deactivate')->label('Deactivate')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                    ->authorize(fn (User $record): bool => self::canEdit($record))
                    ->visible(fn (User $record) => $record->active && ! $record->is(auth()->user()) && ! $record->isLastSuperAdmin())
                    ->requiresConfirmation()
                    ->modalDescription(__('They lose access at once.'))
                    ->action(fn (User $record) => $record->update(['active' => false])),
                DeleteAction::make(),
            ]);
    }

    /** @return array<string, string> Only a Super Admin can hand out the Super Admin role. */
    public static function roleOptions(): array
    {
        return Role::query()->orderBy('id')->pluck('name', 'name')
            ->when(! auth()->user()?->hasRole(Permissions::SUPER_ADMIN), fn ($roles) => $roles->forget(Permissions::SUPER_ADMIN))
            ->all();
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record) && self::mayTouch($record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return ! $record->is(auth()->user()) && ! $record->isLastSuperAdmin() && self::mayTouch($record)
            ? parent::getDeleteAuthorizationResponse($record)
            : Response::deny();
    }

    /** Super Admin accounts are managed by Super Admins only, whatever the matrix says. */
    private static function mayTouch(User $record): bool
    {
        return ! $record->hasRole(Permissions::SUPER_ADMIN) || (bool) auth()->user()?->hasRole(Permissions::SUPER_ADMIN);
    }

    /** Create or update a user and their single role. */
    public static function save(?User $user, array $data): User
    {
        $actor = auth()->user();
        $role = $data['role'] ?? null;
        unset($data['role']);
        abort_if($role === Permissions::SUPER_ADMIN && ! $actor?->hasRole(Permissions::SUPER_ADMIN), 403);
        abort_if($user && ! self::mayTouch($user), 403);
        if ($user?->is($actor)) {
            $role = null; // nobody changes their own role
            unset($data['active']);
        }
        if ($role && $role !== Permissions::SUPER_ADMIN && $user?->isLastSuperAdmin()) {
            throw ValidationException::withMessages(['role' => __('This is the last Super Admin. Make someone else Super Admin first.')]);
        }

        $user ??= new User;
        $user->fill($data)->save();
        if ($role) {
            $user->syncRoles([Role::findByName($role, 'web')]);
        }

        return $user;
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
