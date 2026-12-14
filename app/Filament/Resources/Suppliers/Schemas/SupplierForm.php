<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SupplierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Supplier')
                    ->columns(2)
                    ->schema([
                        TextInput::make('code')->required()->maxLength(32)->unique(ignoreRecord: true)
                            ->placeholder(__('KUMHO-KR'))->extraInputAttributes(['class' => 'font-mono']),
                        TextInput::make('name')->required()->maxLength(255),
                        TextInput::make('country')->label('Country (ISO)')->required()->default('ID')->length(2)
                            ->live(onBlur: true)->dehydrateStateUsing(fn (?string $state) => strtoupper((string) $state)),
                        TextInput::make('currency')->required()->default('IDR')->length(3)
                            ->dehydrateStateUsing(fn (?string $state) => strtoupper((string) $state)),
                        TextInput::make('payment_terms_days')->label('Payment terms')->required()->numeric()->integer()->minValue(0)->default(30)->suffix('days'),
                        Toggle::make('active')->default(true)->inline(false),
                    ]),
                Section::make('Tax identity')
                    ->description('Needed for PPh 23 / Bukti Potong on domestic suppliers.')
                    ->columns(2)
                    ->visible(fn (Get $get) => strtoupper((string) $get('country')) === 'ID')
                    ->schema([
                        TextInput::make('npwp_16')->label('NPWP (16 digits)')->regex('/^\d{16}$/')
                            ->validationMessages(['regex' => 'NPWP must be 16 digits, no dots or dashes.'])
                            ->extraInputAttributes(['class' => 'font-mono']),
                        TextInput::make('nitku_22')->label('NITKU (22 digits)')->regex('/^\d{22}$/')
                            ->validationMessages(['regex' => 'NITKU must be 22 digits — NPWP plus the 6-digit branch suffix.'])
                            ->extraInputAttributes(['class' => 'font-mono']),
                    ]),
                Section::make('Contact')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('email')->label('Email address')->email(),
                        TextInput::make('phone')->tel(),
                        Textarea::make('address')->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }
}
