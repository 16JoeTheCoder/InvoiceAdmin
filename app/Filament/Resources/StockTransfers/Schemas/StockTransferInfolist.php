<?php

namespace App\Filament\Resources\StockTransfers\Schemas;

use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Models\StockTransferItem;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontFamily;

class StockTransferInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Group::make([
                    Section::make('Transfer')
                        ->columns(4)
                        ->schema([
                            TextEntry::make('number'),
                            TextEntry::make('status')
                                ->badge()
                                ->formatStateUsing(fn (?string $state) => StockTransferResource::statusLabel($state))
                                ->color(fn (?string $state) => StockTransferResource::statusColor($state)),
                            TextEntry::make('fromWarehouse.name')->label('From'),
                            TextEntry::make('toWarehouse.name')->label('To'),
                            TextEntry::make('transfer_date')->label('Date')->date('d M Y'),
                            TextEntry::make('shipped_at')->label('Shipped')->dateTime('d M Y H:i')->placeholder(__('—')),
                            TextEntry::make('received_at')->label('Received')->dateTime('d M Y H:i')->placeholder(__('—')),
                            TextEntry::make('notes')->placeholder(__('—')),
                        ]),
                    Section::make('Lines')
                        ->description('Velocity = days the destination stock lasts at its last-30-day invoiced rate.')
                        ->schema([
                            RepeatableEntry::make('items')
                                ->hiddenLabel()
                                ->table([
                                    TableColumn::make('SKU'),
                                    TableColumn::make('Product'),
                                    TableColumn::make('DOT'),
                                    TableColumn::make('Qty')->alignment(Alignment::End),
                                    TableColumn::make('Velocity')->alignment(Alignment::End),
                                ])
                                ->schema([
                                    TextEntry::make('product.sku')->fontFamily(FontFamily::Mono),
                                    TextEntry::make('product.name'),
                                    TextEntry::make('batch.dot_code')->fontFamily(FontFamily::Mono)->placeholder(__('—')),
                                    TextEntry::make('qty')->numeric()->alignEnd()->extraAttributes(['class' => 'kairos-num']),
                                    TextEntry::make('velocity')
                                        ->state(fn (StockTransferItem $record, $livewire) => StockTransferResource::daysOfStock(
                                            $record->product_id,
                                            $livewire->getRecord()->to_warehouse_id,
                                        ))
                                        ->alignEnd()
                                        ->extraAttributes(['class' => 'kairos-num']),
                                ]),
                        ]),
                ])->extraAttributes(['data-gsap' => 'stagger']),
            ]);
    }
}
