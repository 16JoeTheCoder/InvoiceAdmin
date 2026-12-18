<?php

namespace App\Policies;

class VendorBillPolicy extends PermissionPolicy
{
    protected string $group = 'accounting';
}
