<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Subject;
use App\Models\User;

/**
 * Otorisasi mata pelajaran (tasklist 8.5).
 *
 * Halaman "Mata Pelajaran" adalah **Admin saja** — keputusan 8.5, bukan
 * permintaan PRD: dropdown mapel di Bank Soal & Kelola Ujian sudah terisi
 * dari database, jadi guru tidak pernah butuh halaman ini. `viewAny` sengaja
 * mencerminkan keputusan itu (bukan wildcard `true`) supaya halaman tidak
 * diam-diam terbuka bila routes nanti berubah.
 *
 * Mapel terpakai tidak boleh dihapus sama sekali — bukan sekadar disembunyikan
 * dari tombol: soal dan ujian menunjuk `subject_id`, jadi menghapusnya akan
 * meninggalkan baris yatim atau merusak rekap nilai.
 */
class SubjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Subject $subject): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Subject $subject): bool
    {
        return $user->isAdmin();
    }

    /**
     * Hapus hanya boleh kalau mapel benar-benar belum dipakai.
     *
     * Pakai `Subject::hasUsage()`, bukan `questions()->exists()` langsung:
     * ability ini dipanggil dari `@can('delete', $subject)` pada SETIAP baris
     * daftar mapel, jadi versi query langsung berarti dua query per baris.
     * `withCount` di `SubjectController::index()` sudah menjawabnya di baris
     * yang sama.
     */
    public function delete(User $user, Subject $subject): bool
    {
        return $user->isAdmin() && ! $subject->hasUsage();
    }
}
