<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        {{ __('A trusted device opens straight to the dashboard without a password or code. Anyone using that computer gets in, so only trust private computers. Changing your password or authenticator removes them all.') }}
    </p>

    {{ $this->table }}
</x-filament-panels::page>
