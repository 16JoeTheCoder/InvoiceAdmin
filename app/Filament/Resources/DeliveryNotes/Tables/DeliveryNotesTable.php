<?php

namespace App\Filament\Resources\DeliveryNotes\Tables;

use App\Filament\Resources\DeliveryNotes\DeliveryNoteResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\DeliveryNote;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DeliveryNotesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('invoice.customer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Surat Jalan')->searchable()->sortable()->fontFamily(FontFamily::Mono),
                TextColumn::make('invoice.invoice_number')
                    ->label('Invoice')
                    ->searchable()
                    ->fontFamily(FontFamily::Mono)
                    ->url(fn (DeliveryNote $record) => InvoiceResource::getUrl('view', ['record' => $record->invoice_id])),
                TextColumn::make('invoice.customer.name')->label('Customer')->searchable()->limit(40),
                TextColumn::make('delivery_date')->label('Delivery')->date('d M Y')->sortable(),
                TextColumn::make('driver_name')->label('Driver')->placeholder(__('-')),
                TextColumn::make('vehicle_plate')->label('Plate')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => DeliveryNoteResource::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'delivered' => 'success',
                        'shipped' => 'info',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->options(DeliveryNoteResource::STATUSES),
            ])
            ->recordActions([
                Action::make('print')
                    ->label('Print')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->action(fn (DeliveryNote $record) => Pdf::download(
                        'pdf.surat-jalan',
                        ['note' => $record->load(['invoice.customer', 'invoice.items.product', 'invoice.items.batch'])],
                        Pdf::filename($record->number, 'SuratJalan'),
                    )),
                EditAction::make()->slideOver()->extraModalWindowAttributes(['data-gsap' => 'drawer']),
            ])
            ->emptyStateHeading(__('No Surat Jalan yet'))
            ->emptyStateDescription(__('Generate one from a finalized invoice to print the delivery note for the driver.'))
            ->emptyStateActions([
                Action::make('openInvoices')
                    ->label('Go to invoices')
                    ->url(fn () => InvoiceResource::getUrl('index', ['activeTab' => 'unpaid'])),
            ]);
    }
}
