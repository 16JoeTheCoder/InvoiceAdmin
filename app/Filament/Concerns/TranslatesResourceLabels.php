<?php

namespace App\Filament\Concerns;

use App\Support\I18n\Tr;

/** Model and navigation labels through the dictionary. */
trait TranslatesResourceLabels
{
    public static function getModelLabel(): string
    {
        return (string) Tr::str(parent::getModelLabel());
    }

    public static function getPluralModelLabel(): string
    {
        return (string) Tr::str(parent::getPluralModelLabel());
    }

    public static function getNavigationLabel(): string
    {
        return (string) Tr::str(parent::getNavigationLabel());
    }
}
