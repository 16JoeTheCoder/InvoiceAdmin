<?php

namespace App\Policies;

class WarehousePolicy extends RolePolicy
{
    protected array $read = ['Sales', 'Finance'];

    protected array $write = ['Warehouse'];
}
