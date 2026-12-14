@php($ui = \Illuminate\Support\Facades\Schema::hasTable('ui_preferences') ? \App\Models\UiPreference::current() : null)
@php($themeId = \App\Support\ThemeCatalog::current())
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="{{ \App\Support\ThemeCatalog::fontsUrl($themeId) }}">
<style data-kairos-theme="{{ $themeId }}">{!! \App\Support\ThemeCatalog::css($themeId) !!}</style>
@if ($ui && $ui->sidebar_layout === 'collapsed')
<script>
    {{-- First visit only: start with the desktop sidebar collapsed; the user's own toggle wins afterwards. --}}
    if (localStorage.getItem('filament:sidebar:desktop_open') === null) {
        localStorage.setItem('filament:sidebar:desktop_open', 'false');
    }
</script>
@endif
