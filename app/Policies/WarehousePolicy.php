<?php

namespace App\Policies;

class WarehousePolicy extends PermissionPolicy
{
    protected string $group = 'stock';
}
