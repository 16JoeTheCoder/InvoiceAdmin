<?php

namespace App\Policies;

class AccountPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Finance'];
}
