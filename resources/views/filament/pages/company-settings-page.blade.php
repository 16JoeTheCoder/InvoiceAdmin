<x-filament-panels::page>
    <form wire:submit="save" class="kairos-studio-form">
        {{ $this->form }}

        <div class="kairos-form-actions">
            <x-filament::button type="submit">Save company settings</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
