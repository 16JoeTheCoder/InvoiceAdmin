<?php

namespace App\Filament\Resources\Payments\Tables;

use App\Filament\Support\Money;
use App\Models\Payment;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentsTable
{
    public const METHODS = ['bank_transfer' => 'Bank transfer', 'cash' => 'Cash', 'giro' => 'Giro / cheque', 'other' => 'Other'];

    public static function configure(Table $table, bool $showInvoice = true): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('invoice.customer'))
            ->defaultSort('payment_date', 'desc')
            ->columns([
                TextColumn::make('payment_date')->label('Date')->date('d M Y')->sortable(),
                TextColumn::make('invoice.invoice_number')->label('Invoice')->searchable()->fontFamily(FontFamily::Mono)->visible($showInvoice),
                TextColumn::make('invoice.customer.name')->label('Customer')->searchable()->visible($showInvoice),
                Money::column('amount', 'Amount', summarize: true),
                TextColumn::make('method')->formatStateUsing(fn (string $state) => self::METHODS[$state] ?? $state),
                TextColumn::make('bank_ref')->label('Reference')->searchable()->limit(30)->placeholder(__('-')),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'confirmed' ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('method')->options(self::METHODS),
            ])
            ->recordActions([
                Action::make('kwitansi')
                    ->label('Kwitansi')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->action(fn (Payment $record) => Pdf::download(
                        'pdf.kwitansi',
                        ['invoice' => $record->invoice, 'payment' => $record, 'amount' => (string) $record->amount],
                        Pdf::filename($record->invoice->invoice_number.'-'.$record->id, 'Kwitansi'),
                    )),
            ])
            ->emptyStateHeading(__('No payments recorded'))
            ->emptyStateDescription(__('Payments appear here when you record them on an invoice or reconcile a KlikBCA mutation.'))
            ->emptyStateActions($showInvoice ? [CreateAction::make()->label('Record first payment')] : []);
    }
}
