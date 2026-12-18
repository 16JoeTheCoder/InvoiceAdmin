<?php

namespace App\Filament\Resources\JournalEntries;

use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Filament\Resources\JournalEntries\Pages\ViewJournalEntry;
use App\Filament\Support\Money;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\JournalEngineService;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

class JournalEntryResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'double_entry_gl';

    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::ACCOUNTING;

    protected static ?string $navigationLabel = 'Jurnal Umum';

    protected static ?string $modelLabel = 'journal entry';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 20;

    public static function accountOptions(?string $type = null): array
    {
        return Account::query()
            ->where('active', true)
            ->when($type, fn (Builder $query) => $query->where('type', $type))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->code} · {$a->name}"])
            ->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            DatePicker::make('entry_date')->label('Tanggal')->default(now())->required()->native(false),
            TextInput::make('description')->label('Keterangan')->required()->maxLength(255)->columnSpan(2),
            Repeater::make('lines')
                ->label('Lines')
                ->table([
                    TableColumn::make('Account')->width('40%'),
                    TableColumn::make('Memo'),
                    TableColumn::make('Debit'),
                    TableColumn::make('Credit'),
                ])
                ->schema([
                    Select::make('account_id')->options(fn () => self::accountOptions())->searchable()->required(),
                    TextInput::make('memo')->maxLength(255),
                    TextInput::make('debit')->numeric()->minValue(0)->default('0')->live(onBlur: true)->extraInputAttributes(['class' => 'kairos-num text-end']),
                    TextInput::make('credit')->numeric()->minValue(0)->default('0')->live(onBlur: true)->extraInputAttributes(['class' => 'kairos-num text-end']),
                ])
                ->defaultItems(2)
                ->minItems(2)
                ->live()
                ->columnSpanFull(),
            Text::make(function (Get $get) {
                $lines = collect($get('lines') ?? []);
                $debit = MoneyMath::sum($lines->pluck('debit')->map(fn ($v) => is_numeric($v) ? (string) $v : '0'));
                $credit = MoneyMath::sum($lines->pluck('credit')->map(fn ($v) => is_numeric($v) ? (string) $v : '0'));
                $diff = MoneyMath::sub($debit, $credit);
                $state = MoneyMath::isZero($diff)
                    ? '<span style="color: var(--kairos-accent)">Balanced</span>'
                    : '<span style="color: #E11D48">Out of balance by '.e(MoneyMath::idr(MoneyMath::abs($diff), true)).'</span>';

                return new HtmlString(sprintf(
                    '<div class="kairos-ledger-total kairos-num" style="display:flex;gap:24px;justify-content:flex-end">'
                    .'<span>Debit %s</span><span>Credit %s</span>%s</div>',
                    e(MoneyMath::idr($debit, true)), e(MoneyMath::idr($credit, true)), $state,
                ));
            })->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('number')->fontFamily('mono'),
                TextEntry::make('entry_date')->date('d M Y'),
                TextEntry::make('status')->badge()->color(fn (string $state) => $state === 'reversed' ? 'warning' : 'success'),
                TextEntry::make('source_type')->label('Source')
                    ->formatStateUsing(fn (?string $state, JournalEntry $record) => $state ? class_basename($state).' #'.$record->source_id : 'Manual')
                    ->placeholder(__('Manual')),
                TextEntry::make('description')->columnSpan(3),
                TextEntry::make('reversalOf.number')->label('Reverses')->placeholder(__('—')),
            ]),
            RepeatableEntry::make('lines')
                ->table([
                    RepeatableEntry\TableColumn::make('Account'),
                    RepeatableEntry\TableColumn::make('Memo'),
                    RepeatableEntry\TableColumn::make('Debit')->alignEnd(),
                    RepeatableEntry\TableColumn::make('Credit')->alignEnd(),
                ])
                ->schema([
                    TextEntry::make('account.name')->formatStateUsing(fn ($state, $record) => "{$record->account->code} · {$state}"),
                    TextEntry::make('memo')->placeholder(__('—')),
                    Money::entry('debit')->alignEnd(),
                    Money::entry('credit')->alignEnd(),
                ])
                ->columnSpanFull(),
            Section::make()->columns(2)->extraAttributes(['class' => 'kairos-ledger-total'])->schema([
                Money::entry('total_debit', 'Total debit'),
                Money::entry('total_credit', 'Total credit'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('reversalOf'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('entry_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('description')->label('Keterangan')->searchable()->limit(60)->wrap(),
                TextColumn::make('source_type')->label('Source')
                    ->formatStateUsing(fn (?string $state) => $state ? class_basename($state) : 'Manual')
                    ->placeholder(__('Manual'))
                    ->badge()->color('gray'),
                Money::column('total_debit', 'Amount'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'reversed' ? 'warning' : 'success'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['posted' => 'Posted', 'reversed' => 'Reversed']),
                SelectFilter::make('kind')->label('Source')
                    ->options(['manual' => 'Manual', 'auto' => 'Auto-posted'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'manual' => $query->whereNull('source_type'),
                        'auto' => $query->whereNotNull('source_type'),
                        default => $query,
                    }),
                Filter::make('period')
                    ->schema([DatePicker::make('from')->native(false), DatePicker::make('until')->native(false)])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('entry_date', '<=', $d))),
            ])
            ->recordActions([
                ViewAction::make(),
                self::reverseAction(),
            ])
            ->emptyStateHeading(__('No journal entries yet'))
            ->emptyStateDescription(__('Entries post automatically from invoices, payments, receipts and expenses, or record an adjusting journal.'));
    }

    public static function reverseAction(): Action
    {
        return Action::make('reverse')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.void'))
            ->label('Reverse')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->visible(fn (JournalEntry $record) => $record->status === 'posted' && $record->reversal_of_id === null)
            ->schema([TextInput::make('reason')->label('Reason')->maxLength(200)])
            ->requiresConfirmation()
            ->modalDescription(__('Posts a mirror entry dated today with debits and credits swapped.'))
            ->action(function (array $data, JournalEntry $record) {
                $reversal = app(JournalEngineService::class)->reverseEntry($record, $data['reason'] ?? null);
                Notification::make()->title("Reversed by {$reversal->number}")->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournalEntries::route('/'),
            'create' => CreateJournalEntry::route('/create'),
            'view' => ViewJournalEntry::route('/{record}'),
        ];
    }
}
