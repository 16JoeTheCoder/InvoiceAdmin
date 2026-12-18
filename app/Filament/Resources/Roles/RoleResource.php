<?php

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Models\User;
use App\Support\NavGroup;
use App\Support\Permissions;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** The roles matrix. Super Admin only, whatever any toggle says. */
class RoleResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Role::class;

    protected static ?string $slug = 'roles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Roles & Permissions';

    protected static ?string $modelLabel = 'role';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 31;

    private static function isSuperAdmin(): bool
    {
        return (bool) auth()->user()?->hasRole(Permissions::SUPER_ADMIN);
    }

    public static function canAccess(): bool
    {
        return self::isSuperAdmin();
    }

    public static function canViewAny(): bool
    {
        return self::isSuperAdmin();
    }

    public static function canCreate(): bool
    {
        return self::isSuperAdmin();
    }

    public static function canEdit(Model $record): bool
    {
        return self::isSuperAdmin();
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return self::isSuperAdmin() && ! in_array($record->name, Permissions::BUILT_IN, true) && self::userCount($record) === 0
            ? Response::allow()
            : Response::deny();
    }

    public static function userCount(Role $role): int
    {
        return User::query()->whereHas('roles', fn ($q) => $q->whereKey($role->getKey()))->count();
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Role $record): bool => $record?->name === Permissions::SUPER_ADMIN;
        $sections = [];
        foreach (Permissions::GROUPS as $group => [$label, $actions]) {
            $groupLocked = in_array($group, Permissions::LOCKED_GROUPS, true);
            $sections[] = Section::make($label)
                ->compact()
                ->description($groupLocked ? __('Always Super Admin only.') : null)
                ->schema([
                    CheckboxList::make("permissions.{$group}")
                        ->hiddenLabel()
                        ->options(array_intersect_key(array_map(fn (string $a) => __($a), Permissions::ACTION_LABELS), array_flip($actions)))
                        ->bulkToggleable()
                        ->columns(3)
                        ->disabled(fn (?Role $record) => $groupLocked || $locked($record)),
                ]);
        }

        return $schema->components([
            TextInput::make('name')->required()->maxLength(60)
                ->unique(ignoreRecord: true)
                ->disabled(fn (?Role $record) => $record !== null && in_array($record->name, Permissions::BUILT_IN, true))
                ->columnSpanFull(),
            ...$sections,
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->modifyQueryUsing(fn ($query) => $query->with('permissions'))
            ->columns([
                TextColumn::make('name')->weight('medium')->searchable(),
                TextColumn::make('users_count')->label('Users')->state(fn (Role $record) => self::userCount($record)),
                TextColumn::make('access')->label('Permissions')->state(fn (Role $record) => $record->name === Permissions::SUPER_ADMIN
                    ? __('Full access')
                    : $record->permissions->count().' / '.count(Permissions::all())),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /**
     * Form state ("permissions.<group>" lists) back to permission names.
     *
     * @return list<string>
     */
    public static function namesFrom(array $state): array
    {
        $names = [];
        foreach (Permissions::GROUPS as $group => [, $actions]) {
            if (in_array($group, Permissions::LOCKED_GROUPS, true)) {
                continue;
            }
            foreach (array_intersect($actions, (array) ($state[$group] ?? [])) as $action) {
                $names[] = "{$group}.{$action}";
            }
        }

        return $names;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
