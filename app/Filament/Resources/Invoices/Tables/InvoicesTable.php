<?php

namespace App\Filament\Resources\Invoices\Tables;

use App\Contracts\CustomFieldRendererInterface;
use App\Enums\InvoiceStatus;
use App\Filament\Resources\Invoices\InvoiceActions;
use App\Filament\Support\Money;
use App\Models\Invoice;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Support\Icons\Heroicon;
use Filament\Support\Enums\FontFamily;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('invoice_number')->label('Invoice')->searchable()->sortable()->fontFamily(FontFamily::Mono),
                TextColumn::make('customer.name')->label('Customer')->searchable()->limit(40),
                TextColumn::make('issue_date')->label('Issued')->date('d M Y')->sortable(),
                TextColumn::make('due_date')->label('Due')->date('d M Y')->sortable(),
                TextColumn::make('status')->badge()->sortable(),
                Money::column('grand_total', 'Total'),
                Money::column('balance', 'Balance')
                    ->state(fn (Invoice $record) => $record->status === InvoiceStatus::Void ? '0' : $record->balanceDue())
                    ->sortable(false),
                TextColumn::make('trx_code')->label('Kode')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('nsfp_status')->label('Coretax')->badge()->toggleable(isToggledHiddenByDefault: true),
                ...app(CustomFieldRendererInterface::class)->getTableColumnsForEntity('invoice'),
            ])
            ->filters([
                SelectFilter::make('customer_id')->label('Customer')->relationship('customer', 'name')->searchable()->preload(),
                SelectFilter::make('status')->options(InvoiceStatus::class),
            ])
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make('quickView')->label('Quick view')->icon(Heroicon::OutlinedEye)->slideOver()->url(null),
                    ViewAction::make(),
                    EditAction::make(),
                    ...InvoiceActions::all(),
                ]),
            ])
            ->emptyStateHeading(__('No invoices here'))
            ->emptyStateDescription(__('Draft an invoice, then finalize it to deduct stock and open the receivable.'))
            ->emptyStateActions([CreateAction::make()->label('Create first invoice')]);
    }
}
