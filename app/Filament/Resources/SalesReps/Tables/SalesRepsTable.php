<?php

namespace App\Filament\Resources\SalesReps\Tables;

use App\Filament\Support\Money;
use App\Support\MoneyMath as M;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class SalesRepsTable
{
    public static function configure(Table $table): Table
    {
        $period = now()->format('Y-m');

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user')->withSum([
                'commissions as accrued_this_month' => fn ($q) => $q->where('period', $period)->where('status', 'accrued'),
                'commissions as approved_this_month' => fn ($q) => $q->where('period', $period)->where('status', 'approved'),
            ], 'amount'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('user.name')->label('Login')->toggleable(),
                TextColumn::make('commission_type')->label('Rate')
                    ->formatStateUsing(fn (string $state, $record) => $state === 'tiered'
                        ? 'Tiered ('.count($record->commission_tiers_json ?? []).' tiers)'
                        : M::round($record->commission_rate).'% flat')
                    ->extraAttributes(['class' => 'kairos-num']),
                Money::column('accrued_this_month', 'Accrued this month'),
                Money::column('approved_this_month', 'Approved this month'),
                IconColumn::make('active')->boolean(),
            ])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No sales reps yet</span>'))
            ->emptyStateDescription(__('Add a rep with a flat or tiered rate; commissions accrue when their invoices are paid.'))
            ->emptyStateActions([CreateAction::make()->label('Add first sales rep')]);
    }
}
