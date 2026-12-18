<?php

namespace App\Policies;

class ExpensePolicy extends PermissionPolicy
{
    protected string $group = 'accounting';
}
