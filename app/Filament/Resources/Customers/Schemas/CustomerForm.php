<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Contracts\CustomFieldRendererInterface;
use App\Contracts\ModuleRegistryInterface;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        $needsTin = fn (Get $get): bool => $get('id_type') === 'TIN' && (bool) $get('is_taxable');

        return $schema->components([
            Section::make('Customer')
                ->columns(3)
                ->schema([
                    TextInput::make('code')->required()->maxLength(30)->unique(ignoreRecord: true),
                    TextInput::make('name')->required()->maxLength(255)->columnSpan(2),
                    Select::make('type')
                        ->options(['b2b' => 'B2B (dealer, fleet, workshop)', 'b2c' => 'B2C (retail)'])
                        ->default('b2b')->required()->native(false),
                    TextInput::make('phone')->tel()->helperText(__('Used for WhatsApp invoice sharing.')),
                    TextInput::make('email')->email(),
                    Textarea::make('address')->rows(2)->columnSpanFull(),
                ]),

            Section::make('Tax identity (Coretax)')
                ->columns(3)
                ->schema([
                    Toggle::make('is_taxable')->label('PKP buyer / charge PPN')->default(true)->live()->inline(false),
                    Select::make('id_type')
                        ->label('ID type')
                        ->options(['TIN' => 'TIN (NPWP)', 'NIK' => 'NIK', 'PASSPORT' => 'Passport'])
                        ->default('TIN')->required()->live()->native(false),
                    TextInput::make('id_number')
                        ->label(fn (Get $get) => $get('id_type') === 'PASSPORT' ? 'Passport number' : 'NIK')
                        ->visible(fn (Get $get) => in_array($get('id_type'), ['NIK', 'PASSPORT'], true))
                        ->required(fn (Get $get) => in_array($get('id_type'), ['NIK', 'PASSPORT'], true))
                        ->rules(fn (Get $get) => $get('id_type') === 'NIK' ? ['regex:/^\d{16}$/'] : ['max:30'])
                        ->validationMessages(['regex' => 'NIK must be exactly 16 digits.'])
                        ->extraFieldWrapperAttributes(['class' => 'kairos-code']),
                    TextInput::make('npwp_16')
                        ->label('NPWP (16 digits)')
                        ->visible(fn (Get $get) => $get('id_type') === 'TIN')
                        ->required($needsTin)
                        ->regex('/^\d{16}$/')
                        ->validationMessages([
                            'regex' => 'NPWP must be exactly 16 digits, numbers only (no dots or dashes).',
                            'required' => 'NPWP is required for taxable TIN buyers.',
                        ])
                        ->extraFieldWrapperAttributes(['class' => 'kairos-code']),
                    TextInput::make('nitku_22')
                        ->label('NITKU (22 digits)')
                        ->helperText(__('NPWP + 6-digit branch code, e.g. …000000 for head office.'))
                        ->visible(fn (Get $get) => $get('id_type') === 'TIN')
                        ->required($needsTin)
                        ->regex('/^\d{22}$/')
                        ->validationMessages([
                            'regex' => 'NITKU must be exactly 22 digits, numbers only.',
                            'required' => 'NITKU is required for taxable TIN buyers.',
                        ])
                        ->extraFieldWrapperAttributes(['class' => 'kairos-code']),
                ]),

            Section::make('Commercial terms')
                ->columns(4)
                ->schema([
                    TextInput::make('payment_terms_days')->label('Terms (days)')->numeric()->minValue(0)->default(30)->required(),
                    TextInput::make('credit_limit')
                        ->numeric()->minValue(0)->default(0)->prefix('Rp')
                        ->helperText(__('0 = no limit')),
                    Select::make('price_list_id')
                        ->relationship('priceList', 'name')
                        ->visible(fn () => app(ModuleRegistryInterface::class)->isEnabled('price_lists'))
                        ->preload()->native(false),
                    Select::make('sales_rep_id')->label('Sales rep')->relationship('salesRep', 'name')->searchable()->preload(),
                ]),

            ...app(CustomFieldRendererInterface::class)->getFormComponentsForEntity('customer'),
        ])->columns(1);
    }
}
