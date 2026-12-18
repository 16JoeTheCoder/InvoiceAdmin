<?php

namespace App\Policies;

class ProductBatchPolicy extends PermissionPolicy
{
    protected string $group = 'stock';
}
