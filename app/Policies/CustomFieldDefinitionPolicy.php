<?php

namespace App\Policies;

class CustomFieldDefinitionPolicy extends RolePolicy
{
    protected array $read = [];

    protected array $write = [];
}
