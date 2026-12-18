<?php

namespace App\Filament\Widgets;

use App\Contracts\ModuleRegistryInterface;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class ReorderAlertsWidget extends TableWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    protected static ?int $sort = 4;

    public const AGING_MONTHS = 18;

    public function table(Table $table): Table
    {
        $dot = app(ModuleRegistryInterface::class)->isEnabled('dot_batch_tracking');
        $onHand = DB::table('stock_levels')->selectRaw('COALESCE(SUM(qty_on_hand), 0)')->whereColumn('stock_levels.product_id', 'products.id');
        $aging = DB::table('product_batches')->selectRaw('COALESCE(SUM(qty_on_hand), 0)')
            ->whereColumn('product_batches.product_id', 'products.id')
            ->where('qty_on_hand', '>', 0)
            ->where('mfg_date', '<=', now()->subMonths(self::AGING_MONTHS)->toDateString());

        return $table
            ->heading(__('Reorder & aging alerts'))
            ->query(function () use ($onHand, $aging, $dot): Builder {
                $query = Product::query()
                    ->select('products.*')
                    ->selectSub($onHand, 'on_hand')
                    ->where('active', true);
                if ($dot) {
                    $query->selectSub($aging, 'aging_qty');
                }

                return $query
                    ->where(function (Builder $q) use ($onHand, $aging, $dot) {
                        $q->where(fn (Builder $q) => $q->where('min_stock_alert', '>', 0)
                            ->whereRaw('('.$onHand->toSql().') <= products.min_stock_alert', $onHand->getBindings()));
                        if ($dot) {
                            $q->orWhereRaw('('.$aging->toSql().') > 0', $aging->getBindings());
                        }
                    })
                    ->orderByRaw('('.$onHand->toSql().') - products.min_stock_alert', $onHand->getBindings());
            })
            ->defaultPaginationPageOption(10)
            ->columns([
                TextColumn::make('sku')->label('SKU')->extraAttributes(['class' => 'kairos-code']),
                TextColumn::make('name')->label('Product')->wrap(),
                TextColumn::make('on_hand')->label('On hand')->numeric(locale: 'id')->alignEnd()->extraAttributes(['class' => 'kairos-num'])
                    ->color(fn (Product $record) => $record->min_stock_alert > 0 && $record->on_hand <= $record->min_stock_alert ? 'danger' : null),
                TextColumn::make('min_stock_alert')->label('Minimum')->numeric(locale: 'id')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('aging_qty')->label('DOT ≥ 18 mo')->numeric(locale: 'id')->alignEnd()->extraAttributes(['class' => 'kairos-num'])
                    ->color(fn ($state) => $state > 0 ? 'warning' : null)
                    ->visible($dot),
            ])
            ->emptyStateHeading(__('Stock is healthy'))
            ->emptyStateDescription('Products at or below their minimum'.($dot ? ' and DOT batches older than 18 months' : '').' appear here.')
            ->emptyStateActions([
                Action::make('products')
                    ->label('Review minimum stock levels')
                    ->url(fn () => route('filament.admin.resources.products.index'))
                    ->visible(fn () => Route::has('filament.admin.resources.products.index')),
            ]);
    }
}
