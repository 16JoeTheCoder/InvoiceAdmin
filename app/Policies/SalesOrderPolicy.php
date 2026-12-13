<?php

namespace App\Policies;

class SalesOrderPolicy extends RolePolicy
{
    protected array $read = ['Warehouse'];

    protected array $write = ['Sales', 'Finance'];
}
