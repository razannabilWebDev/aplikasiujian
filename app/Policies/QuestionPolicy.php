<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Question;
use App\Models\User;

/**
 * Otorisasi bank soal. Guru hanya boleh mengelola soal yang dia buat sendiri
 * (keputusan scope: tanpa pivot `teacher_subjects`).
 */
class QuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Guru);
    }

    public function view(User $user, Question $question): bool
    {
        return $this->owns($user, $question);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Guru);
    }

    public function update(User $user, Question $question): bool
    {
        return $this->owns($user, $question);
    }

    public function delete(User $user, Question $question): bool
    {
        return $this->owns($user, $question);
    }

    /**
     * Menghapus soal yang sudah dipakai ujian akan merusak rekap nilai.
     */
    public function forceDelete(User $user, Question $question): bool
    {
        return $user->isAdmin();
    }

    private function owns(User $user, Question $question): bool
    {
        return $user->isAdmin() || $question->created_by === $user->id;
    }
}
