<?php

namespace App\Support;

/** Frozen Filament navigation group names (Phase 0 contract). */
final class NavGroup
{
    public const EXECUTIVE = 'Executive';

    public const SALES = 'Sales & Commercial';

    public const INVENTORY = 'Inventory & Logistics';

    public const ACCOUNTING = 'Accounting & AP';

    public const TAX = 'Tax & Banking';

    public const SETTINGS = 'Studio & Settings';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::EXECUTIVE, self::SALES, self::INVENTORY, self::ACCOUNTING, self::TAX, self::SETTINGS];
    }
}
