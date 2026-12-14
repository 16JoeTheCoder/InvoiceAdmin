<?php

namespace App\Filament\Pages;

use App\Enums\TrxCode;
use App\Models\CompanySetting;
use App\Support\NavGroup;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** @property-read Schema $form */
class CompanySettingsPage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Admin');
    }

    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Company';

    protected static ?string $title = 'Company settings';

    protected static ?string $slug = 'settings/company';

    protected static ?int $navigationSort = 30;

    protected string $view = 'filament.pages.company-settings-page';

    protected const FIELDS = [
        'name', 'npwp_16', 'nitku_22', 'address', 'phone', 'email', 'logo_path',
        'bank_name', 'bank_account', 'bank_holder', 'default_trx_code', 'invoice_prefix', 'sj_prefix',
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(CompanySetting::current()->only(self::FIELDS));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Identity')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label('Legal name')->required()->maxLength(255),
                        FileUpload::make('logo_path')
                            ->label('Logo')
                            ->disk('public')->directory('branding')->visibility('public')
                            ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048),
                        TextInput::make('npwp_16')
                            ->label('NPWP (16 digits)')
                            ->regex('/^\d{16}$/')
                            ->validationMessages(['regex' => 'NPWP must be exactly 16 digits, numbers only — drop dots and dashes.'])
                            ->extraInputAttributes(['class' => 'kairos-code', 'inputmode' => 'numeric']),
                        TextInput::make('nitku_22')
                            ->label('NITKU (22 digits)')
                            ->regex('/^\d{22}$/')
                            ->validationMessages(['regex' => 'NITKU must be exactly 22 digits — usually the NPWP followed by a 6-digit branch code (000000 for head office).'])
                            ->extraInputAttributes(['class' => 'kairos-code', 'inputmode' => 'numeric']),
                        Textarea::make('address')->rows(3)->columnSpanFull(),
                        TextInput::make('phone')->tel()->maxLength(50),
                        TextInput::make('email')->email()->maxLength(255),
                    ]),
                Section::make('Bank account on invoices')
                    ->columns(3)
                    ->schema([
                        TextInput::make('bank_name')->label('Bank')->placeholder(__('BCA'))->maxLength(100),
                        TextInput::make('bank_account')->label('Account number')->maxLength(50)->extraInputAttributes(['class' => 'kairos-code']),
                        TextInput::make('bank_holder')->label('Account holder')->maxLength(255),
                    ]),
                Section::make('Tax & numbering defaults')
                    ->columns(3)
                    ->schema([
                        Select::make('default_trx_code')->label('Default Faktur Pajak code')->options(TrxCode::class)->required(),
                        TextInput::make('invoice_prefix')->label('Invoice prefix')->required()->maxLength(10),
                        TextInput::make('sj_prefix')->label('Surat Jalan prefix')->required()->maxLength(10),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        if (($state['default_trx_code'] ?? null) instanceof TrxCode) {
            $state['default_trx_code'] = $state['default_trx_code']->value;
        }

        CompanySetting::current()->update(collect($state)->only(self::FIELDS)->all());

        Notification::make()->title('Company settings saved')->success()->send();
    }
}
