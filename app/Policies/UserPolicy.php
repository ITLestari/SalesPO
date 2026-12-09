<?php

namespace App\Policies;

use App\Models\User;

/**
 * Pengelolaan akun hanya oleh Admin.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $target): bool
    {
        return $user->isAdmin();
    }

    public function resetTwoFactor(User $user, User $target): bool
    {
        return $user->isAdmin() && ! $user->is($target);
    }
}
