<?php

namespace App\Support;

use App\Models\CompanySetting;

/** Which company setup steps still have gaps. Drives the setup guide, the reminder banner and the first-visit prompt. */
final class Onboarding
{
    /** @return array<string, array{label: string, done: bool}> */
    public static function steps(?CompanySetting $c = null): array
    {
        $c ??= CompanySetting::current();

        return [
            'company' => ['label' => __('Company name, address and contacts'), 'done' => filled($c->name) && filled($c->address) && (filled($c->phone) || filled($c->email))],
            'tax' => ['label' => __('NPWP and tax defaults'), 'done' => filled($c->npwp_16) && filled($c->default_trx_code)],
            'bank' => ['label' => __('Bank account for invoices'), 'done' => filled($c->bank_name) && filled($c->bank_account) && filled($c->bank_holder)],
            'numbering' => ['label' => __('Invoice numbering'), 'done' => (bool) $c->invoice_numbering_confirmed],
            'branding' => ['label' => __('Logo and favicon'), 'done' => filled($c->logo_path) || filled($c->brand_mark)],
        ];
    }

    public static function remaining(?CompanySetting $c = null): int
    {
        return collect(self::steps($c))->reject(fn ($s) => $s['done'])->count();
    }

    public static function complete(): bool
    {
        return self::remaining() === 0;
    }
}
