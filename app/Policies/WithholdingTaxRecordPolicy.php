<?php

namespace App\Policies;

class WithholdingTaxRecordPolicy extends PermissionPolicy
{
    protected string $group = 'coretax';
}
