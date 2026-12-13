<?php

namespace App\Policies;

class InputVatRecordPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Finance'];
}
