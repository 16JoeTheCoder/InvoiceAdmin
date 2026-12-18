<?php

namespace App\Filament\Resources\WithholdingTaxRecords;

use App\Contracts\CoretaxBppuXmlExporterInterface;
use App\Filament\Resources\WithholdingTaxRecords\Pages\ManageWithholdingTaxRecords;
use App\Filament\Support\Money;
use App\Models\WithholdingTaxRecord;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class WithholdingTaxRecordResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'coretax_bppu';

    protected static ?string $model = WithholdingTaxRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::TAX;

    protected static ?string $navigationLabel = 'e-Bupot PPh';

    protected static ?string $modelLabel = 'withholding tax record';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'recipient_name';

    public const STATUSES = ['draft' => 'Draft', 'exported' => 'Exported', 'uploaded' => 'Uploaded'];

    private const DEFAULTS = [
        'pph23' => ['24-104-14', '2'],
        'pph4_2' => ['28-409-01', '10'],
    ];

    public static function form(Schema $schema): Schema
    {
        $recalc = fn (Get $get, Set $set) => filled($get('dpp')) && filled($get('rate'))
            ? $set('pph_amount', MoneyMath::percent((string) $get('dpp'), (string) $get('rate')))
            : null;

        return $schema->columns(2)->components([
            Select::make('pph_type')
                ->label('PPh type')
                ->options(['pph23' => 'PPh 23', 'pph4_2' => 'PPh 4(2) final'])
                ->default('pph23')
                ->required()
                ->live()
                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($recalc) {
                    [$code, $rate] = self::DEFAULTS[$state] ?? [null, null];
                    $set('tax_object_code', $code);
                    $set('rate', $rate);
                    $recalc($get, $set);
                }),
            TextInput::make('tax_object_code')
                ->label('Kode objek pajak')
                ->default('24-104-14')
                ->required()
                ->regex('/^\d{2}-\d{3}-\d{2}$/')
                ->validationMessages(['regex' => 'Use the DJP format, e.g. 24-104-14'])
                ->extraInputAttributes(['class' => 'font-mono']),
            DatePicker::make('withholding_date')
                ->label('Tanggal pemotongan')
                ->default(now())
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set, $state) => $state ? $set('period', substr((string) $state, 0, 7)) : null),
            TextInput::make('period')
                ->label('Masa pajak')
                ->default(now()->format('Y-m'))
                ->required()
                ->regex('/^\d{4}-(0[1-9]|1[0-2])$/')
                ->validationMessages(['regex' => 'Masa pajak must be YYYY-MM']),
            Select::make('recipient_id_type')
                ->label('Recipient ID')
                ->options(['TIN' => 'NPWP (TIN)', 'NIK' => 'NIK'])
                ->default('TIN')
                ->required()
                ->live(),
            TextInput::make('recipient_name')->required()->maxLength(255),
            TextInput::make('recipient_tin')
                ->label(fn (Get $get) => $get('recipient_id_type') === 'NIK' ? 'NIK' : 'NPWP')
                ->required()
                ->regex('/^\d{16}$/')
                ->validationMessages(['regex' => 'Must be 16 digits'])
                ->extraInputAttributes(['class' => 'font-mono']),
            TextInput::make('recipient_nitku')
                ->label('NITKU')
                ->visible(fn (Get $get) => $get('recipient_id_type') !== 'NIK')
                ->required(fn (Get $get) => $get('recipient_id_type') !== 'NIK')
                ->regex('/^\d{22}$/')
                ->validationMessages(['regex' => 'NITKU must be 22 digits'])
                ->extraInputAttributes(['class' => 'font-mono']),
            TextInput::make('dpp')->label('DPP')->numeric()->minValue(0.01)->prefix('Rp')->required()
                ->live(onBlur: true)->afterStateUpdated($recalc),
            TextInput::make('rate')->label('Rate')->numeric()->minValue(0.01)->suffix('%')->default('2')->required()
                ->live(onBlur: true)->afterStateUpdated($recalc),
            TextInput::make('pph_amount')->label('PPh withheld')->numeric()->prefix('Rp')->required()
                ->helperText(__('DPP × rate, rounded to the rupiah cent.')),
            Select::make('document_type')
                ->options(['Invoice' => 'Invoice', 'Contract' => 'Contract', 'Other' => 'Other'])
                ->default('Invoice')
                ->required(),
            TextInput::make('document_number')->maxLength(255),
            DatePicker::make('document_date'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('withholding_date', 'desc')
            ->columns([
                TextColumn::make('period')->label('Masa')->sortable(),
                TextColumn::make('pph_type')->label('Type')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'pph4_2' ? 'PPh 4(2)' : 'PPh 23'),
                TextColumn::make('tax_object_code')->label('KOP')->fontFamily('mono'),
                TextColumn::make('recipient_name')->label('Recipient')->searchable(),
                TextColumn::make('recipient_tin')->label('NPWP / NIK')->fontFamily('mono')->searchable(),
                Money::column('dpp', 'DPP', summarize: true),
                TextColumn::make('rate')->suffix('%')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                Money::column('pph_amount', 'PPh', summarize: true),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'uploaded' => 'success',
                        'exported' => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('bupot_number')->label('No. Bupot')->fontFamily('mono')->placeholder(__('—')),
            ])
            ->filters([
                SelectFilter::make('period')->label('Masa pajak')
                    ->options(fn () => WithholdingTaxRecord::query()->distinct()->orderByDesc('period')->pluck('period', 'period')->all()),
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('pph_type')->label('Type')->options(['pph23' => 'PPh 23', 'pph4_2' => 'PPh 4(2)']),
            ])
            ->recordActions([
                Action::make('recordBupot')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('coretax.edit'))
                    ->label('Record Bupot number')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->fillForm(fn (WithholdingTaxRecord $record) => ['bupot_number' => $record->bupot_number])
                    ->schema([
                        TextInput::make('bupot_number')->label('Nomor Bupot')->required()->maxLength(64),
                    ])
                    ->action(function (array $data, WithholdingTaxRecord $record) {
                        $record->update(['bupot_number' => $data['bupot_number'], 'status' => 'uploaded']);
                        Notification::make()->title('Bupot number recorded')->success()->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('exportBppu')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('coretax.export'))
                        ->label('Export BPPU XML')
                        ->icon(Heroicon::OutlinedDocumentArrowDown)
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => self::exportBppu($records)),
                    DeleteBulkAction::make(),
                ]),
            ])
            ->emptyStateHeading(__('No withholding tax yet'))
            ->emptyStateDescription(__('PPh 23 and 4(2) withheld on expenses and vendor bills appear here, ready for e-Bupot.'));
    }

    public static function exportBppu(Collection $records)
    {
        $exporter = app(CoretaxBppuXmlExporterInterface::class);
        $errors = $exporter->validateRecords($records);

        if ($errors !== []) {
            $lines = $records->whereIn('id', array_keys($errors))
                ->map(fn (WithholdingTaxRecord $r) => "{$r->recipient_name}: ".implode('; ', $errors[$r->id]))
                ->take(5)
                ->implode("\n");
            Notification::make()
                ->title(count($errors).' record(s) skipped — fix and export again')
                ->body($lines)
                ->warning()
                ->persistent()
                ->send();
        }

        $valid = $records->reject(fn (WithholdingTaxRecord $r) => isset($errors[$r->id]));
        if ($valid->isEmpty()) {
            return null;
        }

        $xml = $exporter->generateBppuXml($valid);
        $periods = $valid->pluck('period')->unique();
        $period = $periods->count() === 1 ? $periods->first() : now()->format('Y-m');
        Notification::make()->title("Exported {$valid->count()} record(s) to BPPU XML")->success()->send();

        return response()->streamDownload(fn () => print ($xml), "bppu-{$period}.xml", ['Content-Type' => 'application/xml']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageWithholdingTaxRecords::route('/'),
        ];
    }
}
