<?php

namespace App\Policies;

class SupplierPolicy extends RolePolicy
{
    protected array $read = ['Warehouse'];

    protected array $write = ['Finance'];
}
