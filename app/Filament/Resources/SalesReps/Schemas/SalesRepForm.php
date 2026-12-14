<?php

namespace App\Filament\Resources\SalesReps\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class SalesRepForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Sales rep')
                ->columns(3)
                ->schema([
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('email')->email()->maxLength(255),
                    TextInput::make('phone')->tel()->maxLength(30),
                    Select::make('user_id')->label('Login user')->relationship('user', 'name')->searchable()->preload(),
                    Toggle::make('active')->default(true)->inline(false),
                ]),

            Section::make('Commission')
                ->description('Accrued automatically when an invoice is fully paid, on its DPP.')
                ->schema([
                    ToggleButtons::make('commission_type')
                        ->label('Rate type')
                        ->options(['flat' => 'Flat rate', 'tiered' => 'Tiered by monthly sales'])
                        ->default('flat')
                        ->inline()
                        ->required()
                        ->live(),
                    TextInput::make('commission_rate')
                        ->label('Rate')
                        ->numeric()->minValue(0)->maxValue(100)->suffix('%')->default('0')
                        ->extraInputAttributes(['class' => 'kairos-num'])
                        ->visible(fn (Get $get) => $get('commission_type') !== 'tiered'),
                    Repeater::make('commission_tiers_json')
                        ->label('Tiers')
                        ->helperText(__('The rep\'s paid DPP this month (including the invoice being accrued) picks the highest tier it reaches.'))
                        ->table([
                            TableColumn::make('From month-to-date DPP')->markAsRequired(),
                            TableColumn::make('Rate')->markAsRequired(),
                        ])
                        ->schema([
                            TextInput::make('min')->numeric()->minValue(0)->prefix('Rp')->required()
                                ->extraInputAttributes(['class' => 'kairos-num']),
                            TextInput::make('rate')->numeric()->minValue(0)->maxValue(100)->suffix('%')->required()
                                ->extraInputAttributes(['class' => 'kairos-num']),
                        ])
                        ->default([['min' => '0', 'rate' => '1']])
                        ->minItems(1)
                        ->addActionLabel('Add tier')
                        ->visible(fn (Get $get) => $get('commission_type') === 'tiered'),
                ]),
        ]);
    }
}
