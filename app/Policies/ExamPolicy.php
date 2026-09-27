<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\User;

/**
 * Otorisasi ujian.
 *
 * Guru hanya boleh mengelola ujian yang dia buat sendiri. Admin tidak
 * memakai `Gate::before()` blanket-true, melainkan ditangani eksplisit di
 * `owns()` supaya aturan pengaman (mis. "ujian yang sudah punya sesi siswa
 * tidak boleh dihapus") tidak ikut terlewat.
 */
class ExamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Guru);
    }

    public function view(User $user, Exam $exam): bool
    {
        return $this->owns($user, $exam);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Guru);
    }

    /**
     * Siswa boleh masuk ruang ujian selama jadwalnya sedang terbuka.
     *
     * Sisanya TIDAK diperiksa di sini karena bergantung pada state yang
     * terus berubah: apakah siswa sudah punya sesi, apakah deadline-nya
     * sudah lewat, apakah sesinya sudah final. Ketiganya hidup di
     * middleware `exam.active`, bukan di policy, supaya tidak ada
     * permintaan HTTP yang bisa melewatinya.
     */
    public function join(User $user, Exam $exam): bool
    {
        return $user->isSiswa() && $exam->isOpenForStudent();
    }

    public function update(User $user, Exam $exam): bool
    {
        return $this->owns($user, $exam);
    }

    /**
     * Ujian yang sudah punya sesi siswa tidak boleh dihapus agar
     * rekap nilai & log pelanggaran tetap konsisten.
     */
    public function delete(User $user, Exam $exam): bool
    {
        if (! $this->owns($user, $exam)) {
            return false;
        }

        return $exam->sessions()->doesntExist();
    }

    private function owns(User $user, Exam $exam): bool
    {
        return $user->isAdmin() || $exam->created_by === $user->id;
    }
}
