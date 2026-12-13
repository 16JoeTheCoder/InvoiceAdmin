<?php

namespace App\Policies;

class PaymentPolicy extends RolePolicy
{
    protected array $read = ['Sales'];

    protected array $write = ['Finance'];
}
