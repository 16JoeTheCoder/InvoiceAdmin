<?php

namespace App\Filament\Pages;

use App\Contracts\StockLedgerInterface;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Support\MoneyMath;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockOpnamePage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    use HasModuleToggle;
    use InteractsWithSchemas;

    protected static ?string $moduleKey = 'stock_opname';

    protected static ?string $modulePermission = 'stock.edit';

    protected string $view = 'filament.pages.stock-opname-page';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::INVENTORY;

    protected static ?int $navigationSort = 60;

    protected static ?string $title = 'Stock opname';

    public ?array $data = [];

    /** @var array<int|string, int|string|null> product_id => counted qty ('' = not counted) */
    public array $counts = [];

    public function mount(): void
    {
        $this->form->fill([
            'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id') ?? Warehouse::query()->value('id'),
            'count_date' => now()->toDateString(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Select::make('warehouse_id')
                    ->label('Warehouse')
                    ->options(fn () => Warehouse::query()->where('active', true)->orderBy('code')->pluck('name', 'id'))
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn () => $this->counts = []),
                DatePicker::make('count_date')->label('Count date')->required()->maxDate(now()),
                TextInput::make('search')
                    ->label('Find')
                    ->placeholder(__('SKU, name or size'))
                    ->live(debounce: 400),
            ])
            ->statePath('data');
    }

    /** @return Collection<int, object{id: int, sku: string, name: string, tire_size: ?string, wac: string, system: int}> */
    public function getRows(): Collection
    {
        $warehouseId = $this->data['warehouse_id'] ?? null;
        if (! $warehouseId) {
            return collect();
        }
        $search = trim((string) ($this->data['search'] ?? ''));

        return Product::query()
            ->where('active', true)
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%")->orWhere('tire_size', 'like', "%{$search}%")))
            ->leftJoin('stock_levels', fn ($join) => $join->on('stock_levels.product_id', '=', 'products.id')->where('stock_levels.warehouse_id', $warehouseId))
            ->orderBy('products.sku')
            ->get(['products.id', 'products.sku', 'products.name', 'products.tire_size', 'products.buy_price_wac', DB::raw('coalesce(stock_levels.qty_on_hand, 0) as system_qty')])
            ->map(fn (Product $p) => (object) [
                'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'tire_size' => $p->tire_size,
                'wac' => $p->buy_price_wac, 'system' => (int) $p->system_qty,
            ]);
    }

    /** @return array{lines: int, units: int, value: string} variance over every counted line, filtered out or not */
    public function getSummary(): array
    {
        $warehouseId = $this->data['warehouse_id'] ?? null;
        $counted = collect(array_keys($this->counts))->filter(fn ($id) => $this->countedFor((int) $id) !== null)->values();
        $summary = ['lines' => 0, 'units' => 0, 'value' => MoneyMath::round(0)];
        if (! $warehouseId || $counted->isEmpty()) {
            return $summary;
        }

        $system = StockLevel::query()->where('warehouse_id', $warehouseId)->whereIn('product_id', $counted)->pluck('qty_on_hand', 'product_id');
        $wac = Product::query()->whereIn('id', $counted)->pluck('buy_price_wac', 'id');
        $values = [];
        foreach ($counted as $id) {
            $delta = $this->countedFor((int) $id) - (int) ($system[$id] ?? 0);
            if ($delta !== 0) {
                $summary['lines']++;
                $summary['units'] += $delta;
                $values[] = MoneyMath::mul($wac[$id] ?? 0, $delta);
            }
        }
        $summary['value'] = MoneyMath::sum($values);

        return $summary;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('commit')
                ->label('Commit adjustments')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->requiresConfirmation()
                ->modalDescription(__('Posts one adjustment movement per counted line that differs from the system quantity.'))
                ->action(fn () => $this->commit()),
        ];
    }

    public function commit(): void
    {
        $state = $this->form->getState();
        $warehouseId = (int) $state['warehouse_id'];
        $note = 'Stock opname '.Carbon::parse($state['count_date'])->format('Y-m-d');
        $counted = collect($this->counts)
            ->map(fn ($v, $productId) => $this->countedFor((int) $productId))
            ->filter(fn ($v) => $v !== null);

        if ($counted->isEmpty()) {
            Notification::make()->title('Nothing counted yet')->body('Type the counted quantity next to each product, then commit.')->warning()->send();

            return;
        }

        $ledger = app(StockLedgerInterface::class);
        $summary = DB::transaction(function () use ($counted, $warehouseId, $note, $ledger) {
            $summary = ['lines' => 0, 'plus' => 0, 'minus' => 0];
            foreach ($counted as $productId => $qty) {
                $system = (int) StockLevel::query()->where(['product_id' => $productId, 'warehouse_id' => $warehouseId])->lockForUpdate()->value('qty_on_hand');
                $delta = $qty - $system;
                if ($delta === 0) {
                    continue;
                }
                $ledger->adjustStock((int) $productId, $warehouseId, $delta, 'adjustment', $note);
                $summary['lines']++;
                $summary[$delta > 0 ? 'plus' : 'minus'] += abs($delta);
            }

            return $summary;
        });

        $this->counts = [];
        Notification::make()
            ->title($summary['lines'] === 0 ? 'Count matches the system' : "{$summary['lines']} adjustments posted")
            ->body($summary['lines'] === 0 ? 'No movement was needed.' : "+{$summary['plus']} / −{$summary['minus']} units · {$note}")
            ->success()
            ->send();
        if ($summary['lines'] > 0) {
            $this->dispatch('kairos:celebrate');
        }
    }

    private function countedFor(int $productId): ?int
    {
        $value = $this->counts[$productId] ?? null;

        return is_numeric($value) && (int) $value >= 0 ? (int) $value : null;
    }
}
