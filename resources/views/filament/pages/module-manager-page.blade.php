@php
    use Filament\Support\View\Components\ToggleComponent;

    $modules = $this->getModules();
    $enabledCount = $modules->where('is_enabled', true)->count();
@endphp

<x-filament-panels::page>
    <div class="kairos-module-toolbar">
        <x-filament::tabs label="Module categories">
            <x-filament::tabs.item :active="$category === 'all'" wire:click="setCategory('all')">
                All
            </x-filament::tabs.item>
            @foreach ($this->getCategories() as $cat)
                <x-filament::tabs.item :active="$category === $cat" wire:click="setCategory(@js($cat))">
                    {{ $cat }}
                </x-filament::tabs.item>
            @endforeach
        </x-filament::tabs>

        <div class="kairos-module-presets">
            <span class="kairos-muted kairos-num">{{ $enabledCount }} of {{ $modules->count() }} on</span>
            <x-filament::button color="gray" wire:click="applyPreset('minimal')" wire:confirm="Switch off everything except invoicing, stock and Coretax e-Faktur?">
                Minimal mode — invoicing, stock, Coretax
            </x-filament::button>
            <x-filament::button wire:click="applyPreset('full')">
                Full Enterprise ERP
            </x-filament::button>
        </div>
    </div>

    <div class="kairos-module-grid" data-gsap="flip-grid">
        @foreach ($modules as $module)
            @php
                $deps = $module->settings_json['depends_on'] ?? [];
                $on = $module->is_enabled;
            @endphp
            <article
                wire:key="module-{{ $module->key }}"
                data-flip-id="{{ $module->key }}"
                @class(['kairos-module-card', 'is-off' => ! $on])
                @if ($category !== 'all' && $module->category !== $category) hidden @endif
            >
                <header class="kairos-module-card-head">
                    <h2 id="module-{{ $module->key }}-name">{{ $module->name }}</h2>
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

                <p class="kairos-module-desc">{{ $module->description }}</p>

                @if ($deps !== [])
                    <div class="kairos-module-badges">
                        @foreach ($deps as $dep)
                            <x-filament::badge color="gray" size="sm">
                                Needs {{ \App\Support\ModuleCatalog::definitions()[$dep]['name'] ?? $dep }}
                            </x-filament::badge>
                        @endforeach
                    </div>
                @endif

                <p class="kairos-module-impact">
                    {{ \App\Filament\Pages\ModuleManagerPage::IMPACT[$module->key] ?? '' }}
                </p>
            </article>
        @endforeach
    </div>
</x-filament-panels::page>
