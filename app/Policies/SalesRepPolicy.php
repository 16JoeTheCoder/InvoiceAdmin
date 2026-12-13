<?php

namespace App\Policies;

class SalesRepPolicy extends RolePolicy
{
    protected array $read = ['Sales'];

    protected array $write = ['Finance'];
}
