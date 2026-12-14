<?php

namespace App\Filament\Resources\SalesReps;

use App\Filament\Resources\SalesReps\Pages\CreateSalesRep;
use App\Filament\Resources\SalesReps\Pages\EditSalesRep;
use App\Filament\Resources\SalesReps\Pages\ListSalesReps;
use App\Filament\Resources\SalesReps\RelationManagers\CommissionsRelationManager;
use App\Filament\Resources\SalesReps\Schemas\SalesRepForm;
use App\Filament\Resources\SalesReps\Tables\SalesRepsTable;
use App\Models\SalesRep;
use App\Support\MoneyMath as M;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class SalesRepResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'sales_commissions';

    protected static ?string $model = SalesRep::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SALES;

    protected static ?string $navigationLabel = 'Sales reps & commissions';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 50;

    public static function form(Schema $schema): Schema
    {
        return SalesRepForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesRepsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [CommissionsRelationManager::class];
    }

    /** Tiers stored ascending by `min`, values as 2-decimal strings; flat reps keep no tiers. */
    public static function normalizeTiers(array $data): array
    {
        if (($data['commission_type'] ?? 'flat') !== 'tiered') {
            $data['commission_tiers_json'] = null;

            return $data;
        }

        $data['commission_tiers_json'] = collect($data['commission_tiers_json'] ?? [])
            ->filter(fn ($t) => filled($t['min'] ?? null) && filled($t['rate'] ?? null))
            ->map(fn ($t) => ['min' => M::round($t['min']), 'rate' => M::round($t['rate'])])
            ->sort(fn ($a, $b) => M::compare($a['min'], $b['min']))
            ->values()
            ->all();

        return $data;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesReps::route('/'),
            'create' => CreateSalesRep::route('/create'),
            'edit' => EditSalesRep::route('/{record}/edit'),
        ];
    }
}
