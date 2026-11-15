<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'username', 'email', 'password', 'role', 'class_name', 'is_active', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relasi
    |--------------------------------------------------------------------------
    */

    /**
     * Soal yang dibuat user ini. Dasar otorisasi Guru (skills/laravel_rbac.md):
     * Guru hanya mengelola soal & ujian miliknya sendiri.
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'created_by');
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class, 'created_by');
    }

    /**
     * Mapel yang diampu guru ini (PRD § 4H "Guru Pengampu Mapel").
     *
     * Pivot `teacher_subjects` ditetapkan Admin — ia TIDAK menurunkan hak
     * edit/hapus apa pun, hanya sumber "guru ini se-mapel dengan siapa" untuk
     * fitur salin ujian (`ExamPolicy::duplicate`).
     */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subjects', 'user_id', 'subject_id')
            ->withTimestamps();
    }

    /**
     * Apakah guru ini mengampu mapel tertentu.
     */
    public function teachesSubject(int $subjectId): bool
    {
        return $this->subjects()->whereKey($subjectId)->exists();
    }

    public function examSessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Helper Peran
    |--------------------------------------------------------------------------
    */

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isGuru(): bool
    {
        return $this->role === UserRole::Guru;
    }

    public function isSiswa(): bool
    {
        return $this->role === UserRole::Siswa;
    }

    /**
     * Akun aktif boleh login. Akun nonaktif (PRD § 2H "hapus") tetap ada
     * di database agar riwayat nilai & pelanggaran tidak hilang, tetapi
     * ditolak di pintu masuk — lihat LoginRequest::authenticate().
     */
    public function isActive(): bool
    {
        return (bool) ($this->is_active ?? false);
    }

    /**
     * Akun ini masih memakai kata sandi yang ditetapkan orang lain, jadi
     * belum boleh memakai sistem sampai menggantinya sendiri.
     *
     * Diisi `true` oleh `UserManagementService` untuk akun hasil impor
     * massal, akun yang dibuat admin, dan akun yang sandinya di-reset admin.
     * Middleware `password.changed` yang membacanya — bukan logika di
     * controller — supaya tidak ada halaman yang bisa terlolos karena lupa
     * memanggil pemeriksaan.
     */
    public function mustChangePassword(): bool
    {
        /*
         * `(bool)` bukan sekadar gaya: `cast('boolean')` meneruskan `null`
         * apa adanya, sementara tipe kembalian di sini `bool`. Model yang
         * dibuat pabrik (`User::factory()`) atau `new User` belum tentu punya
         * nilai kolom ini di atributnya — sama seperti kolom lain yang tidak
         * disebut saat `create()` — dan memanggil method ini pada model
         * seperti itu akan melempar TypeError, bukan mengembalikan `false`.
         */
        return (bool) $this->must_change_password;
    }

    /**
     * Cek beberapa peran sekaligus. Dipakai middleware `role:` agar view
     * tetap bersih dan tidak perlu `if ($user->role == 'admin')`.
     */
    public function hasRole(UserRole|string ...$roles): bool
    {
        foreach ($roles as $role) {
            $value = $role instanceof UserRole ? $role->value : $role;

            if ($this->role->value === $value) {
                return true;
            }
        }

        return false;
    }
}
