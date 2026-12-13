@php($ui = \Illuminate\Support\Facades\Schema::hasTable('ui_preferences') ? \App\Models\UiPreference::current() : null)
@if ($ui)
<style>
    :root {
        --kairos-brand: {{ $ui->brand_primary_hex }};
        --kairos-accent: {{ $ui->brand_accent_hex }};
    }
</style>
@if ($ui->sidebar_layout === 'collapsed')
<script>
    {{-- First visit only: start with the desktop sidebar collapsed; the user's own toggle wins afterwards. --}}
    if (localStorage.getItem('filament:sidebar:desktop_open') === null) {
        localStorage.setItem('filament:sidebar:desktop_open', 'false');
    }
</script>
@endif
@endif
