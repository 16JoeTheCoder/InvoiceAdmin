<?php

namespace App\Policies;

class JournalEntryPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Finance'];
}
