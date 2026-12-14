<?php

namespace App\Filament\Resources\Expenses;

use App\Contracts\CustomFieldRendererInterface;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\Expenses\Pages\ViewExpense;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Support\Money;
use App\Models\Account;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Services\JournalEngineService;
use App\Support\DocumentNumber;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Database\Seeders\ChartOfAccountsSeeder as Coa;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ExpenseResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'expenses_ap';

    protected static array $moduleRoles = ['Finance'];

    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::ACCOUNTING;

    protected static ?string $navigationLabel = 'Biaya';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 30;

    public const PPH_TYPES = ['pph23' => 'PPh 23 · 2%', 'pph4_2' => 'PPh 4(2) · 10%'];

    /** @return array{pph_rate: string, pph_amount: string, net_paid: string} */
    public static function computeTotals(mixed $amount, mixed $vat, ?string $pphType): array
    {
        $amount = is_numeric($amount) ? (string) $amount : '0';
        $vat = is_numeric($vat) ? (string) $vat : '0';
        $rate = JournalEngineService::PPH_RATES[$pphType] ?? '0';
        $pph = MoneyMath::percent($amount, $rate);

        return [
            'pph_rate' => MoneyMath::round($rate),
            'pph_amount' => $pph,
            'net_paid' => MoneyMath::sub(MoneyMath::add($amount, $vat), $pph),
        ];
    }

    public static function fillTotals(Get $get, Set $set): void
    {
        foreach (self::computeTotals($get('amount'), $get('vat_amount'), $get('pph_type')) as $key => $value) {
            $set($key, $value);
        }
    }

    /** Create, number and book (journal + tax records) an expense in one transaction. */
    public static function createAndBook(array $data): Expense
    {
        return DB::transaction(function () use ($data) {
            $data = array_merge($data, self::computeTotals($data['amount'] ?? 0, $data['vat_amount'] ?? 0, $data['pph_type'] ?? null));
            $data['number'] = DocumentNumber::next('expense', Carbon::parse($data['expense_date']));
            $data['status'] = 'posted';
            $expense = Expense::query()->create($data);
            app(JournalEngineService::class)->bookPurchaseDocument($expense);

            return $expense;
        });
    }

    public static function form(Schema $schema): Schema
    {
        $engine = app(JournalEngineService::class);

        return $schema->columns(3)->components([
            Section::make('Biaya')->columnSpan(2)->columns(2)->schema([
                DatePicker::make('expense_date')->label('Tanggal')->default(now())->required()->native(false),
                Select::make('account_id')
                    ->label('Expense account')
                    ->options(fn () => JournalEntryResource::accountOptions('expense'))
                    ->searchable()
                    ->required(),
                Select::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->helperText(__('Needed for Bukti Potong: NPWP is read from the supplier.')),
                TextInput::make('payee_name')->label('Payee (if not a supplier)')->maxLength(255)
                    ->requiredWithout('supplier_id'),
                TextInput::make('description')->label('Keterangan')->required()->maxLength(255)->columnSpanFull(),
                Select::make('paid_from_account_id')
                    ->label('Paid from')
                    ->options(fn () => Account::query()->whereIn('subtype', ['cash', 'bank'])->orderBy('code')->get()
                        ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->code} · {$a->name}"])->all())
                    ->default(function () use ($engine) {
                        $engine->ensureChart();

                        return $engine->accountId(Coa::BANK_BCA);
                    })
                    ->required(),
                Toggle::make('is_recurring')->label('Recurring monthly')->inline(false),
                FileUpload::make('receipt_path')
                    ->label('Receipt')
                    ->disk('public')
                    ->directory('expenses')
                    ->acceptedFileTypes(['image/*', 'application/pdf'])
                    ->maxSize(5120)
                    ->columnSpanFull(),
                ...app(CustomFieldRendererInterface::class)->getFormComponentsForEntity('expense'),
            ]),
            Section::make('Jumlah')->columnSpan(1)->schema([
                TextInput::make('amount')->label('DPP')->prefix('Rp')->numeric()->minValue(0)->required()
                    ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::fillTotals($get, $set))
                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                TextInput::make('vat_amount')->label('PPN Masukan')->prefix('Rp')->numeric()->minValue(0)->default('0')
                    ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::fillTotals($get, $set))
                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                Select::make('pph_type')->label('PPh withheld')->options(self::PPH_TYPES)->placeholder(__('None'))
                    ->live()->afterStateUpdated(fn (Get $get, Set $set) => self::fillTotals($get, $set)),
                TextInput::make('pph_amount')->label('PPh')->prefix('Rp')->readOnly()->default('0')
                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                TextInput::make('net_paid')->label('Net paid')->prefix('Rp')->readOnly()->default('0')
                    ->extraInputAttributes(['class' => 'kairos-num text-end'])
                    ->extraFieldWrapperAttributes(['class' => 'kairos-ledger-total']),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make()->columnSpan(2)->columns(2)->schema([
                TextEntry::make('number')->fontFamily('mono'),
                TextEntry::make('expense_date')->label('Tanggal')->date('d M Y'),
                TextEntry::make('account.name')->label('Expense account')
                    ->formatStateUsing(fn ($state, Expense $record) => "{$record->account->code} · {$state}"),
                TextEntry::make('paidFromAccount.name')->label('Paid from')->placeholder(__('Bank BCA')),
                TextEntry::make('supplier.name')->label('Supplier')->placeholder(__('—')),
                TextEntry::make('payee_name')->label('Payee')->placeholder(__('—')),
                TextEntry::make('description')->label('Keterangan')->columnSpanFull(),
                TextEntry::make('receipt_path')->label('Receipt')->placeholder(__('No receipt'))
                    ->formatStateUsing(fn () => 'Open receipt')
                    ->url(fn (Expense $record) => $record->receipt_path ? Storage::disk('public')->url($record->receipt_path) : null, true),
                TextEntry::make('journal')->label('Journal')
                    ->state(fn (Expense $record) => self::journalFor($record)?->number)
                    ->url(fn (Expense $record) => ($e = self::journalFor($record)) ? JournalEntryResource::getUrl('view', ['record' => $e]) : null)
                    ->placeholder(__('Not posted (General Ledger off)')),
            ]),
            Section::make()->columnSpan(1)->schema([
                Money::entry('amount', 'DPP'),
                Money::entry('vat_amount', 'PPN Masukan'),
                TextEntry::make('pph_type')->label('PPh')->formatStateUsing(fn ($state) => self::PPH_TYPES[$state] ?? $state)->placeholder(__('None')),
                Money::entry('pph_amount', 'PPh withheld'),
                Money::entry('net_paid', 'Net paid')->extraAttributes(['class' => 'kairos-num kairos-ledger-total']),
            ]),
        ]);
    }

    public static function journalFor(Expense $expense): ?JournalEntry
    {
        return JournalEntry::query()->where('source_type', $expense->getMorphClass())->where('source_id', $expense->id)
            ->whereNull('reversal_of_id')->latest('id')->first();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['account', 'supplier']))
            ->defaultSort('expense_date', 'desc')
            ->columns([
                TextColumn::make('number')->fontFamily('mono')->searchable()->sortable(),
                TextColumn::make('expense_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('description')->label('Keterangan')->searchable()->limit(40)
                    ->description(fn (Expense $record) => $record->supplier?->name ?? $record->payee_name),
                TextColumn::make('account.name')->label('Account')->toggleable(),
                Money::column('amount', 'DPP', true),
                Money::column('vat_amount', 'PPN', true)->toggleable(),
                Money::column('pph_amount', 'PPh', true)->toggleable(),
                Money::column('net_paid', 'Net paid', true),
                IconColumn::make('is_recurring')->label('Recurring')->boolean()->toggleable(),
                IconColumn::make('receipt_path')->label('Receipt')
                    ->icon(fn ($state) => $state ? Heroicon::OutlinedPaperClip : null)
                    ->url(fn (Expense $record) => $record->receipt_path ? Storage::disk('public')->url($record->receipt_path) : null, true),
                ...app(CustomFieldRendererInterface::class)->getTableColumnsForEntity('expense'),
            ])
            ->filters([
                SelectFilter::make('account_id')->label('Account')->options(fn () => JournalEntryResource::accountOptions('expense')),
                SelectFilter::make('pph_type')->label('PPh')->options(self::PPH_TYPES),
                TernaryFilter::make('is_recurring')->label('Recurring'),
                Filter::make('period')
                    ->schema([DatePicker::make('from')->native(false), DatePicker::make('until')->native(false)])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('expense_date', '<=', $d))),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('repeat')
                    ->label('Record next month')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->visible(fn (Expense $record) => $record->is_recurring)
                    ->requiresConfirmation()
                    ->modalDescription(__('Records and posts the same expense dated one month later (receipt not copied).'))
                    ->action(function (Expense $record) {
                        $copy = self::createAndBook([
                            ...$record->only(['account_id', 'paid_from_account_id', 'supplier_id', 'payee_name', 'description', 'amount', 'vat_amount', 'pph_type', 'is_recurring', 'custom_fields_json']),
                            'expense_date' => $record->expense_date->copy()->addMonthNoOverflow(),
                        ]);
                        Notification::make()->title("Recorded {$copy->number}")->success()->send();
                    }),
            ])
            ->emptyStateHeading(__('No expenses recorded'))
            ->emptyStateDescription(__('Record rent, utilities or professional fees: PPh 23 / 4(2) and PPN Masukan are tracked automatically.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenses::route('/'),
            'create' => CreateExpense::route('/create'),
            'view' => ViewExpense::route('/{record}'),
        ];
    }
}
