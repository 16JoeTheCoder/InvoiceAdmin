<?php

namespace App\Support\I18n;

use Filament\Schemas\Components\Section;
use Illuminate\Contracts\Support\Htmlable;

/** Section whose heading and description go through the JSON dictionary (lang/id.json). */
class TranslatedSection extends Section
{
    public function getHeading(): string|Htmlable|null
    {
        return Tr::str(parent::getHeading());
    }

    public function getDescription(): string|Htmlable|null
    {
        return Tr::str(parent::getDescription());
    }
}
