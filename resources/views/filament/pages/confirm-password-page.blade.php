<x-filament-panels::page>
    <form wire:submit="confirm" class="kairos-studio-form" style="max-width: 28rem">
        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('You came in on a trusted device. Type your password to open this page.') }}</p>
        {{ $this->form }}
        <div class="kairos-form-actions">
            <x-filament::button type="submit">{{ __('Continue') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
