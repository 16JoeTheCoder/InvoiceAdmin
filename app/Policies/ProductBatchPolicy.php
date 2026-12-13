<?php

namespace App\Policies;

class ProductBatchPolicy extends RolePolicy
{
    protected array $read = ['Sales', 'Finance'];

    protected array $write = ['Warehouse'];
}
