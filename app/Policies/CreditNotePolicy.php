<?php

namespace App\Policies;

class CreditNotePolicy extends RolePolicy
{
    protected array $read = ['Sales'];

    protected array $write = ['Finance'];
}
