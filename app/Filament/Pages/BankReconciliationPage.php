<?php

namespace App\Filament\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Support\Money;
use App\Models\BankMutation;
use App\Models\Invoice;
use App\Services\BcaMutationService;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

class BankReconciliationPage extends Page implements HasTable
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasModuleToggle;
    use InteractsWithTable;

    protected static ?string $moduleKey = 'klikbca_recon';

    protected static ?string $modulePermission = 'accounting.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::TAX;

    protected static ?string $navigationLabel = 'KlikBCA reconciliation';

    protected static ?string $title = 'KlikBCA reconciliation';

    protected static ?int $navigationSort = 50;

    protected string $view = 'filament.pages.bank-reconciliation-page';

    /** @var array<int, Invoice|false> per-request suggestion memo */
    private array $suggestions = [];

    protected function getHeaderActions(): array
    {
        return [$this->importAction()];
    }

    /** @return array{count: int, total: string} */
    public function getSummary(): array
    {
        $amounts = $this->unmatchedQuery()->pluck('amount');

        return ['count' => $amounts->count(), 'total' => MoneyMath::sum($amounts->map(fn ($a) => (string) $a))];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->unmatchedQuery())
            ->defaultSort('txn_date', 'desc')
            ->columns([
                TextColumn::make('txn_date')->label('Date')->date('d M Y')->sortable(),
                TextColumn::make('description')->searchable()->wrap()->limit(80),
                TextColumn::make('branch')->label('Cabang')->toggleable(isToggledHiddenByDefault: true),
                Money::column('amount', 'Amount'),
                TextColumn::make('suggestion')
                    ->label('Suggested invoice')
                    ->state(fn (BankMutation $record) => ($i = $this->suggestion($record))
                        ? "{$i->invoice_number} · {$i->customer->name}"
                        : null)
                    ->description(fn (BankMutation $record) => ($i = $this->suggestion($record))
                        ? 'Balance '.MoneyMath::idr($i->balanceDue())
                        : null)
                    ->placeholder(__('No match, pick manually')),
            ])
            ->recordActions([
                Action::make('reconcile')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                    ->label('Reconcile')
                    ->icon(Heroicon::OutlinedLink)
                    ->button()
                    ->visible(fn (BankMutation $record) => (bool) $this->suggestion($record))
                    ->action(fn (BankMutation $record) => $this->reconcile($record, $this->suggestion($record))),
                Action::make('match')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                    ->label('Match…')
                    ->icon(Heroicon::OutlinedArrowsRightLeft)
                    ->modalHeading(__('Match to invoice'))
                    ->modalDescription(fn (BankMutation $record) => MoneyMath::idr($record->amount).' · '.$record->description)
                    ->schema([
                        Select::make('invoice_id')
                            ->label('Invoice')
                            ->options(fn () => Invoice::query()
                                ->with('customer')
                                ->whereIn('status', array_map(fn (InvoiceStatus $s) => $s->value, InvoiceStatus::open()))
                                ->orderBy('due_date')
                                ->get()
                                ->mapWithKeys(fn (Invoice $i) => [$i->id => "{$i->invoice_number} · {$i->customer->name} · ".MoneyMath::idr($i->balanceDue())]))
                            ->default(fn (BankMutation $record) => $this->suggestion($record)?->id)
                            ->searchable()
                            ->required(),
                    ])
                    ->action(fn (array $data, BankMutation $record) => $this->reconcile($record, Invoice::query()->findOrFail($data['invoice_id']))),
                Action::make('ignore')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                    ->label('Ignore')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription(__('Hide this mutation from reconciliation (e.g. an owner top-up or a refund).'))
                    ->action(fn (BankMutation $record) => $record->update(['status' => 'ignored'])),
            ])
            ->emptyStateIcon(Heroicon::OutlinedBuildingLibrary)
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">Every incoming transfer is matched</span>'))
            ->emptyStateDescription(__('Download "Mutasi Rekening" from KlikBCA Bisnis as CSV and import it to match new transfers.'))
            ->emptyStateActions([$this->importAction()]);
    }

    public function importAction(): Action
    {
        return Action::make('import')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.create'))
            ->label('Import KlikBCA CSV')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->schema([
                FileUpload::make('csv')
                    ->label('Mutasi Rekening CSV')
                    ->storeFiles(false)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/csv'])
                    ->maxSize(5120)
                    ->required(),
            ])
            ->action(function (array $data) {
                $file = $data['csv'];
                $contents = $file instanceof TemporaryUploadedFile ? $file->get() : (string) $file;
                $result = app(BcaMutationService::class)->import((string) $contents);

                Notification::make()
                    ->title("{$result['created']} new incoming transfers imported")
                    ->body($result['skipped'] > 0 ? "{$result['skipped']} rows skipped (debits or already imported)." : null)
                    ->success()
                    ->send();
            });
    }

    private function reconcile(BankMutation $mutation, ?Invoice $invoice): void
    {
        if ($invoice === null) {
            return;
        }

        try {
            app(BcaMutationService::class)->reconcile($mutation, $invoice);
        } catch (DomainException|InvalidArgumentException $e) {
            Notification::make()->title('Not reconciled')->body($e->getMessage())->danger()->send();

            return;
        }

        Notification::make()
            ->title(MoneyMath::idr($mutation->amount).' matched to '.$invoice->invoice_number)
            ->success()
            ->send();
        $this->dispatch('kairos:celebrate');
    }

    private function suggestion(BankMutation $mutation): ?Invoice
    {
        $this->suggestions[$mutation->id] ??= app(BcaMutationService::class)->suggestMatches($mutation)->first() ?? false;

        return $this->suggestions[$mutation->id] ?: null;
    }

    private function unmatchedQuery()
    {
        return BankMutation::query()->where('status', 'unmatched')->where('direction', 'CR');
    }
}
