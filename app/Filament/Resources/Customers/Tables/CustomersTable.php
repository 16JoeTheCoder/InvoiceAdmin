<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Contracts\CustomFieldRendererInterface;
use App\Enums\InvoiceStatus;
use App\Filament\Support\Money;
use App\Models\Customer;
use App\Support\MoneyMath;
use App\Services\CommercialFlowService;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        $open = fn (Builder $query) => $query->whereIn('status', array_map(fn (InvoiceStatus $s) => $s->value, InvoiceStatus::open()));

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withSum(['invoices as open_grand_total' => $open], 'grand_total')
                ->withSum(['invoices as open_paid_amount' => $open], 'paid_amount'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->searchable()->sortable()->fontFamily(FontFamily::Mono),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state) => strtoupper($state)),
                TextColumn::make('npwp_16')->label('NPWP')->searchable()->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                TextColumn::make('phone')->toggleable(),
                TextColumn::make('payment_terms_days')->label('Terms')->suffix(' d')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                Money::column('credit_limit', 'Credit limit')->toggleable(),
                Money::column('outstanding_ar', 'Outstanding AR')
                    ->state(fn (Customer $record) => MoneyMath::sub((string) ($record->open_grand_total ?? 0), (string) ($record->open_paid_amount ?? 0)))
                    ->sortable(false),
                ...app(CustomFieldRendererInterface::class)->getTableColumnsForEntity('customer'),
            ])
            ->filters([
                SelectFilter::make('type')->options(['b2b' => 'B2B', 'b2c' => 'B2C']),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('statement')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('customers.view'))
                    ->label('Statement')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->schema([
                        DatePicker::make('from')->default(now()->subMonths(3)->startOfMonth())->required(),
                        DatePicker::make('to')->default(now())->required()->afterOrEqual('from'),
                    ])
                    ->action(fn (Customer $record, array $data) => response()->streamDownload(
                        fn () => print app(CommercialFlowService::class)->statementPdf($record, Carbon::parse($data['from']), Carbon::parse($data['to'])),
                        Pdf::filename($record->code, 'Statement'),
                    )),
            ])
            ->emptyStateHeading(__('No customers yet'))
            ->emptyStateDescription(__('Add a dealer or retail buyer to start invoicing.'))
            ->emptyStateActions([CreateAction::make()->label('Add first customer')]);
    }
}
