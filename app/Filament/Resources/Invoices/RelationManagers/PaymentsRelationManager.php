<?php

namespace App\Filament\Resources\Invoices\RelationManagers;

use App\Filament\Resources\Invoices\InvoiceActions;
use App\Filament\Resources\Payments\Tables\PaymentsTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return PaymentsTable::configure($table, showInvoice: false)
            ->headerActions([
                InvoiceActions::recordPayment()->record(fn () => $this->getOwnerRecord()),
            ])
            ->emptyStateHeading(__('No payments yet'))
            ->emptyStateDescription(__('Record a transfer, cash or giro payment against this invoice.'));
    }
}
