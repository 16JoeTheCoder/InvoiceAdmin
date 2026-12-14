<?php

namespace App\Filament\Resources\CreditNotes\Tables;

use App\Filament\Resources\CreditNotes\CreditNoteActions;
use App\Filament\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class CreditNotesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['customer', 'invoice']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('invoice.invoice_number')->label('Invoice')->searchable()->fontFamily('mono'),
                TextColumn::make('customer.name')->label('Customer')->searchable(),
                TextColumn::make('issue_date')->label('Date')->date('d M Y')->sortable(),
                TextColumn::make('reason')->limit(40)->toggleable(),
                TextColumn::make('status')->badge()
                    ->color(fn (string $state) => $state === 'posted' ? 'success' : 'gray')
                    ->formatStateUsing(fn (string $state) => ucfirst($state)),
                Money::column('grand_total', 'Credit total'),
            ])
            ->filters([
                SelectFilter::make('status')->options(['draft' => 'Draft', 'posted' => 'Posted']),
            ])
            ->recordActions([
                ActionGroup::make([EditAction::make(), CreditNoteActions::post(), CreditNoteActions::pdf(), DeleteAction::make()]),
            ])
            ->emptyStateHeading(new HtmlString('<span data-gsap="split">No credit notes yet</span>'))
            ->emptyStateDescription(__('Pick a finalized invoice to return goods and credit the customer.'))
            ->emptyStateActions([CreateAction::make()->label('Create first credit note')]);
    }
}
