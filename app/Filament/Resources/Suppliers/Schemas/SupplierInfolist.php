<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;

class SupplierInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('code')->fontFamily(FontFamily::Mono),
                        TextEntry::make('name'),
                        TextEntry::make('country'),
                        TextEntry::make('npwp_16')->label('NPWP')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                        TextEntry::make('nitku_22')->label('NITKU')->fontFamily(FontFamily::Mono)->placeholder(__('-')),
                        TextEntry::make('currency'),
                        TextEntry::make('payment_terms_days')->label('Payment terms')->suffix(' days'),
                        TextEntry::make('email')->label('Email address')->placeholder(__('-')),
                        TextEntry::make('phone')->placeholder(__('-')),
                        TextEntry::make('address')->placeholder(__('-'))->columnSpanFull(),
                        IconEntry::make('active')->boolean(),
                    ]),
            ]);
    }
}
