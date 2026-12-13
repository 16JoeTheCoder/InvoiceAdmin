<x-filament-panels::page>
    <p class="text-sm text-gray-500 dark:text-gray-400">
        Backups are stored in <span class="font-mono">storage/app/backups</span> and removed after 14 days by the daily cleanup.
    </p>

    {{ $this->table }}
</x-filament-panels::page>
