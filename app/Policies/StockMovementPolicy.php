<?php

namespace App\Policies;

class StockMovementPolicy extends PermissionPolicy
{
    protected string $group = 'stock';
}
