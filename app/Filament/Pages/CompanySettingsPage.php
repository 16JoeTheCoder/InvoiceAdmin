<?php

namespace App\Filament\Pages;

use App\Enums\TrxCode;
use App\Models\CompanySetting;
use App\Models\Invoice;
use App\Support\InvoiceNumber;
use App\Support\NavGroup;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

/** @property-read Schema $form */
class CompanySettingsPage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;
    use InteractsWithSchemas;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('settings.manage');
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Company';

    protected static ?string $title = 'Company settings';

    protected static ?string $slug = 'settings/company';

    protected static ?int $navigationSort = 30;

    protected string $view = 'filament.pages.company-settings-page';

    public const FIELDS = [
        'name', 'npwp_16', 'nitku_22', 'address', 'phone', 'email', 'logo_path', 'favicon_path', 'brand_mark',
        'bank_name', 'bank_account', 'bank_holder', 'default_trx_code', 'sj_prefix',
        'invoice_number_pattern', 'invoice_number_reset', 'invoice_next_number',
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(CompanySetting::current()->only(self::FIELDS));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components(array_values(array_map(
            fn (array $s) => Section::make(__($s['label']))->columns($s['columns'])->schema($s['schema']),
            self::sections(),
        )));
    }

    /** Shared with the setup guide. @return array<string, array{label: string, columns: int, schema: array<int, mixed>}> */
    public static function sections(): array
    {
        return [
            'company' => ['label' => 'Company', 'columns' => 2, 'schema' => [
                TextInput::make('name')->label('Legal name')->required()->maxLength(255),
                TextInput::make('phone')->tel()->maxLength(50),
                Textarea::make('address')->rows(3),
                TextInput::make('email')->email()->maxLength(255),
            ]],
            'tax' => ['label' => 'Tax', 'columns' => 3, 'schema' => [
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
                Select::make('default_trx_code')->label('Default Faktur Pajak code')->options(TrxCode::class)->required(),
            ]],
            'bank' => ['label' => 'Bank account on invoices', 'columns' => 3, 'schema' => [
                TextInput::make('bank_name')->label('Bank')->placeholder(__('BCA'))->maxLength(100),
                TextInput::make('bank_account')->label('Account number')->maxLength(50)->extraInputAttributes(['class' => 'kairos-code']),
                TextInput::make('bank_holder')->label('Account holder')->maxLength(255),
            ]],
            'numbering' => ['label' => 'Invoice numbering', 'columns' => 3, 'schema' => [
                TextInput::make('invoice_number_pattern')
                    ->label('Number pattern')->required()->maxLength(60)->live(onBlur: true)
                    ->rule(fn () => fn (string $attribute, $value, $fail) => InvoiceNumber::isValidPattern((string) $value) ? null : $fail(__('Use exactly one counter: {N} or zeros like {0000}.')))
                    ->helperText(__('{MR} Roman month (VI), {MM} 06, {M} 6, {DD} day, {YYYY} {YY} year, {N} counter, {0000} padded counter.'))
                    ->extraInputAttributes(['class' => 'kairos-code']),
                TextInput::make('invoice_next_number')
                    ->label('Next invoice number')->numeric()->integer()->minValue(1)->maxValue(999999999)->required()->live(onBlur: true)
                    ->helperText(fn () => ($last = Invoice::query()->latest('id')->value('invoice_number'))
                        ? __('Latest saved: :n. Numbers already used are skipped.', ['n' => $last])
                        : __('The number your next invoice gets. After that it counts up by one.')),
                Select::make('invoice_number_reset')->label('Counter restarts')->options(array_map(fn (string $l) => __($l), InvoiceNumber::RESETS))->required()->live(),
                Text::make(fn (Get $get) => __('Next invoice will be :n', ['n' => self::sampleNumber($get)]))->columnSpanFull(),
                TextInput::make('sj_prefix')->label('Surat Jalan prefix')->required()->maxLength(10),
            ]],
            'branding' => ['label' => 'Logo and favicon', 'columns' => 3, 'schema' => [
                Select::make('brand_mark')->label('Starter logo')
                    ->options(collect(CompanySetting::BRAND_MARKS)->mapWithKeys(fn ($label, $key) => [
                        $key => '<span style="display:inline-flex;gap:.5rem;align-items:center"><img src="'.e(asset("branding/starters/{$key}.svg")).'" alt="" style="width:20px;height:20px;border-radius:5px">'.e(__($label)).'</span>',
                    ])->all())
                    ->allowHtml()->native(false)->placeholder(__('None'))
                    ->helperText(__('Used when no logo is uploaded.')),
                FileUpload::make('logo_path')
                    ->label('Logo (PNG, JPG or WebP)')
                    ->disk('public')->directory('branding')->visibility('public')
                    ->image()->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp'])->maxSize(2048),
                FileUpload::make('favicon_path')
                    ->label('Favicon (PNG, WebP or ICO)')
                    ->disk('public')->directory('branding')->visibility('public')
                    ->acceptedFileTypes(['image/png', 'image/webp', 'image/x-icon', 'image/vnd.microsoft.icon'])->maxSize(512),
            ]],
        ];
    }

    private static function sampleNumber(Get $get): string
    {
        $pattern = (string) $get('invoice_number_pattern');
        if (! InvoiceNumber::isValidPattern($pattern)) {
            return '—';
        }

        return InvoiceNumber::render($pattern, today(), max(1, (int) $get('invoice_next_number')));
    }

    /** Saves whatever fields $state holds; numbering counts as reviewed once it's saved. */
    public static function store(array $state): void
    {
        if (($state['default_trx_code'] ?? null) instanceof TrxCode) {
            $state['default_trx_code'] = $state['default_trx_code']->value;
        }
        $values = collect($state)->only(self::FIELDS)->all();
        if (array_key_exists('invoice_next_number', $values)) {
            $values['invoice_numbering_confirmed'] = true;
            $values['invoice_number_period'] = InvoiceNumber::period(today(), $values['invoice_number_reset'] ?? null);
        }

        CompanySetting::current()->update($values);
    }

    public function save(): void
    {
        self::store($this->form->getState());

        Notification::make()->title('Company settings saved')->success()->send();
        $this->redirect(static::getUrl()); // full reload so the new logo and favicon show
    }
}
