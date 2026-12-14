<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ __('A few company details are still empty. Fill them in once and every invoice, surat jalan and the dashboard use them. Each step saves when you press Next, and you can skip any step.') }}
    </p>
    <form wire:submit="finish" class="kairos-studio-form">
        {{ $this->form }}
    </form>
</x-filament-panels::page>
