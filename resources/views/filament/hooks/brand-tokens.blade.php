@php($ui = \Illuminate\Support\Facades\Schema::hasTable('ui_preferences') ? \App\Models\UiPreference::current() : null)
@if ($ui)
<style>
    :root {
        --kairos-brand: {{ $ui->brand_primary_hex }};
        --kairos-accent: {{ $ui->brand_accent_hex }};
    }
</style>
@endif
