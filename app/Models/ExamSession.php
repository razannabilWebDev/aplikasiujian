<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SessionStatus;
use Database\Factories\ExamSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'exam_id',
    'user_id',
    'start_time',
    'deadline',
    'submit_time',
    'locked_at',
    'release_count',
    'lock_sequence',
    'last_heartbeat_at',
    'status',
    'score',
    'max_score',
    'violation_count',
    'ip_address',
    'user_agent',
])]
class ExamSession extends Model
{
    /** @use HasFactory<ExamSessionFactory> */
    use HasFactory;

    /**
     * Ambang batas keheningan sebelum client dianggap tidak hidup.
     *
     * Nilainya 4,5x interval heartbeat ruang ujian (20 detik), jadi tiga
     * request yang hilang berturut-turut pun tidak langsung dianggap bukti
     * curang -- penting untuk dua hal: jaringan sekolah yang naik-turun,
     * dan browser yang membatasi `setInterval` di tab latar menjadi kira-
     * kira sekali per menit (siswa yang pindah tab sebentar tidak boleh
     * di-auto-submit hanya karena beat-nya diperlambat browser).
     *
     * Angka ini dipakai BERSAMA oleh `isClientAlive()` (pelaporan) dan
     * `ExamSessionService::closeIdleSessions()` (enforcement 1C). Kalau
     * keduanya memakai angka berbeda, laporan pengawas dan auto-submit
     * akan saling bertentangan.
     */
    public const HEARTBEAT_GRACE_SECONDS = 90;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SessionStatus::class,
            'start_time' => 'datetime',
            'deadline' => 'datetime',
            'submit_time' => 'datetime',
            'locked_at' => 'datetime',
            'release_count' => 'integer',
            'lock_sequence' => 'integer',
            'last_heartbeat_at' => 'datetime',
            'score' => 'decimal:2',
            'max_score' => 'decimal:2',
            'violation_count' => 'integer',
        ];
    }

    /**
     * @param  Builder<ExamSession>  $query
     */
    public function scopeOngoing(Builder $query): void
    {
        $query->where('status', SessionStatus::Ongoing->value);
    }

    /**
     * Apakah nilai sesi sudah pernah dihitung (auto-grading Fase 3).
     *
     * Sesi final SELALU dinilai saat ditutup (`score` bisa 0.00, tapi
     * tidak pernah null kembali), jadi `score` yang bukan null berarti
     * sesi sudah lewat `ExamSessionService::grade()`.
     */
    public function isGraded(): bool
    {
        return $this->score !== null;
    }

    /**
     * Apakah angka nilai sesi ini boleh dirender ke pemiliknya (PRD § 2F,
     * "Visibilitas Nilai").
     *
     * Guru punya saklar per ujian lewat kolom `exams.show_score`. Saat
     * dimatikan, angka nilai disembunyikan tapi STATUS hasil tetap tampil --
     * siswa berhak tahu dia lulus atau perlu remedial, guru yang menahan
     * angka kasarnya saja.
     *
     * Sengaja dibaca di model dan bukan di Blade supaya aturannya punya satu
     * tempat yang bisa diuji tanpa HTTP, dan supaya halaman siswa yang
     * berbeda tidak bisa diam-diam memakai versi berbeda dari aturan ini.
     *
     * Catatan eager loading: method ini menyentuh relasi `exam`, jadi setiap
     * query yang memanggilnya WAJIB sudah `with('exam:...')` menyertakan
     * `show_score`. Tanpa itu nilai relasinya `null` dan hasil method ini
     * selalu `false` — gejalanya "nilai tidak pernah muncul", bukan error.
     */
    public function scoreVisibleToStudent(): bool
    {
        return (bool) $this->exam?->show_score;
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function answers(): HasMany
    {
        // FK bukan konvensi `exam_session_id` karena tabelnya `student_answers`
        return $this->hasMany(StudentAnswer::class, 'session_id');
    }

    public function violations(): HasMany
    {
        // FK bukan konvensi `exam_session_id` karena tabelnya `violations`
        return $this->hasMany(Violation::class, 'session_id');
    }

    /**
     * Token pelepasan yang dikeluarkan untuk sesi ini.
     */
    public function releaseTokens(): HasMany
    {
        return $this->hasMany(ExamReleaseToken::class, 'session_id');
    }

    /**
     * Apakah sesi ini terkunci karena pelanggaran.
     */
    public function isLocked(): bool
    {
        return $this->status->isLocked();
    }

    /**
     * Sisa waktu dalam detik, dihitung dari `deadline` yang sudah di-lock
     * di server. Nilai inilah yang dikirim ke frontend saat sinkronisasi
     * timer, sehingga Inspect Element tidak bisa menambah/mengurangi waktu.
     */
    public function remainingSeconds(): int
    {
        // Carbon 3 mengembalikan float, sedangkan nilai ini dikirim ke timer
        // frontend sebagai bilangan bulat.
        return max(0, (int) now()->diffInSeconds($this->deadline, absolute: false));
    }

    public function isExpired(): bool
    {
        return now()->greaterThanOrEqualTo($this->deadline);
    }

    /**
     * Auto-save hanya sah bila sesi masih berjalan DAN waktu belum habis.
     */
    public function acceptsAutoSave(): bool
    {
        return $this->status->isActive() && ! $this->isExpired();
    }

    /**
     * Sisa jatah pelanggaran sebelum auto-submit paksa.
     */
    public function remainingViolationAllowance(): int
    {
        return max(0, $this->exam->max_violations - $this->violation_count);
    }

    /**
     * Catat bahwa client masih hidup. Dipanggil middleware `exam.active`
     * pada SETIAP request yang menyentuh sesi, sehingga "tidak hidup"
     * cukup dibuktikan dengan tidak adanya request -- bukan dengan
     * mempercayai klaim yang dikirim browser.
     */
    public function markHeartbeat(): void
    {
        $this->forceFill(['last_heartbeat_at' => now()])->save();
    }

    /**
     * Berapa detik sejak request terakhir dari client ini, atau null bila
     * belum pernah ada heartbeat sama sekali.
     */
    public function silentSeconds(): ?int
    {
        if ($this->last_heartbeat_at === null) {
            return null;
        }

        /*
         * `absolute: true` itu wajib, bukan kosmetik. Carbon 3 mengembalikan
         * nilai BERTANDA untuk `absolute: false`, jadi `now()->diffInSeconds($lalu)`
         * bernilai negatif dan `max(0, ...)` akan menjadikannya 0 -- artinya
         * sesi yang sudah lama diam akan terus terbaca "masih hidup".
         */
        return (int) now()->diffInSeconds($this->last_heartbeat_at, absolute: true);
    }

    /**
     * Apakah client masih hidup menurut heartbeat.
     *
     * Sengaja TIDAK memicu auto-submit di sini -- enforcement-nya ada di
     * Fase 1C supaya kontrak backend (Fase 1A) tidak ikut berubah setiap
     * kali UI anti-cheat berubah. Untuk sekarang method ini hanya dipakai
     * untuk pelaporan.
     */
    public function isClientAlive(?int $graceSeconds = null): bool
    {
        $silent = $this->silentSeconds();

        if ($silent === null) {
            return false;
        }

        return $silent <= ($graceSeconds ?? self::HEARTBEAT_GRACE_SECONDS);
    }
}
