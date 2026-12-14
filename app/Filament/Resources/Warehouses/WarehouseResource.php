<?php

namespace App\Filament\Resources\Warehouses;

use App\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use App\Filament\Resources\Warehouses\Pages\EditWarehouse;
use App\Filament\Resources\Warehouses\Pages\ListWarehouses;
use App\Models\Warehouse;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class WarehouseResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'warehouses_multi';

    protected static ?string $model = Warehouse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::INVENTORY;

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('code')->required()->maxLength(16)->unique(ignoreRecord: true)
                        ->placeholder(__('JKT-01'))->extraInputAttributes(['class' => 'font-mono']),
                    TextInput::make('name')->required()->maxLength(255),
                    Textarea::make('address')->rows(2)->columnSpanFull(),
                    Toggle::make('is_default')->label('Default warehouse')->helperText(__('New invoices and POs start here.')),
                    Toggle::make('active')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withSum('stockLevels as units_on_hand', 'qty_on_hand'))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->fontFamily(FontFamily::Mono)->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('address')->limit(50)->toggleable(),
                TextColumn::make('units_on_hand')->label('Units on hand')->state(fn (Warehouse $record) => (int) $record->units_on_hand)
                    ->alignEnd()->sortable()->extraAttributes(['class' => 'kairos-num']),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('active')->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No warehouses yet</span>'))
            ->emptyStateDescription(__('Stock, purchase orders and invoices all need a warehouse to post to.'))
            ->emptyStateActions([
                Action::make('createFirst')->label('Create first warehouse')->url(fn () => static::getUrl('create'))->icon(Heroicon::OutlinedPlus),
            ]);
    }

    /** Only one default warehouse at a time. */
    public static function enforceSingleDefault(Warehouse $warehouse): void
    {
        if ($warehouse->is_default) {
            Warehouse::query()->whereKeyNot($warehouse->getKey())->where('is_default', true)->update(['is_default' => false]);
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarehouses::route('/'),
            'create' => CreateWarehouse::route('/create'),
            'edit' => EditWarehouse::route('/{record}/edit'),
        ];
    }
}
