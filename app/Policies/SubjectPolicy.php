<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Subject;
use App\Models\User;

/**
 * Otorisasi mata pelajaran. Hanya Admin yang menambah/mengubah/hapus,
 * Guru & Siswa hanya boleh melihat (untuk filter bank soal & ujian).
 */
class SubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Subject $subject): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Subject $subject): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Subject $subject): bool
    {
        // Tidak boleh dihapus selama masih ada soal/ujian yang memakainya.
        return $user->isAdmin()
            && ! $subject->questions()->exists()
            && ! $subject->exams()->exists();
    }
}
