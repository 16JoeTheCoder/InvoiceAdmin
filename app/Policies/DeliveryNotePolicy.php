<?php

namespace App\Policies;

class DeliveryNotePolicy extends PermissionPolicy
{
    protected string $group = 'invoices';
}
