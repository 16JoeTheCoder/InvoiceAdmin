@php
    use App\Support\ModuleCatalog;
    use Filament\Support\View\Components\ToggleComponent;

    $modules = $this->getModules();
    $defs = ModuleCatalog::definitions();
    $enabledCount = $modules->where('is_enabled', true)->count();
@endphp

<x-filament-panels::page>
    <section class="kairos-module-hero">
        <div>
            <p class="kairos-module-kicker">{{ __('Build your ERP like blocks') }}</p>
            <h2 class="kairos-module-title">{{ __('Invoices, customers, products, payments and stock are always on. Add only what you use.') }}</h2>
            <p class="kairos-module-sub">{{ __('Switching a module off hides it. Nothing is deleted, and switching it back on brings everything back.') }}</p>
        </div>
        <div class="kairos-module-meter" aria-label="{{ __(':on of :total modules on', ['on' => $enabledCount, 'total' => $modules->count()]) }}">
            <span class="kairos-num">{{ $enabledCount }}</span><span>/ {{ $modules->count() }}</span>
            <small>{{ __('modules on') }}</small>
        </div>
    </section>

    <div class="kairos-module-presets" role="group" aria-label="{{ __('Presets') }}">
        <button type="button" class="kairos-preset" wire:click="applyPreset('essentials')" wire:confirm="{{ __('Switch to Essentials? Everything except invoicing, stock, surat jalan and Coretax e-Faktur is hidden.') }}">
            <x-filament::icon icon="heroicon-o-sparkles" class="kairos-preset-icon" />
            <span><strong>{{ __('Essentials') }}</strong><small>{{ __('Invoices, stock, surat jalan, Coretax') }}</small></span>
        </button>
        <button type="button" class="kairos-preset" wire:click="applyPreset('minimal')" wire:confirm="{{ __('Switch off everything except invoicing, stock and Coretax e-Faktur?') }}">
            <x-filament::icon icon="heroicon-o-minus-circle" class="kairos-preset-icon" />
            <span><strong>{{ __('Minimal') }}</strong><small>{{ __('Invoices, stock, Coretax') }}</small></span>
        </button>
        <button type="button" class="kairos-preset" wire:click="applyPreset('full')">
            <x-filament::icon icon="heroicon-o-squares-plus" class="kairos-preset-icon" />
            <span><strong>{{ __('Full Enterprise ERP') }}</strong><small>{{ __('Every module on') }}</small></span>
        </button>
    </div>

    <x-filament::tabs :label="__('Module categories')">
        <x-filament::tabs.item :active="$category === 'all'" wire:click="setCategory('all')">{{ __('All') }}</x-filament::tabs.item>
        @foreach ($this->getCategories() as $cat)
            <x-filament::tabs.item :active="$category === $cat" wire:click="setCategory(@js($cat))">{{ __($cat) }}</x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    <div class="kairos-module-grid" data-gsap="flip-grid">
        @foreach ($modules as $module)
            @php
                $def = $defs[$module->key] ?? null;
                $deps = $def['depends_on'] ?? ($module->settings_json['depends_on'] ?? []);
                $on = $module->is_enabled;
                $name = __($def['name'] ?? $module->name);
            @endphp
            <article
                wire:key="module-{{ $module->key }}"
                data-flip-id="{{ $module->key }}"
                @class(['kairos-module-card', 'is-off' => ! $on])
                @if ($category !== 'all' && $module->category !== $category) hidden @endif
            >
                <header class="kairos-module-card-head">
                    <span class="kairos-module-icon" aria-hidden="true">
                        <x-filament::icon :icon="ModuleCatalog::ICONS[$module->key] ?? 'heroicon-o-puzzle-piece'" />
                    </span>
                    <h2 id="module-{{ $module->key }}-name">{{ $name }}</h2>
                    <button
                        type="button"
                        role="switch"
                        aria-checked="{{ $on ? 'true' : 'false' }}"
                        aria-labelledby="module-{{ $module->key }}-name"
                        wire:click="toggle('{{ $module->key }}')"
                        wire:loading.attr="disabled"
                        @class([
                            'fi-toggle',
                            'fi-toggle-on' => $on,
                            'fi-toggle-off' => ! $on,
                            ...\Filament\Support\get_component_color_classes(ToggleComponent::class, $on ? 'primary' : 'gray'),
                        ])
                    >
                        <div><div aria-hidden="true"></div><div aria-hidden="true"></div></div>
                    </button>
                </header>

                <p class="kairos-module-desc">{{ __($def['description'] ?? $module->description) }}</p>

                <p class="kairos-module-impact">
                    <x-filament::icon icon="heroicon-m-plus-small" class="kairos-module-impact-icon" />
                    {{ __(\App\Filament\Pages\ModuleManagerPage::IMPACT[$module->key] ?? '') }}
                </p>

                @if ($deps !== [])
                    <div class="kairos-module-badges">
                        @foreach ($deps as $dep)
                            <x-filament::badge color="gray" size="sm" icon="heroicon-m-link">
                                {{ __('Needs :module', ['module' => __($defs[$dep]['name'] ?? $dep)]) }}
                            </x-filament::badge>
                        @endforeach
                    </div>
                @endif
            </article>
        @endforeach
    </div>
</x-filament-panels::page>
