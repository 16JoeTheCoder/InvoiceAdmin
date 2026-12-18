<?php

namespace App\Policies;

class SalesOrderPolicy extends PermissionPolicy
{
    protected string $group = 'quotations';
}
