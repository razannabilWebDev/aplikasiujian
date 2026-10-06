<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\ClassLabel;
use Illuminate\Support\Facades\Hash;

/**
 * Logika bisnis Kelola Pengguna (PRD § 2H) — Controller tetap tipis.
 *
 * Tiga aturan pengaman hidup di sini, bukan di controller:
 *
 *  1. `role` dan `class_name` dinormalisasi/dibersihkan agar tidak ada
 *     kombinasi mustahil (Guru dengan kelas, Siswa tanpa kelas).
 *  2. "Hapus" = NONAKTIFKAN (`is_active = false`), bukan hard delete.
 *     `exam_sessions.user_id` memakai `cascadeOnDelete()`, jadi menghapus
 *     baris `users` akan ikut menghapus riwayat nilai & pelanggaran siswa.
 *  3. **Setiap akun yang kata sandinya ditetapkan di sini ditandai
 *     `must_change_password`** (tasklist 8.6). Alasannya ada di {@see create()}
 *     dan {@see resetPassword()}; intinya hanya satu: sandi yang ditetapkan
 *     orang lain bukan sandi milik pengguna, dan di aplikasi ujian ini
 *     akibatnya bisa jauh lebih serius daripada sekadar tidak nyaman.
 */
final class UserManagementService
{
    /**
     * Buat pengguna baru dengan kata sandi awal dari admin.
     *
     * `must_change_password` SELALU `true` di sini, dan itu berlaku juga untuk
     * impor massal (8.3) karena importer memanggil method yang sama. Alasannya:
     * satu kata sandi dipakai bersama oleh seluruh akun hasil impor, dan NIS
     * bukan rahasia — daftar siswa dibagikan ke kelas. Tanpa penanda ini,
     * "semua akun hasil impor memakai satu sandi yang diketahui banyak orang"
     * akan tetap berlaku selamanya, dan tidak ada satu pun halaman pun yang
     * pernah mengingatkan siswa untuk menggantinya.
     *
     * @param  array<string, mixed>  $validated
     */
    public function create(array $validated): User
    {
        return User::query()->create([
            'name' => trim((string) $validated['name']),
            'username' => trim((string) $validated['username']),
            'email' => $this->nullableString($validated['email'] ?? null),
            'role' => (string) $validated['role'],
            'class_name' => $this->className($validated),
            'password' => (string) $validated['password'],
            // Akun baru selalu aktif; admin menonaktifkan lewat aksi terpisah.
            'is_active' => true,
            // Sandi datang dari admin/impor, belum pernah dipilih sendiri
            // oleh pemiliknya. Lihat docblock method ini.
            'must_change_password' => true,
        ]);
    }

    /**
     * Perbarui profil pengguna. Kata sandi TIDAK disentuh di sini.
     *
     * @param  array<string, mixed>  $validated
     */
    public function update(User $user, array $validated): User
    {
        $user->update([
            'name' => trim((string) $validated['name']),
            'username' => trim((string) $validated['username']),
            'email' => $this->nullableString($validated['email'] ?? null),
            'role' => (string) $validated['role'],
            'class_name' => $this->className($validated),
        ]);

        return $user;
    }

    /**
     * Reset kata sandi tanpa mengetahui kata sandi lama (PRD § 2H).
     *
     * `password` sudah di-cast `hashed` di model User, jadi menulis nilai
     * mentah di sini otomatis di-hash sekali — tidak perlu Hash::make()
     * yang akan menghasilkan hash ganda.
     *
     * `must_change_password` dikembalikan ke `true` karena sandi yang baru
     * ditetapkan admin kembali berstatus "sandi orang lain". Kalau tidak, reset
     * akan menjadi jalan untuk melewati kewajiban ganti sandi: admin menyetel
     * sandi sementara, akun langsung bisa dipakai tanpa pernah memilih sandi
     * itu sendiri.
     */
    public function resetPassword(User $user, string $password): void
    {
        $user->update([
            'password' => $password,
            'must_change_password' => true,
        ]);
    }

    /**
     * Pengguna mengganti kata sandinya sendiri (tasklist 8.6).
     *
     * Satu-satunya penanda yang berubah di sini adalah
     * `must_change_password` → `false`: middleware `password.changed` yang
     * membaca, jadi tidak ada halaman yang perlu tahu bahwa sandi sudah
     * diganti.
     *
     * Aturan hashing tetap milik model (`cast('hashed')`) — nilai polos
     * diteruskan apa adanya. `Hash::make()` manual di sini akan menghasilkan
     * hash ganda yang tidak pernah cocok saat login.
     */
    public function changeOwnPassword(User $user, string $plainPassword): void
    {
        $user->update([
            'password' => $plainPassword,
            'must_change_password' => false,
        ]);
    }

    /**
     * Nonaktifkan akun. Riwayat nilai & pelanggaran tetap utuh.
     */
    public function deactivate(User $user): void
    {
        $user->update(['is_active' => false]);
    }

    /**
     * Aktifkan kembali akun yang sebelumnya dinonaktifkan.
     */
    public function activate(User $user): void
    {
        $user->update(['is_active' => true]);
    }

    /**
     * Kelas hanya bermakna untuk siswa. Peran lain disimpan `null` supaya
     * filter "kelas" di Bank Soal & Ujian tidak pernah menawarkan kelas
     * milik guru/admin.
     *
     * @param  array<string, mixed>  $validated
     */
    private function className(array $validated): ?string
    {
        if ((string) ($validated['role'] ?? '') !== UserRole::Siswa->value) {
            return null;
        }

        return ClassLabel::normalize($validated['class_name'] ?? null);
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
