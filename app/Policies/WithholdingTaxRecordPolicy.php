<?php

namespace App\Policies;

class WithholdingTaxRecordPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = ['Finance'];
}
