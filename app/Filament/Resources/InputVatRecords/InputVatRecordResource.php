<?php

namespace App\Filament\Resources\InputVatRecords;

use App\Filament\Resources\InputVatRecords\Pages\ManageInputVatRecords;
use App\Filament\Support\Money;
use App\Models\InputVatRecord;
use App\Models\Supplier;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class InputVatRecordResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'ppn_netting';

    protected static ?string $model = InputVatRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::TAX;

    protected static ?string $navigationLabel = 'PPN Masukan';

    protected static ?string $modelLabel = 'input VAT record';

    protected static ?int $navigationSort = 20;

    protected static ?string $recordTitleAttribute = 'document_number';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('source_type')
                ->label('Source')
                ->options(['faktur' => 'Faktur Pajak Masukan', 'pib' => 'PIB (import)'])
                ->default('faktur')
                ->required(),
            TextInput::make('document_number')
                ->label('Faktur / PIB number')
                ->required()
                ->maxLength(255)
                ->extraInputAttributes(['class' => 'font-mono']),
            DatePicker::make('document_date')
                ->required()
                ->default(now())
                ->live()
                ->afterStateUpdated(fn (Set $set, $state) => $state ? $set('period', substr((string) $state, 0, 7)) : null),
            TextInput::make('period')
                ->label('Masa pajak')
                ->placeholder(__('YYYY-MM'))
                ->default(now()->format('Y-m'))
                ->required()
                ->regex('/^\d{4}-(0[1-9]|1[0-2])$/')
                ->validationMessages(['regex' => 'Masa pajak must be YYYY-MM, e.g. 2026-12']),
            Select::make('supplier_id')
                ->label('Supplier')
                ->relationship('supplier', 'name')
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function (Set $set, $state) {
                    if ($supplier = Supplier::find($state)) {
                        $set('seller_name', $supplier->name);
                        $set('seller_npwp', $supplier->npwp_16);
                    }
                }),
            TextInput::make('seller_name')->required()->maxLength(255),
            TextInput::make('seller_npwp')
                ->label('Seller NPWP')
                ->regex('/^\d{16}$/')
                ->validationMessages(['regex' => 'NPWP must be 16 digits'])
                ->extraInputAttributes(['class' => 'font-mono']),
            Toggle::make('is_creditable')->label('Creditable (dapat dikreditkan)')->default(true)->inline(false),
            TextInput::make('dpp')->label('DPP')->numeric()->minValue(0)->prefix('Rp')->required(),
            TextInput::make('vat_amount')->label('PPN')->numeric()->minValue(0)->prefix('Rp')->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('document_date', 'desc')
            ->columns([
                TextColumn::make('period')->label('Masa')->sortable(),
                TextColumn::make('source_type')->label('Source')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'pib' ? 'PIB' : 'Faktur'),
                TextColumn::make('document_number')->label('Number')->searchable()->fontFamily('mono'),
                TextColumn::make('document_date')->date('d M Y')->sortable(),
                TextColumn::make('seller_name')->label('Seller')->searchable(),
                TextColumn::make('seller_npwp')->label('NPWP')->fontFamily('mono')->toggleable(),
                Money::column('dpp', 'DPP', summarize: true),
                Money::column('vat_amount', 'PPN', summarize: true),
                IconColumn::make('is_creditable')->label('Creditable')->boolean(),
            ])
            ->filters([
                SelectFilter::make('period')->label('Masa pajak')
                    ->options(fn () => InputVatRecord::query()->distinct()->orderByDesc('period')->pluck('period', 'period')->all()),
                SelectFilter::make('source_type')->options(['faktur' => 'Faktur', 'pib' => 'PIB']),
                TernaryFilter::make('is_creditable')->label('Creditable'),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->emptyStateHeading(__('No input VAT recorded'))
            ->emptyStateDescription(__('Record faktur masukan and PIB so the PPN summary can net them against output VAT.'));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInputVatRecords::route('/'),
        ];
    }
}
