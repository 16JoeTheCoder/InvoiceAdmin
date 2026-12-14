<?php

namespace App\Support\I18n;

use Filament\Notifications\Notification;

/** Notification whose title and body go through the JSON dictionary. Dynamic parts stay as they are. */
class TranslatedNotification extends Notification
{
    public function getTitle(): ?string
    {
        return Tr::str(parent::getTitle());
    }

    public function getBody(): ?string
    {
        return Tr::str(parent::getBody());
    }
}
