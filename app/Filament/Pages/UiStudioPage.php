<?php

namespace App\Filament\Pages;

use App\Models\UiPreference;
use App\Support\DocumentNumber;
use App\Support\NavGroup;
use BackedEnum;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Radio;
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
use Illuminate\Support\Str;

/** @property-read Schema $form */
class UiStudioPage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Admin');
    }

    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'UI studio';

    protected static ?string $title = 'UI studio';

    protected static ?string $slug = 'settings/ui-studio';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.ui-studio-page';

    public const PDF_STYLES = [
        'executive_minimal' => 'Executive Minimal',
        'classic_corporate' => 'Classic Corporate',
        'compact_b2b' => 'Compact B2B',
    ];

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $ui = UiPreference::current();
        $this->form->fill([
            ...$ui->only([
                'brand_primary_hex', 'brand_accent_hex', 'default_theme_mode', 'sidebar_layout', 'theme', 'locale',
                'pdf_template_style', 'pdf_stamp_path', 'pdf_signature_path', 'pdf_footer_terms',
            ]),
            'navigation_labels_json' => $ui->navigation_labels_json ?? [],
            'patterns' => $ui->doc_numbering_patterns_json ?? [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $hex = ['regex:/^#[0-9A-Fa-f]{6}$/'];

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Brand & shell')
                    ->columns(2)
                    ->schema([
                        ColorPicker::make('brand_primary_hex')->label('Primary (actions, focus)')->hex()->required()->rules($hex)->live(),
                        ColorPicker::make('brand_accent_hex')->label('Accent (money in, paid)')->hex()->required()->rules($hex)->live(),
                        Select::make('theme')
                            ->label('Company theme')
                            ->helperText(__('Used by everyone who has not picked their own theme.'))
                            ->options(fn () => \App\Support\ThemeCatalog::options())
                            ->native(false)
                            ->required(),
                        Select::make('locale')
                            ->label('Company language')
                            ->helperText(__('Everyone can still switch language for themselves.'))
                            ->options(['en' => 'English', 'id' => 'Bahasa Indonesia'])
                            ->native(false)
                            ->required(),
                        Radio::make('default_theme_mode')
                            ->label('Light or dark')
                            ->options(['light' => 'Light', 'dark' => 'Dark', 'system' => 'Follow system'])
                            ->inline()
                            ->required(),
                        Radio::make('sidebar_layout')
                            ->label('Sidebar')
                            ->options(['expanded' => 'Expanded', 'collapsed' => 'Collapsed'])
                            ->inline()
                            ->required(),
                        KeyValue::make('navigation_labels_json')
                            ->label('Navigation label overrides')
                            ->keyLabel('Navigation group')
                            ->valueLabel('Show as')
                            ->keyPlaceholder(NavGroup::SALES)
                            ->valuePlaceholder('Penjualan')
                            ->columnSpanFull(),
                    ]),
                Section::make('Documents & PDF')
                    ->columns(2)
                    ->schema([
                        Select::make('pdf_template_style')->label('PDF style')->options(self::PDF_STYLES)->required(),
                        Textarea::make('pdf_footer_terms')->label('Footer terms')->rows(3),
                        FileUpload::make('pdf_stamp_path')
                            ->label('Company stamp (PNG)')
                            ->disk('public')->directory('branding')->visibility('public')
                            ->image()->acceptedFileTypes(['image/png'])->maxSize(2048),
                        FileUpload::make('pdf_signature_path')
                            ->label('Signature (PNG)')
                            ->disk('public')->directory('branding')->visibility('public')
                            ->image()->acceptedFileTypes(['image/png'])->maxSize(2048),
                    ]),
                Section::make('Document numbering')
                    ->description('Tokens: {YYYY} {YY} {MM} {DD} and a run of zeros for the counter, e.g. {0000}. Leave blank to keep the default.')
                    ->columns(2)
                    ->schema(collect(DocumentNumber::TYPES)->except('invoice')->map(
                        fn (array $type, string $key) => TextInput::make("patterns.{$key}")
                            ->label(Str::headline($key))
                            ->placeholder($type[0])
                            ->maxLength(60)
                            ->regex('/\{0+\}/')
                            ->validationMessages(['regex' => 'Add a counter such as {0000} so numbers stay unique.'])
                            ->extraInputAttributes(['class' => 'kairos-code'])
                            ->live(onBlur: true)
                    )->values()->all()),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();

        UiPreference::current()->update([
            ...collect($state)->only([
                'brand_primary_hex', 'brand_accent_hex', 'default_theme_mode', 'sidebar_layout', 'theme', 'locale',
                'pdf_template_style', 'pdf_stamp_path', 'pdf_signature_path', 'pdf_footer_terms',
            ])->all(),
            'brand_primary_hex' => strtoupper($state['brand_primary_hex']),
            'brand_accent_hex' => strtoupper($state['brand_accent_hex']),
            'navigation_labels_json' => array_filter($state['navigation_labels_json'] ?? [], 'filled'),
            'doc_numbering_patterns_json' => array_filter($state['patterns'] ?? [], 'filled'),
        ]);

        Notification::make()->title('UI preferences saved')->success()->send();

        $this->redirect(static::getUrl(), navigate: true);
    }

    /** Sample of what DocumentNumber::next() renders for a pattern (counter = 1, today). */
    public function sampleNumber(string $docType): string
    {
        $pattern = filled($this->data['patterns'][$docType] ?? null) ? $this->data['patterns'][$docType] : DocumentNumber::TYPES[$docType][0];
        $now = now();
        $rendered = strtr($pattern, ['{YYYY}' => $now->format('Y'), '{YY}' => $now->format('y'), '{MM}' => $now->format('m'), '{DD}' => $now->format('d')]);

        return preg_replace_callback('/\{(0+)\}/', fn ($m) => str_pad('1', strlen($m[1]), '0', STR_PAD_LEFT), $rendered, 1) ?? $rendered;
    }
}
