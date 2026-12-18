<?php

namespace App\Filament\Resources\VendorBills;

use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\VendorBills\Pages\CreateVendorBill;
use App\Filament\Resources\VendorBills\Pages\ListVendorBills;
use App\Filament\Resources\VendorBills\Pages\ViewVendorBill;
use App\Filament\Support\Money;
use App\Models\BillPayment;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\VendorBill;
use App\Services\JournalEngineService;
use App\Support\DocumentNumber;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VendorBillResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'expenses_ap';

    protected static ?string $model = VendorBill::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCurrencyDollar;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::ACCOUNTING;

    protected static ?string $navigationLabel = 'Tagihan Supplier';

    protected static ?string $modelLabel = 'vendor bill';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 40;

    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open', 'partial' => 'Partially paid', 'paid' => 'Paid', 'void' => 'Void'];

    public const STATUS_COLORS = ['draft' => 'gray', 'open' => 'warning', 'partial' => 'info', 'paid' => 'success', 'void' => 'danger'];

    public static function balance(VendorBill $bill): string
    {
        return MoneyMath::sub($bill->grand_total, $bill->paid_amount);
    }

    public static function fillTotals(Get $get, Set $set): void
    {
        $totals = ExpenseResource::computeTotals($get('subtotal'), $get('vat_amount'), $get('pph_type'));
        $set('pph_rate', $totals['pph_rate']);
        $set('pph_amount', $totals['pph_amount']);
        $set('grand_total', $totals['net_paid']);
    }

    public static function createBill(array $data): VendorBill
    {
        return DB::transaction(function () use ($data) {
            $t = ExpenseResource::computeTotals($data['subtotal'] ?? 0, $data['vat_amount'] ?? 0, $data['pph_type'] ?? null);
            $bill = VendorBill::query()->create([
                ...$data,
                'number' => DocumentNumber::next('vendor_bill', Carbon::parse($data['bill_date'])),
                'pph_rate' => $t['pph_rate'],
                'pph_amount' => $t['pph_amount'],
                'grand_total' => $t['net_paid'],
                'paid_amount' => 0,
                'status' => ($data['status'] ?? 'open') === 'draft' ? 'draft' : 'open',
            ]);
            if ($bill->status === 'open') {
                app(JournalEngineService::class)->bookPurchaseDocument($bill);
            }

            return $bill;
        });
    }

    public static function approve(VendorBill $bill): void
    {
        DB::transaction(function () use ($bill) {
            $bill->update(['status' => 'open']);
            app(JournalEngineService::class)->bookPurchaseDocument($bill);
        });
    }

    public static function pay(VendorBill $bill, string $amount, string $date, string $method = 'bank_transfer', ?string $bankRef = null): BillPayment
    {
        $amount = MoneyMath::round($amount);
        if (! MoneyMath::gt($amount, 0) || MoneyMath::gt($amount, self::balance($bill))) {
            throw ValidationException::withMessages(['amount' => 'Amount must be above zero and at most the open balance of '.MoneyMath::idr(self::balance($bill), true).'.']);
        }

        return DB::transaction(function () use ($bill, $amount, $date, $method, $bankRef) {
            $payment = $bill->payments()->create(['payment_date' => $date, 'amount' => $amount, 'method' => $method, 'bank_ref' => $bankRef]);
            $paid = MoneyMath::add($bill->paid_amount, $amount);
            $bill->update(['paid_amount' => $paid, 'status' => MoneyMath::lt($paid, $bill->grand_total) ? 'partial' : 'paid']);
            app(JournalEngineService::class)->postFromBillPayment($payment);

            return $payment;
        });
    }

    public static function duplicateForNextMonth(VendorBill $bill): VendorBill
    {
        $copy = $bill->replicate(['number', 'paid_amount', 'status', 'receipt_path', 'supplier_invoice_ref', 'created_at', 'updated_at']);
        $copy->fill([
            'number' => DocumentNumber::next('vendor_bill', $bill->bill_date->copy()->addMonthNoOverflow()),
            'bill_date' => $bill->bill_date->copy()->addMonthNoOverflow(),
            'due_date' => $bill->due_date->copy()->addMonthNoOverflow(),
            'paid_amount' => 0,
            'status' => 'draft',
        ])->save();

        return $copy;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Tagihan')->columnSpan(2)->columns(2)->schema([
                Select::make('supplier_id')
                    ->label('Supplier')
                    ->relationship('supplier', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, $state) {
                        $set('purchase_order_id', null);
                        $days = $state ? (int) Supplier::query()->whereKey($state)->value('payment_terms_days') : 30;
                        $set('due_date', Carbon::parse($get('bill_date') ?? now())->addDays($days)->toDateString());
                    }),
                TextInput::make('supplier_invoice_ref')->label('Supplier invoice no.')->maxLength(100),
                Select::make('purchase_order_id')
                    ->label('Purchase order')
                    ->options(fn (Get $get) => $get('supplier_id')
                        ? PurchaseOrder::query()->where('supplier_id', $get('supplier_id'))->latest('id')->limit(100)->pluck('number', 'id')->all()
                        : [])
                    ->searchable()
                    ->helperText(__('If the PO was received with the ledger on, only the PPh is posted here.')),
                Select::make('expense_account_id')
                    ->label('Debit account')
                    ->options(fn () => JournalEntryResource::accountOptions())
                    ->searchable()
                    ->placeholder(__('Beban Lain-lain / Persediaan for PO bills')),
                DatePicker::make('bill_date')->label('Bill date')->default(now())->required()->native(false),
                DatePicker::make('due_date')->label('Due date')->default(now()->addDays(30))->required()->native(false)->afterOrEqual('bill_date'),
                Select::make('status')->options(['open' => 'Open (post now)', 'draft' => 'Draft'])->default('open')->required()->native(false),
                Toggle::make('is_recurring')->label('Recurring monthly')->inline(false),
                FileUpload::make('receipt_path')->label('Bill scan')->disk('local')->visibility('private')->directory('vendor-bills')
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])->maxSize(5120)->columnSpanFull(),
            ]),
            Section::make('Jumlah')->columnSpan(1)->schema([
                TextInput::make('subtotal')->label('DPP')->prefix('Rp')->numeric()->minValue(0)->required()
                    ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::fillTotals($get, $set))
                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                TextInput::make('vat_amount')->label('PPN Masukan')->prefix('Rp')->numeric()->minValue(0)->default('0')
                    ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set) => self::fillTotals($get, $set))
                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                Select::make('pph_type')->label('PPh withheld')->options(ExpenseResource::PPH_TYPES)->placeholder(__('None'))
                    ->live()->afterStateUpdated(fn (Get $get, Set $set) => self::fillTotals($get, $set)),
                TextInput::make('pph_amount')->label('PPh')->prefix('Rp')->readOnly()->default('0')
                    ->extraInputAttributes(['class' => 'kairos-num text-end']),
                TextInput::make('grand_total')->label('Net payable')->prefix('Rp')->readOnly()->default('0')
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
                TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
                TextEntry::make('supplier.name')->label('Supplier'),
                TextEntry::make('supplier_invoice_ref')->label('Supplier invoice no.')->placeholder(__('—')),
                TextEntry::make('purchaseOrder.number')->label('Purchase order')->placeholder(__('—')),
                TextEntry::make('expenseAccount.name')->label('Debit account')->placeholder(__('Default')),
                TextEntry::make('bill_date')->date('d M Y'),
                TextEntry::make('due_date')->date('d M Y'),
            ]),
            Section::make()->columnSpan(1)->schema([
                Money::entry('subtotal', 'DPP'),
                Money::entry('vat_amount', 'PPN Masukan'),
                Money::entry('pph_amount', 'PPh withheld'),
                Money::entry('grand_total', 'Net payable')->extraAttributes(['class' => 'kairos-num kairos-ledger-total']),
                Money::entry('paid_amount', 'Paid'),
            ]),
            RepeatableEntry::make('payments')
                ->label('Payments')
                ->table([
                    RepeatableEntry\TableColumn::make('Date'),
                    RepeatableEntry\TableColumn::make('Method'),
                    RepeatableEntry\TableColumn::make('Reference'),
                    RepeatableEntry\TableColumn::make('Amount')->alignEnd(),
                ])
                ->schema([
                    TextEntry::make('payment_date')->date('d M Y'),
                    TextEntry::make('method'),
                    TextEntry::make('bank_ref')->placeholder(__('—')),
                    Money::entry('amount')->alignEnd(),
                ])
                ->placeholder(__('No payments yet'))
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'purchaseOrder']))
            ->defaultSort('due_date')
            ->columns([
                TextColumn::make('number')->fontFamily('mono')->searchable()->sortable()
                    ->description(fn (VendorBill $record) => $record->supplier_invoice_ref),
                TextColumn::make('supplier.name')->label('Supplier')->searchable()->sortable(),
                TextColumn::make('purchaseOrder.number')->label('PO')->toggleable(),
                TextColumn::make('bill_date')->date('d M Y')->sortable()->toggleable(),
                TextColumn::make('due_date')->date('d M Y')->sortable()
                    ->color(fn (VendorBill $record) => in_array($record->status, ['open', 'partial'], true) && $record->due_date->isPast() ? 'danger' : null),
                Money::column('grand_total', 'Net payable', true),
                TextColumn::make('balance')->label('Balance')
                    ->state(fn (VendorBill $record) => self::balance($record))
                    ->formatStateUsing(fn ($state) => MoneyMath::idr($state))
                    ->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => self::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => self::STATUS_COLORS[$state] ?? 'gray'),
            ])
            ->filters([
                SelectFilter::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->searchable()->preload(),
                SelectFilter::make('status')->options(self::STATUSES),
            ])
            ->recordActions([
                ViewAction::make(),
                ...self::recordActions(),
            ])
            ->emptyStateHeading(__('No supplier bills'))
            ->emptyStateDescription(__('Record a supplier bill to track what you owe and when it is due.'));
    }

    /** @return list<Action> */
    public static function recordActions(): array
    {
        return [
            Action::make('approve')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                ->label('Post')
                ->icon(Heroicon::OutlinedCheck)
                ->visible(fn (VendorBill $record) => $record->status === 'draft')
                ->requiresConfirmation()
                ->modalDescription(__('Opens the bill and posts it to the ledger and tax records.'))
                ->action(function (VendorBill $record) {
                    self::approve($record);
                    Notification::make()->title("{$record->number} posted")->success()->send();
                }),
            Action::make('pay')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                ->label('Pay')
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success')
                ->visible(fn (VendorBill $record) => in_array($record->status, ['open', 'partial'], true))
                ->fillForm(fn (VendorBill $record) => ['amount' => self::balance($record), 'payment_date' => now()->toDateString(), 'method' => 'bank_transfer'])
                ->schema([
                    TextInput::make('amount')->prefix('Rp')->numeric()->minValue(0.01)->required()->extraInputAttributes(['class' => 'kairos-num text-end']),
                    DatePicker::make('payment_date')->required()->native(false),
                    Select::make('method')->options(['bank_transfer' => 'Transfer BCA', 'cash' => 'Kas', 'giro' => 'Giro'])->required()->native(false),
                    TextInput::make('bank_ref')->label('Bank reference')->maxLength(100),
                ])
                ->action(function (array $data, VendorBill $record) {
                    self::pay($record, (string) $data['amount'], $data['payment_date'], $data['method'], $data['bank_ref'] ?? null);
                    Notification::make()->title("Payment recorded on {$record->number}")->success()->send();
                }),
            Action::make('duplicate')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.create'))
                ->label('Duplicate for next month')
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->color('gray')
                ->visible(fn (VendorBill $record) => $record->is_recurring)
                ->requiresConfirmation()
                ->modalDescription(__('Creates a draft copy dated one month later. Post it once the supplier bill arrives.'))
                ->action(function (VendorBill $record) {
                    $copy = self::duplicateForNextMonth($record);
                    Notification::make()->title("Draft {$copy->number} created")->success()->send();
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendorBills::route('/'),
            'create' => CreateVendorBill::route('/create'),
            'view' => ViewVendorBill::route('/{record}'),
        ];
    }
}
