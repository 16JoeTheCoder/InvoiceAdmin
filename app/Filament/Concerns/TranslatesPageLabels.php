<?php

namespace App\Filament\Concerns;

use App\Support\I18n\Tr;
use Illuminate\Contracts\Support\Htmlable;

/** Page title and navigation label through the dictionary. */
trait TranslatesPageLabels
{
    public function getTitle(): string|Htmlable
    {
        return Tr::str(parent::getTitle());
    }

    public static function getNavigationLabel(): string
    {
        return (string) Tr::str(parent::getNavigationLabel());
    }
}
