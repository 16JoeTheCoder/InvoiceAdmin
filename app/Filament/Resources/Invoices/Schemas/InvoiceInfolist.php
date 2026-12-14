<?php

namespace App\Filament\Resources\Invoices\Schemas;

use App\Enums\TrxCode;
use App\Filament\Support\Money;
use App\Models\Invoice;
use App\Services\TerbilangService;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class InvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()
                ->columns(4)
                ->schema([
                    TextEntry::make('invoice_number')->label('Invoice no.')->fontFamily(FontFamily::Mono)->copyable(),
                    TextEntry::make('customer.name')->label('Customer'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('trx_code')->label('Kode transaksi'),
                    TextEntry::make('issue_date')->label('Issue date')->date('d M Y'),
                    TextEntry::make('due_date')->label('Due date')->date('d M Y'),
                    TextEntry::make('warehouse.name')->label('Warehouse'),
                    TextEntry::make('salesRep.name')->label('Sales rep')->placeholder(__('-')),
                    TextEntry::make('customer.npwp_16')->label('Buyer NPWP')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                    TextEntry::make('customer.nitku_22')->label('Buyer NITKU')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                    TextEntry::make('nsfp_status')->label('Coretax')->badge(),
                    TextEntry::make('finalized_at')->label('Finalized')->dateTime('d M Y H:i')->placeholder(__('Draft')),
                ]),

            Section::make('Lines')
                ->schema([
                    RepeatableEntry::make('items')
                        ->hiddenLabel()
                        ->columns(6)
                        ->schema([
                            TextEntry::make('product.name')
                                ->label('Product')
                                ->formatStateUsing(fn ($state, $record) => "{$record->product->sku} · {$state}")
                                ->columnSpan(2),
                            TextEntry::make('batch.dot_code')->label('DOT')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                            TextEntry::make('qty')->label('Qty')->extraAttributes(['class' => 'kairos-num']),
                            Money::entry('unit_price', 'Unit price'),
                            Money::entry('line_total', 'Amount'),
                        ]),
                ]),

            Grid::make(2)->schema([
                Section::make()
                    ->schema([
                        TextEntry::make('terbilang')
                            ->label('Terbilang')
                            ->state(fn (Invoice $record) => ucfirst(app(TerbilangService::class)->spell((string) $record->grand_total)))
                            ->extraAttributes(['style' => 'font-style: italic']),
                        TextEntry::make('notes')->placeholder(__('No notes')),
                        TextEntry::make('warnings_json')
                            ->label('Checks')
                            ->visible(fn (Invoice $record) => filled($record->warnings_json))
                            ->state(fn (Invoice $record) => collect($record->warnings_json ?? [])->pluck('message')->all())
                            ->badge()
                            ->color('warning'),
                    ]),
                Section::make()
                    ->extraAttributes(['data-gsap' => 'stagger'])
                    ->schema([
                        Money::entry('subtotal', 'Subtotal')->inlineLabel(),
                        Money::entry('discount_total', 'Diskon')->inlineLabel(),
                        Money::entry('dpp_tax_base', 'DPP')->inlineLabel(),
                        Money::entry('other_tax_base')
                            ->label(fn (Invoice $record) => $record->trx_code === TrxCode::Full ? 'DPP (full base)' : 'DPP Nilai Lain 11/12')
                            ->inlineLabel(),
                        Money::entry('vat_amount')
                            ->label(fn (Invoice $record) => 'PPN '.rtrim(rtrim((string) $record->vat_rate, '0'), '.').'%')
                            ->inlineLabel(),
                        Money::entry('rounding_adjustment', 'Rounding')
                            ->inlineLabel()
                            ->visible(fn (Invoice $record) => (float) $record->rounding_adjustment != 0.0),
                        Money::entry('grand_total', 'Grand Total')
                            ->inlineLabel()
                            ->weight('semibold')
                            ->extraAttributes(['class' => 'kairos-num kairos-ledger-total']),
                        Money::entry('paid_amount', 'Paid')->inlineLabel(),
                        Money::entry('balance_due', 'Balance due')
                            ->state(fn (Invoice $record) => $record->balanceDue())
                            ->inlineLabel()
                            ->weight('semibold'),
                    ]),
            ]),
        ]);
    }
}
