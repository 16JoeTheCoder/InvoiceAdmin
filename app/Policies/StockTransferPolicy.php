<?php

namespace App\Policies;

class StockTransferPolicy extends PermissionPolicy
{
    protected string $group = 'stock';
}
