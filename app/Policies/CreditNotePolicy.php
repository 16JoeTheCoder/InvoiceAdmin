<?php

namespace App\Policies;

class CreditNotePolicy extends PermissionPolicy
{
    protected string $group = 'invoices';
}
