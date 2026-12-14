@php($current = \App\Support\ThemeCatalog::current())
@php($locale = app()->getLocale())
<div class="kairos-prefs" x-data="{ open: false }" x-on:keydown.escape.window="open = false" x-on:click.outside="open = false">
    <button type="button" class="kairos-prefs-trigger" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true" aria-label="{{ __('Theme and language') }}">
        <x-filament::icon icon="heroicon-o-swatch" class="kairos-prefs-icon" />
        <span class="kairos-prefs-lang">{{ strtoupper($locale) }}</span>
    </button>
    <div class="kairos-prefs-panel" x-cloak x-show="open" x-transition.opacity.duration.120ms role="dialog" aria-label="{{ __('Theme and language') }}">
        <form method="POST" action="{{ route('kairos.prefs') }}">
            @csrf
            <p class="kairos-prefs-label">{{ __('Language') }}</p>
            <div class="kairos-prefs-seg" role="group" aria-label="{{ __('Language') }}">
                <button type="submit" name="locale" value="en" @class(['is-on' => $locale === 'en']) aria-pressed="{{ $locale === 'en' ? 'true' : 'false' }}">English</button>
                <button type="submit" name="locale" value="id" @class(['is-on' => $locale === 'id']) aria-pressed="{{ $locale === 'id' ? 'true' : 'false' }}">Bahasa Indonesia</button>
            </div>
            <p class="kairos-prefs-label">{{ __('Theme') }}</p>
            <div class="kairos-prefs-themes">
                @foreach (\App\Support\ThemeCatalog::all() as $id => $theme)
                    <button type="submit" name="theme" value="{{ $id }}" @class(['kairos-theme-pick', 'is-on' => $id === $current]) aria-pressed="{{ $id === $current ? 'true' : 'false' }}">
                        <span class="kairos-theme-swatch" aria-hidden="true">
                            <i style="background: {{ $theme['light']['shell'] }}"></i>
                            <i style="background: {{ $theme['light']['primary'] }}"></i>
                            <i style="background: {{ $theme['light']['accent'] }}"></i>
                            <i style="background: {{ $theme['dark']['primary'] }}"></i>
                        </span>
                        <span class="kairos-theme-name" style="font-family: '{{ $theme['display'] }}', inherit">{{ $theme['name'] }}</span>
                        <span class="kairos-theme-blurb">{{ __($theme['blurb']) }}</span>
                    </button>
                @endforeach
            </div>
            <p class="kairos-prefs-hint">{{ __('Only changes your own view. Printed documents keep their template language.') }}</p>
        </form>
    </div>
</div>
