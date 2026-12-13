<?php

namespace App\Policies;

class InvoicePolicy extends RolePolicy
{
    protected array $read = ['Warehouse'];

    protected array $write = ['Sales', 'Finance'];
}
