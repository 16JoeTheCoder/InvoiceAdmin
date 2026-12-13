<?php

namespace App\Policies;

class DeliveryNotePolicy extends RolePolicy
{
    protected array $read = ['Sales', 'Finance'];

    protected array $write = ['Warehouse'];
}
