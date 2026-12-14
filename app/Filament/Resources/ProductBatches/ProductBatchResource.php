<?php

namespace App\Filament\Resources\ProductBatches;

use App\Filament\Resources\ProductBatches\Pages\ListProductBatches;
use App\Filament\Resources\ProductBatches\Schemas\ProductBatchInfolist;
use App\Filament\Resources\ProductBatches\Tables\ProductBatchesTable;
use App\Models\ProductBatch;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ProductBatchResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'dot_batch_tracking';

    protected static ?string $model = ProductBatch::class;

    protected static ?string $modelLabel = 'DOT batch';

    protected static ?string $navigationLabel = 'DOT batches';

    protected static ?string $recordTitleAttribute = 'dot_code';

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::INVENTORY;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?int $navigationSort = 40;

    public const AGE_WARNING = 18;

    public const AGE_DANGER = 24;

    /** FEFO pick list: batches with stock in this warehouse, oldest manufacture first (undated last). */
    public static function fefoBatches(int $productId, int $warehouseId): Collection
    {
        return ProductBatch::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->where('qty_on_hand', '>', 0)
            ->orderByRaw('mfg_date is null')
            ->orderBy('mfg_date')
            ->orderBy('id')
            ->get();
    }

    public static function ageMonths(?CarbonInterface $mfgDate): ?int
    {
        return $mfgDate ? (int) floor($mfgDate->diffInMonths(now())) : null;
    }

    public static function ageColor(?int $months): string
    {
        return match (true) {
            $months === null => 'gray',
            $months >= self::AGE_DANGER => 'danger',
            $months >= self::AGE_WARNING => 'warning',
            default => 'success',
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProductBatchInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductBatchesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProductBatches::route('/'),
        ];
    }
}
