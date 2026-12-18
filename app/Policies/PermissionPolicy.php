<?php

namespace App\Policies;

use App\Models\User;

/**
 * Every model policy asks for "<group>.<action>" from the roles matrix.
 * Super Admin never reaches these: Gate::before (AppServiceProvider) lets them through.
 */
abstract class PermissionPolicy
{
    protected string $group;

    /** ability => action; subclasses override to tighten. */
    protected array $abilities = [
        'view' => 'view', 'create' => 'create', 'update' => 'edit', 'delete' => 'delete', 'reorder' => 'edit',
    ];

    protected function allows(User $user, string $ability): bool
    {
        return $user->checkPermissionTo($this->group.'.'.$this->abilities[$ability], 'web');
    }

    public function viewAny(User $user): bool
    {
        return $this->allows($user, 'view');
    }

    public function view(User $user): bool
    {
        return $this->allows($user, 'view');
    }

    public function create(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function update(User $user): bool
    {
        return $this->allows($user, 'update');
    }

    public function delete(User $user): bool
    {
        return $this->allows($user, 'delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->allows($user, 'delete');
    }

    public function restore(User $user): bool
    {
        return $this->allows($user, 'delete');
    }

    public function forceDelete(User $user): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user): bool
    {
        return $this->allows($user, 'create');
    }

    public function reorder(User $user): bool
    {
        return $this->allows($user, 'reorder');
    }
}
