{{-- Ctrl+K command palette. Behaviour lives in resources/js/kairos-palette.js; results come from the palette endpoint. --}}
<div
    id="kairos-palette"
    class="kairos-palette"
    data-endpoint="{{ route('filament.admin.palette') }}"
    data-prefs="{{ route('kairos.prefs') }}"
    data-csrf="{{ csrf_token() }}"
    data-empty="{{ __('Nothing matches yet. Try a customer, an invoice number, a tire size like 205/55R16, or an amount like 5,9jt.') }}"
    data-error="{{ __('Search is unavailable right now. Try again in a moment.') }}"
    hidden
>
    <div class="kairos-palette-backdrop" data-palette-close></div>
    <div class="kairos-palette-panel" role="dialog" aria-modal="true" aria-label="{{ __('Command palette') }}">
        <div class="kairos-palette-search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" class="kairos-palette-search-icon" />
            <input
                type="text"
                class="kairos-palette-input"
                role="combobox"
                aria-expanded="true"
                aria-controls="kairos-palette-list"
                aria-autocomplete="list"
                autocomplete="off"
                spellcheck="false"
                placeholder="{{ __('Type a command: new invoice for Budi 4x 205/55R16 final 5,9jt') }}"
            >
            <kbd class="kairos-kbd" data-palette-close>Esc</kbd>
        </div>
        <ul id="kairos-palette-list" class="kairos-palette-list" role="listbox" aria-label="{{ __('Results') }}"></ul>
        <footer class="kairos-palette-foot">
            <span><kbd class="kairos-kbd">↑</kbd><kbd class="kairos-kbd">↓</kbd> {{ __('move') }}</span>
            <span><kbd class="kairos-kbd">Enter</kbd> {{ __('open') }}</span>
            <span><kbd class="kairos-kbd">Ctrl</kbd><kbd class="kairos-kbd">Enter</kbd> {{ __('new tab') }}</span>
            <span class="kairos-palette-hint">{{ __('Understands English and Bahasa Indonesia, Rupiah like 5,9jt or 12rb, quantities like 4x, and tire sizes.') }}</span>
        </footer>
    </div>
</div>
