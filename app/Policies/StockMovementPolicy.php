<?php

namespace App\Policies;

class StockMovementPolicy extends RolePolicy
{
    protected array $read = ['Sales', 'Finance'];

    protected array $write = ['Warehouse'];
}
