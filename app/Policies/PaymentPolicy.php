<?php

namespace App\Policies;

class PaymentPolicy extends PermissionPolicy
{
    protected string $group = 'payments';
}
