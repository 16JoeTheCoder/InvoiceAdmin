<?php

namespace App\Policies;

class ApiKeyPolicy extends PermissionPolicy
{
    protected string $group = 'settings';

    protected array $abilities = [
        'view' => 'manage', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'reorder' => 'manage',
    ];
}
