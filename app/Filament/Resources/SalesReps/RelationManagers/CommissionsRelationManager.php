<?php

namespace App\Filament\Resources\SalesReps\RelationManagers;

use App\Filament\Support\Money;
use App\Models\CommissionLedger;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class CommissionsRelationManager extends RelationManager
{
    protected static string $relationship = 'commissions';

    protected static ?string $title = 'Commission ledger';

    public const STATUS_COLORS = ['accrued' => 'warning', 'approved' => 'info', 'paid' => 'success'];

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('invoice'))
            ->defaultSort('period', 'desc')
            ->columns([
                TextColumn::make('period')->sortable()->extraAttributes(['class' => 'kairos-num']),
                TextColumn::make('invoice.invoice_number')->label('Invoice')->searchable()->fontFamily('mono'),
                Money::column('base_amount', 'DPP base'),
                TextColumn::make('rate')->suffix('%')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                Money::column('amount', 'Commission', summarize: true),
                TextColumn::make('status')->badge()->color(fn (string $state) => self::STATUS_COLORS[$state] ?? 'gray')
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                TextColumn::make('approved_at')->label('Approved')->dateTime('d M Y H:i')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('period')
                    ->options(fn () => $this->getOwnerRecord()->commissions()->distinct()->orderByDesc('period')->pluck('period', 'period'))
                    ->default(now()->format('Y-m')),
                SelectFilter::make('status')->options(['accrued' => 'Accrued', 'approved' => 'Approved', 'paid' => 'Paid']),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('approve')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                        ->label('Approve')
                        ->icon(Heroicon::OutlinedCheck)
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => $this->moveCommissions($records, 'accrued', 'approved'))
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('markPaid')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.edit'))
                        ->label('Mark paid (monthly payout)')
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->requiresConfirmation()
                        ->action(fn (Collection $records) => $this->moveCommissions($records, 'approved', 'paid'))
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->emptyStateHeading(__('No commissions for this filter'))
            ->emptyStateDescription(__('Commissions accrue when this rep\'s invoices are fully paid.'));
    }

    /** @param Collection<int, CommissionLedger> $records */
    private function moveCommissions(Collection $records, string $from, string $to): void
    {
        $ids = $records->where('status', $from)->pluck('id');
        $changes = ['status' => $to] + ($to === 'approved' ? ['approved_at' => now()] : []);
        CommissionLedger::query()->whereKey($ids)->update($changes);

        $skipped = $records->count() - $ids->count();
        Notification::make()
            ->title("{$ids->count()} commissions marked {$to}")
            ->body($skipped > 0 ? "{$skipped} skipped: only {$from} rows can be marked {$to}." : null)
            ->success()
            ->send();
    }
}
