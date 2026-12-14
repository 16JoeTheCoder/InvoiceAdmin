<?php

namespace App\Filament\Resources\Accounts;

use App\Filament\Resources\Accounts\Pages\ManageAccounts;
use App\Models\Account;
use App\Models\JournalLine;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AccountResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'double_entry_gl';

    protected static array $moduleRoles = ['Finance'];

    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::ACCOUNTING;

    protected static ?string $navigationLabel = 'Chart of Accounts';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 10;

    public const TYPES = [
        'asset' => 'Aset',
        'liability' => 'Liabilitas',
        'equity' => 'Ekuitas',
        'revenue' => 'Pendapatan',
        'expense' => 'Beban',
    ];

    /** Debit-normal accounts show debit − credit; the rest credit − debit. */
    public static function normalBalance(string $type, string|int|null $debit, string|int|null $credit): string
    {
        return in_array($type, ['asset', 'expense'], true)
            ? MoneyMath::sub($debit ?? 0, $credit ?? 0)
            : MoneyMath::sub($credit ?? 0, $debit ?? 0);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')
                ->required()
                ->regex('/^\d-\d{4}$/')
                ->helperText(__('Format 1-1100'))
                ->unique(ignoreRecord: true)
                ->disabled(fn (?Account $record) => (bool) $record?->is_system),
            TextInput::make('name')->required()->maxLength(255),
            Select::make('type')
                ->options(self::TYPES)
                ->required()
                ->native(false)
                ->disabled(fn (?Account $record) => (bool) $record?->is_system),
            TextInput::make('subtype')->maxLength(50)->placeholder(__('operating, bank, tax…')),
            Select::make('parent_id')
                ->label('Parent account')
                ->relationship('parent', 'name', fn (Builder $query) => $query->orderBy('code'))
                ->getOptionLabelFromRecordUsing(fn (Account $a) => "{$a->code} · {$a->name}")
                ->searchable(['code', 'name'])
                ->preload(),
            Toggle::make('active')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with('parent')
                ->leftJoinSub(
                    JournalLine::query()->selectRaw('account_id, SUM(debit) AS sum_debit, SUM(credit) AS sum_credit')->groupBy('account_id'),
                    'bal',
                    'bal.account_id',
                    '=',
                    'accounts.id',
                )
                ->select('accounts.*', 'bal.sum_debit', 'bal.sum_credit'))
            ->defaultSort('code')
            ->defaultGroup(Group::make('type')->getTitleFromRecordUsing(fn (Account $a) => self::TYPES[$a->type] ?? $a->type)->collapsible())
            ->paginated([50, 100, 'all'])
            ->defaultPaginationPageOption(100)
            ->columns([
                TextColumn::make('code')->fontFamily('mono')->sortable()->searchable(),
                TextColumn::make('name')
                    ->searchable()
                    ->formatStateUsing(fn (string $state, Account $record) => $record->parent_id ? "↳ {$state}" : $state)
                    ->description(fn (Account $record) => $record->parent ? "under {$record->parent->code} {$record->parent->name}" : null),
                TextColumn::make('subtype')->color('gray')->toggleable(),
                TextColumn::make('balance')
                    ->label('Saldo')
                    ->state(fn (Account $record) => self::normalBalance($record->type, $record->getAttribute('sum_debit'), $record->getAttribute('sum_credit')))
                    ->formatStateUsing(fn ($state) => MoneyMath::idr($state))
                    ->alignEnd()
                    ->extraAttributes(['class' => 'kairos-num']),
                IconColumn::make('is_system')->label('System')->boolean()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->options(self::TYPES),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (Account $record) => ! $record->is_system && ! $record->lines()->exists()),
            ])
            ->emptyStateHeading(__('No accounts yet'))
            ->emptyStateDescription(__('Load the standard SAK-EMKM chart, then add your own accounts.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAccounts::route('/'),
        ];
    }
}
