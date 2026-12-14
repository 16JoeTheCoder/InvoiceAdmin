<?php

namespace App\Policies;

class DocumentTemplatePolicy extends RolePolicy
{
    protected array $read = ['Sales', 'Finance'];

    protected array $write = ['Finance'];
}
