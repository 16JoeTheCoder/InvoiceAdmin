<?php

namespace App\Policies;

use App\Models\User;

/**
 * Role gate shared by every model policy. Super Admin passes everything.
 * Subclasses list which roles may read ($read) and change ($write) the model.
 */
abstract class RolePolicy
{
    /** @var list<string> */
    protected array $read = [];

    /** @var list<string> */
    protected array $write = [];

    public function before(User $user): ?bool
    {
        return $user->hasRole('Super Admin') ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole([...$this->read, ...$this->write]);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->write !== [] && $user->hasAnyRole($this->write);
    }

    public function update(User $user): bool
    {
        return $this->create($user);
    }

    public function delete(User $user): bool
    {
        return $this->create($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->create($user);
    }

    public function restore(User $user): bool
    {
        return $this->create($user);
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
        return $this->create($user);
    }

    public function reorder(User $user): bool
    {
        return $this->create($user);
    }
}
