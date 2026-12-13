<?php

namespace App\Policies;

class PriceListPolicy extends RolePolicy
{
    protected array $read = ['Sales'];

    protected array $write = ['Finance'];
}
