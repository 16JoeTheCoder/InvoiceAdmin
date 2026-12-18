<?php

namespace App\Policies;

class PurchaseOrderPolicy extends PermissionPolicy
{
    protected string $group = 'purchase_orders';
}
