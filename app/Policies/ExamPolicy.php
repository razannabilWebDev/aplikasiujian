<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\User;

/**
 * Otorisasi ujian.
 *
 * Guru hanya boleh mengelola ujian yang dia buat sendiri. Admin tidak
 * memakai `Gate::before()` blanket-true, melainkan ditangani eksplisit di
 * `owns()` supaya aturan pengaman (mis. "ujian yang sudah punya sesi siswa
 * tidak boleh dihapus") tidak ikut terlewat.
 *
 * Satu-satunya pengecualian adalah `duplicate()` (PRD § 4H): guru pengampu
 * mapel yang sama boleh MENYALIN ujian rekan — bukan melihat laporan,
 * mengubah, atau menghapusnya. Ia membentuk ujian baru miliknya sendiri.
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
     * Siswa boleh masuk ruang ujian selama jadwalnya sedang terbuka **dan**
     * ujian itu memang diperuntukkan untuk kelasnya.
     *
     * **Pemeriksaan kelas wajib ada di sini, bukan hanya di daftar ujian.**
     * Token 6 karakter punya ruang tebakan besar dan sering ditulis di papan
     * pengawas di depan satu ruang — jadi siswa kelas lain yang melihat token
     * itu akan bisa masuk ke ujian yang bukan haknya tanpa perbedaan balasan
     * apa pun. Menyembunyikan ujian dari daftar saja tidak menutup jalan itu;
     * yang menutupnya adalah penolakan di gerbang ini.
     *
     * Aturannya diambil dari `Exam::isForStudent()`, yang persis sama dengan
     * `Exam::scopeForStudent()` dipakai daftar ujian — dua-duanya satu suara,
     * sehingga siswa tidak pernah melihat ujian yang tokennya ditolak, dan
     * sebaliknya.
     *
     * Sisanya TIDAK diperiksa di sini karena bergantung pada state yang
     * terus berubah: apakah siswa sudah punya sesi, apakah deadline-nya
     * sudah lewat, apakah sesinya sudah final. Ketiganya hidup di
     * middleware `exam.active`, bukan di policy, supaya tidak ada
     * permintaan HTTP yang bisa melewatinya.
     */
    public function join(User $user, Exam $exam): bool
    {
        return $user->isSiswa()
            && $exam->isOpenForStudent()
            && $exam->isForStudent($user);
    }

    public function update(User $user, Exam $exam): bool
    {
        return $this->owns($user, $exam);
    }

    /**
     * Ujian yang sudah punya sesi siswa tidak boleh dihapus agar
     * rekap nilai & log pelanggaran tetap konsisten.
     *
     * Pakai `Exam::hasSessions()`, bukan `sessions()->doesntExist()`:
     * ability ini dipanggil dari `@can('delete', $exam)` pada SETIAP baris
     * daftar ujian, jadi versi query langsung berarti satu query per baris.
     * `withExists()` di `ExamController::index()` sudah menjawabnya di baris
     * yang sama.
     */
    public function delete(User $user, Exam $exam): bool
    {
        if (! $this->owns($user, $exam)) {
            return false;
        }

        return ! $exam->hasSessions();
    }

    private function owns(User $user, Exam $exam): bool
    {
        return $user->isAdmin() || $exam->created_by === $user->id;
    }

    /**
     * Hanya guru pemilik ujian yang boleh mengeluarkan token atau
     * menolak membuka kunci sesi yang terkunci.
     */
    public function manageLock(User $user, ExamSession $session): bool
    {
        if ($user->isAdmin()) {
            return false;
        }

        if (! $user->isGuru()) {
            return false;
        }

        if ($session->exam === null) {
            $session->loadMissing('exam');
        }

        return (int) $session->exam?->created_by === (int) $user->id;
    }

    /**
     * Guru boleh MENYALIN ujian milik guru pengampu mapel yang sama
     * (PRD § 4H "Sharing Ujian Se-Mapel").
     *
     * Ability ini sengaja TERPISAH dari `view`: `view` tetap kepemilikan
     * penuh karena halaman yang memanggilnya (detail laporan nilai, dsb.)
     * tidak boleh terbuka untuk rekan se-mapel — salinan dibuat lewat
     * `ExamManagementService::duplicate()` yang membaca ujian asal secara
     * internal, tanpa pernah membuka halaman laporan ujian asal.
     *
     * Yang TIDAK diberikan lewat ability ini: `update`, `delete`,
     * `manageLock` — semuanya tetap kepemilikan `created_by` + admin.
     *
     * Pemilik ujian sendiri juga boleh menyalin (membuat variasi), dan admin
     * boleh menyalin apa pun — keduanya konsisten dengan `owns()`.
     */
    public function duplicate(User $user, Exam $exam): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isGuru()) {
            return false;
        }

        if ((int) $exam->created_by === (int) $user->id) {
            return true;
        }

        return in_array((int) $exam->subject_id, $this->taughtSubjectIds($user), true);
    }

    /**
     * ID mapel yang diampu guru ini, sekali query per request.
     *
     * `duplicate` dipanggil sekali per baris oleh `@can('duplicate', $exam)`
     * di daftar ujian — tanpa memo, 15 baris menembak 15 query ke pivot.
     * Policy di-resolve sekali per request oleh Gate, jadi `once()` di sini
     * menjawab semua baris dengan satu query `teacher_subjects`.
     *
     * @return array<int, int>
     */
    private function taughtSubjectIds(User $user): array
    {
        return once(fn (): array => $user->subjects()->pluck('subjects.id')->all());
    }
}
