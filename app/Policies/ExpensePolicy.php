<?php

namespace App\Policies;

class ExpensePolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Finance'];
}
