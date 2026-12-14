<?php

namespace App\Filament\Pages;

use App\Models\CompanySetting;
use App\Support\Onboarding;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;
use Illuminate\Support\HtmlString;

/** Guided setup for missing company details. Each step saves on Next, so leaving halfway keeps what was entered. */
class SetupGuidePage extends Page implements HasSchemas
{
    use \App\Filament\Concerns\TranslatesPageLabels;
    use InteractsWithSchemas;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?string $title = 'Set up Kairos ERP';

    protected static ?string $slug = 'setup-guide';

    protected string $view = 'filament.pages.setup-guide-page';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return CompanySettingsPage::canAccess();
    }

    public function mount(): void
    {
        $this->form->fill(CompanySetting::current()->only(CompanySettingsPage::FIELDS));
    }

    public function form(Schema $schema): Schema
    {
        $steps = Onboarding::steps();
        $first = (int) array_search(false, array_values(array_column($steps, 'done')), true);

        return $schema->statePath('data')->components([
            Wizard::make(collect(CompanySettingsPage::sections())->map(
                fn (array $s, string $key) => Step::make(__($s['label']))
                    ->icon(($steps[$key]['done'] ?? false) ? Heroicon::OutlinedCheckCircle : null)
                    ->columns($s['columns'])
                    ->schema($s['schema'])
                    ->afterValidation(fn () => $this->saveStep($key)),
            )->values()->all())
                ->startOnStep($first + 1)
                ->skippable()
                ->submitAction(new HtmlString('<button type="submit" class="fi-btn fi-size-md fi-color-primary fi-btn-color-primary">'.e(__('Finish setup')).'</button>')),
        ]);
    }

    public function saveStep(string $key): void
    {
        $names = collect(CompanySettingsPage::sections()[$key]['schema'])->map(fn ($c) => method_exists($c, 'getName') ? $c->getName() : null)->filter()->all();
        CompanySettingsPage::store(Arr::only($this->form->getState(), $names));
    }

    public function finish(): void
    {
        CompanySettingsPage::store($this->form->getState());
        $left = Onboarding::remaining();
        Notification::make()
            ->title($left ? __(':n setup steps still have gaps. You can finish them any time from Company settings.', ['n' => $left]) : __('Setup complete'))
            ->{$left ? 'warning' : 'success'}()->send();
        $this->redirect(filament()->getUrl());
    }
}
