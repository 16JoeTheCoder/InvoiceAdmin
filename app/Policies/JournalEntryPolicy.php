<?php

namespace App\Policies;

class JournalEntryPolicy extends PermissionPolicy
{
    protected string $group = 'accounting';
}
