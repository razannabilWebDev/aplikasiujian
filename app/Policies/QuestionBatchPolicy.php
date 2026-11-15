<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QuestionBatch;
use App\Models\User;

/**
 * Otorisasi grup impor Bank Soal (PRD § 2C/2D).
 *
 * Grup mengikuti kepemilikian soalnya: hanya guru yang menjalankan proses
 * impor (atau admin) yang boleh menghapus grupnya. Yang lebih penting
 * adalah GUARD PEMAKAIAN: grup yang berisi minimal satu soal yang sudah
 * terpasang di ujian TIDAK boleh dihapus sama sekali — menghapusnya akan
 * menyembunyikan massal soal yang masih hidup di paket ujian, jauh lebih
 * merusak daripada menunggu guru menghapus soal per-orang.
 */
class QuestionBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Admin, UserRole::Guru);
    }

    /**
     * Hapus grup = soft-delete semua soalnya + hapus baris grup.
     *
     * Guard pemakaian diperiksa DI SINI dan dijaga lagi di
     * `QuestionBankService::deleteBatch()` (defense in depth) — klien nakal
     * tidak pernah dipercaya, dan POST/DELETE bisa dipanggil langsung
     * tanpa lewat tombol di UI.
     */
    public function delete(User $user, QuestionBatch $batch): bool
    {
        if (! $user->hasRole(UserRole::Admin, UserRole::Guru)) {
            return false;
        }

        if (! $user->isAdmin() && (int) $batch->created_by !== (int) $user->id) {
            return false;
        }

        return ! $batch->hasUsage();
    }
}
