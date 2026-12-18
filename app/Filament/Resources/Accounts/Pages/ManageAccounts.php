<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use Database\Seeders\ChartOfAccountsSeeder;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageAccounts extends ManageRecords
{
    protected static string $resource = AccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('seedChart')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('accounting.create'))
                ->label('Load standard chart')
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription(__('Adds any missing SAK-EMKM system accounts. Existing accounts keep their balances.'))
                ->action(function () {
                    (new ChartOfAccountsSeeder)->run();
                    Notification::make()->title('Standard chart loaded')->success()->send();
                }),
            CreateAction::make(),
        ];
    }
}
