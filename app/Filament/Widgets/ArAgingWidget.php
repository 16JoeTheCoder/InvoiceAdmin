<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\MoneyMath;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Route;

class ArAgingWidget extends TableWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    protected static ?int $sort = 5;

    protected int|string|array $columnSpan = 'full';

    public const BUCKETS = ['d0_30' => '0–30 days', 'd31_60' => '31–60', 'd61_90' => '61–90', 'd90_plus' => '90+'];

    public function table(Table $table): Table
    {
        $money = fn (string $name, string $label) => TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(fn ($state) => MoneyMath::isZero($state) ? '—' : MoneyMath::idr($state))
            ->alignEnd()
            ->extraAttributes(['class' => 'kairos-num']);

        return $table
            ->heading(__('Receivables aging'))
            ->description(__('Open invoices by days past due, per customer'))
            ->records(fn (): array => $this->agingRows())
            ->paginated(false)
            ->columns([
                TextColumn::make('customer')->label('Customer')->wrap(),
                TextColumn::make('invoices')->label('Invoices')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                ...array_map(fn ($key, $label) => $money($key, $label), array_keys(self::BUCKETS), self::BUCKETS),
                $money('total', 'Total')->weight('semibold'),
            ])
            ->emptyStateHeading(__('No open receivables'))
            ->emptyStateDescription(__('Every finalized invoice is paid.'))
            ->emptyStateActions([
                Action::make('invoices')
                    ->label('View invoices')
                    ->url(fn () => route('filament.admin.resources.invoices.index'))
                    ->visible(fn () => Route::has('filament.admin.resources.invoices.index')),
            ]);
    }

    /** @return array<int|string, array<string, mixed>> keyed by customer id, largest balance first */
    public function agingRows(): array
    {
        $today = now()->startOfDay();
        $rows = [];

        Invoice::query()
            ->with('customer:id,name')
            ->whereIn('status', InvoiceStatus::open())
            ->get(['id', 'customer_id', 'due_date', 'grand_total', 'paid_amount'])
            ->each(function (Invoice $invoice) use (&$rows, $today) {
                $balance = MoneyMath::sub($invoice->grand_total, $invoice->paid_amount);
                if (! MoneyMath::gt($balance, '0')) {
                    return;
                }
                $days = $invoice->due_date ? (int) $invoice->due_date->startOfDay()->diffInDays($today, false) : 0;
                $bucket = match (true) {
                    $days > 90 => 'd90_plus',
                    $days > 60 => 'd61_90',
                    $days > 30 => 'd31_60',
                    default => 'd0_30',
                };
                $row = $rows[$invoice->customer_id] ??= [
                    'customer' => $invoice->customer?->name ?? '—',
                    'invoices' => 0,
                    'd0_30' => '0.00', 'd31_60' => '0.00', 'd61_90' => '0.00', 'd90_plus' => '0.00', 'total' => '0.00',
                ];
                $row['invoices']++;
                $row[$bucket] = MoneyMath::add($row[$bucket], $balance);
                $row['total'] = MoneyMath::add($row['total'], $balance);
                $rows[$invoice->customer_id] = $row;
            });

        uasort($rows, fn ($a, $b) => MoneyMath::compare($b['total'], $a['total']));

        return $rows;
    }
}
