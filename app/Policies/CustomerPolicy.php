<?php

namespace App\Policies;

class CustomerPolicy extends RolePolicy
{
    protected array $read = ['Warehouse'];

    protected array $write = ['Sales', 'Finance'];
}
