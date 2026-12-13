<?php

namespace App\Filament\Support;

use App\Support\MoneyMath;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;

/** Frozen helpers so every money figure renders as `Rp 1.250.000`, right-aligned, tabular. */
final class Money
{
    public static function column(string $name, ?string $label = null, bool $summarize = false): TextColumn
    {
        $column = TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(fn ($state) => MoneyMath::idr($state))
            ->alignEnd()
            ->sortable()
            ->extraAttributes(['class' => 'kairos-num']);

        if ($summarize) {
            $column->summarize(Sum::make()->formatStateUsing(fn ($state) => MoneyMath::idr((string) $state))->label(''));
        }

        return $column;
    }

    public static function entry(string $name, ?string $label = null): TextEntry
    {
        return TextEntry::make($name)
            ->label($label)
            ->formatStateUsing(fn ($state) => MoneyMath::idr($state))
            ->extraAttributes(['class' => 'kairos-num']);
    }
}
