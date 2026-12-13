<?php

namespace App\Filament\Resources\Payments\Schemas;

use App\Enums\InvoiceStatus;
use App\Filament\Resources\Invoices\InvoiceActions;
use App\Models\Invoice;
use App\Support\MoneyMath;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class PaymentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Payment')
                ->columns(2)
                ->schema([
                    Select::make('invoice_id')
                        ->label('Invoice')
                        ->relationship('invoice', 'invoice_number', fn (Builder $query) => $query
                            ->with('customer')
                            ->whereIn('status', array_map(fn (InvoiceStatus $s) => $s->value, InvoiceStatus::open())))
                        ->getOptionLabelFromRecordUsing(fn (Invoice $i) => "{$i->invoice_number} · {$i->customer->name} · ".MoneyMath::idr($i->balanceDue()).' due')
                        ->searchable(['invoice_number'])
                        ->preload()
                        ->required()
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set) {
                            $invoice = $state ? Invoice::query()->find($state) : null;
                            $set('amount', $invoice?->balanceDue());
                        })
                        ->columnSpanFull(),
                    ...InvoiceActions::paymentFields(),
                    Textarea::make('notes')->rows(2)->columnSpanFull(),
                ]),
        ]);
    }
}
