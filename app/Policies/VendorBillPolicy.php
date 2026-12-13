<?php

namespace App\Policies;

class VendorBillPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Finance'];
}
