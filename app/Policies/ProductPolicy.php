<?php

namespace App\Policies;

class ProductPolicy extends RolePolicy
{
    protected array $read = ['Sales', 'Finance'];

    protected array $write = ['Warehouse'];
}
