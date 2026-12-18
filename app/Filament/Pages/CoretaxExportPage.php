<?php

namespace App\Filament\Pages;

use App\Contracts\CoretaxXmlExporterInterface;
use App\Enums\InvoiceStatus;
use App\Filament\Support\Money;
use App\Models\Invoice;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use UnitEnum;

class CoretaxExportPage extends Page implements HasTable
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasModuleToggle;
    use InteractsWithTable;

    protected static ?string $moduleKey = 'coretax_faktur';

    protected static ?string $modulePermission = 'coretax.view';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowDown;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::TAX;

    protected static ?string $navigationLabel = 'Faktur Pajak (Coretax)';

    protected static ?string $title = 'Faktur Pajak Keluaran — Coretax export';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.coretax-export-page';

    public const NSFP_STATUSES = ['unexported' => 'Not exported', 'exported' => 'Exported', 'uploaded' => 'Uploaded'];

    /** @var array<int, list<string>>|null */
    protected ?array $pageErrors = null;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Invoice::query()
                ->with(['customer', 'items.product'])
                ->whereNotNull('finalized_at')
                ->where('status', '!=', InvoiceStatus::Void->value)
                ->whereHas('customer', fn (Builder $q) => $q->where('is_taxable', true)))
            ->defaultSort('issue_date', 'desc')
            ->columns([
                TextColumn::make('invoice_number')->label('Invoice')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('issue_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('customer.name')->label('Customer')->searchable(),
                TextColumn::make('trx_code')->label('Kode'),
                Money::column('other_tax_base', 'DPP Nilai Lain'),
                Money::column('vat_amount', 'PPN'),
                TextColumn::make('validation')
                    ->label('Coretax check')
                    ->state(fn (Invoice $record) => ($errors = $this->errorsFor($record)) === [] ? '✓ Ready' : $errors[0])
                    ->color(fn (Invoice $record) => $this->errorsFor($record) === [] ? 'success' : 'danger')
                    ->tooltip(fn (Invoice $record) => implode("\n", $this->errorsFor($record)) ?: null)
                    ->wrap(),
                TextColumn::make('nsfp_status')->label('NSFP')->badge()
                    ->formatStateUsing(fn (string $state) => self::NSFP_STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'uploaded' => 'success',
                        'exported' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('nsfp_number')->label('No. Faktur')->fontFamily('mono')->placeholder(__('—'))->toggleable(),
            ])
            ->filters([
                SelectFilter::make('nsfp_status')->label('NSFP status')->options(self::NSFP_STATUSES)->default('unexported'),
                SelectFilter::make('period')
                    ->label('Masa pajak')
                    ->options(fn () => collect(range(0, 23))->mapWithKeys(function (int $i) {
                        $month = now()->startOfMonth()->subMonths($i);

                        return [$month->format('Y-m') => $month->translatedFormat('F Y')];
                    })->all())
                    ->query(function (Builder $query, array $data) {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }
                        $start = Carbon::createFromFormat('Y-m-d', $data['value'].'-01')->startOfMonth();

                        return $query->whereBetween('issue_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()]);
                    }),
                SelectFilter::make('customer_id')->label('Customer')->relationship('customer', 'name')->searchable()->preload(),
            ])
            ->toolbarActions([
                BulkAction::make('exportXml')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('coretax.export'))
                    ->label('Export XML')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->color('primary')
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => $this->exportXml($records)),
                BulkAction::make('recordNsfp')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('coretax.edit'))
                    ->label('Record NSFP numbers')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->modalDescription(__('Enter the 17-digit Nomor Seri Faktur Pajak assigned by Coretax after upload.'))
                    ->fillForm(fn (Collection $records) => [
                        'rows' => $records->map(fn (Invoice $i) => ['invoice_id' => $i->id, 'nsfp_number' => $i->nsfp_number])->values()->all(),
                    ])
                    ->schema(fn (Collection $records) => [
                        Repeater::make('rows')
                            ->hiddenLabel()
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->columns(2)
                            ->schema([
                                Select::make('invoice_id')
                                    ->label('Invoice')
                                    ->options($records->pluck('invoice_number', 'id')->all())
                                    ->disabled()
                                    ->dehydrated()
                                    ->required(),
                                TextInput::make('nsfp_number')
                                    ->label('NSFP')
                                    ->required()
                                    ->length(17)
                                    ->regex('/^\d{17}$/')
                                    ->validationMessages(['regex' => 'NSFP must be 17 digits'])
                                    ->extraInputAttributes(['class' => 'font-mono']),
                            ]),
                    ])
                    ->deselectRecordsAfterCompletion()
                    ->action(function (array $data, Collection $records) {
                        $byId = $records->keyBy('id');
                        $count = 0;
                        foreach ($data['rows'] ?? [] as $row) {
                            if ($invoice = $byId->get((int) $row['invoice_id'])) {
                                $invoice->update(['nsfp_number' => $row['nsfp_number'], 'nsfp_status' => 'uploaded']);
                                $count++;
                            }
                        }
                        Notification::make()->title("Recorded {$count} NSFP number(s)")->success()->send();
                    }),
            ])
            ->emptyStateHeading(__('No faktur waiting for Coretax'))
            ->emptyStateDescription(__('Finalized taxable invoices appear here until they are exported and uploaded.'))
            ->emptyStateIcon(Heroicon::OutlinedDocumentCheck)
            ->emptyStateActions([
                Action::make('invoices')
                    ->label('Go to invoices')
                    ->url(fn () => class_exists($resource = 'App\\Filament\\Resources\\Invoices\\InvoiceResource') ? $resource::getUrl() : url('/invoices')),
            ]);
    }

    public function exportXml(Collection $records)
    {
        $exporter = app(CoretaxXmlExporterInterface::class);
        $records->loadMissing(['customer', 'items.product']);
        $errors = $exporter->validateInvoices($records);

        if ($errors !== []) {
            Notification::make()
                ->title(count($errors).' invoice(s) skipped')
                ->body($records->whereIn('id', array_keys($errors))->take(5)
                    ->map(fn (Invoice $i) => "{$i->invoice_number}: {$errors[$i->id][0]}")->implode(' · '))
                ->warning()
                ->persistent()
                ->send();
        }

        $valid = $records->reject(fn (Invoice $i) => isset($errors[$i->id]))->values();
        if ($valid->isEmpty()) {
            return null;
        }

        $xml = $exporter->generateTaxInvoiceBulkXml($valid);
        $this->pageErrors = null;
        Notification::make()->title("Exported {$valid->count()} faktur to Coretax XML")->success()->send();

        return response()->streamDownload(
            fn () => print ($xml),
            'faktur-keluaran-'.now()->format('Ymd-Hi').'.xml',
            ['Content-Type' => 'application/xml'],
        );
    }

    /** @return list<string> */
    protected function errorsFor(Invoice $record): array
    {
        if ($this->pageErrors === null || ! array_key_exists($record->id, $this->pageErrors)) {
            $current = $this->getTableRecords();
            $records = collect(method_exists($current, 'items') ? $current->items() : $current->all());
            if (! $records->contains('id', $record->id)) {
                $records->push($record);
            }
            $found = app(CoretaxXmlExporterInterface::class)->validateInvoices(new Collection($records->all()));
            $this->pageErrors = ($this->pageErrors ?? []) + $records->mapWithKeys(fn (Invoice $i) => [$i->id => $found[$i->id] ?? []])->all();
        }

        return $this->pageErrors[$record->id] ?? [];
    }
}
