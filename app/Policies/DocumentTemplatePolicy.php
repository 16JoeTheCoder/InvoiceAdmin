<?php

namespace App\Policies;

class DocumentTemplatePolicy extends PermissionPolicy
{
    protected string $group = 'settings';

    protected array $abilities = [
        'view' => 'view', 'create' => 'manage', 'update' => 'manage', 'delete' => 'manage', 'reorder' => 'manage',
    ];
}
