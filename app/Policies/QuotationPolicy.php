<?php

namespace App\Policies;

class QuotationPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Sales', 'Finance'];
}
