<?php

namespace App\Contracts;

use App\Models\ErpModule;
use Illuminate\Support\Collection;

interface ModuleRegistryInterface
{
    /** Unknown or not-yet-synced keys count as enabled (Full Enterprise ERP default). */
    public function isEnabled(string $key): bool;

    /** Flip (or force) a module; returns the new state. */
    public function toggle(string $key, ?bool $enabled = null): bool;

    /** 'full' = every module on; 'minimal' = Invoicing + Stock + Coretax only. */
    public function applyPreset(string $preset): void;

    /** @return Collection<string, Collection<int, ErpModule>> keyed by category */
    public function allGrouped(): Collection;

    /** Create missing erp_modules rows from ModuleCatalog. */
    public function sync(): void;
}
