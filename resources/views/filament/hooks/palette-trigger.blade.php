<button type="button" class="kairos-palette-trigger" x-data x-on:click="$dispatch('kairos-palette-open')" aria-keyshortcuts="Control+K Meta+K" aria-label="{{ __('Search or run a command') }}">
    <x-filament::icon icon="heroicon-o-magnifying-glass" class="kairos-palette-trigger-icon" />
    <span class="kairos-palette-trigger-text">{{ __('Search or type a command') }}</span>
    <kbd class="kairos-kbd">Ctrl K</kbd>
</button>
