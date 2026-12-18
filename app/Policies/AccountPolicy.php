<?php

namespace App\Policies;

class AccountPolicy extends PermissionPolicy
{
    protected string $group = 'accounting';
}
