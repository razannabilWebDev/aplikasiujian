<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Otorisasi manajemen akun (PRD § 4H). Hanya Admin yang boleh menambah,
 * mengedit, atau me-reset kata sandi pengguna.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isAdmin() || $user->is($model);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, User $model): bool
    {
        return $user->isAdmin() || $user->is($model);
    }

    /**
     * Admin tidak boleh menghapus akunnya sendiri agar tidak terkunci dari sistem.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->isAdmin() && ! $user->is($model);
    }

    public function resetPassword(User $user, User $model): bool
    {
        return $user->isAdmin();
    }
}
