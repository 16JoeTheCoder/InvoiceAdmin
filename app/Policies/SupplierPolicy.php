<?php

namespace App\Policies;

class SupplierPolicy extends PermissionPolicy
{
    protected string $group = 'purchase_orders';
}
