<?php

namespace App\Policies;

class PurchaseOrderPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Warehouse', 'Finance'];
}
