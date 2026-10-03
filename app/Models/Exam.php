<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExamStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'subject_id',
    'created_by',
    'title',
    'description',
    'duration_minutes',
    'start_time',
    'end_time',
    'token',
    'max_violations',
    'random_questions',
    'random_options',
    'show_score',
    'passing_score',
    'status',
])]
class Exam extends Model
{
    use HasFactory;

    /**
     * Alfabet tanpa karakter ambigu (0/O, 1/I) supaya token mudah
     * diketik siswa di ruang ujian.
     */
    private const TOKEN_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExamStatus::class,
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'duration_minutes' => 'integer',
            'max_violations' => 'integer',
            'random_questions' => 'boolean',
            'random_options' => 'boolean',
            'show_score' => 'boolean',
            // KKM per ujian (Fase 3B). null = belum ditetapkan guru.
            'passing_score' => 'decimal:2',
        ];
    }

    /**
     * Generate token PIN 6 karakter yang belum terpakai.
     *
     * Memakai TOKEN_ALPHABET (huruf besar + angka tanpa karakter ambigu
     * 0/O, 1/I/L) agar mudah dibacakan/diketik oleh siswa dan pengawas.
     */
    public static function generateUniqueToken(): string
    {
        $alphabet = str_split(self::TOKEN_ALPHABET);
        $length = count($alphabet);

        do {
            $token = '';

            for ($i = 0; $i < 6; $i++) {
                $token .= $alphabet[random_int(0, $length - 1)];
            }
        } while (static::where('token', $token)->exists());

        return $token;
    }

    /**
     * @param  Builder<Exam>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->whereIn('status', [
            ExamStatus::Scheduled->value,
            ExamStatus::Ongoing->value,
            ExamStatus::Finished->value,
        ]);
    }

    /**
     * Ujian yang sedang bisa dimasuki siswa, versi yang bisa ditulis
     * sebagai query (bukan per-model seperti `isOpenForStudent()`).
     *
     * PENTING: harus mencerminkan `ExamStatus::fromSchedule()` persis.
     * Kalau daftar di halaman siswa lebih longgar daripada pengecekan
     * saat masuk, siswa melihat ujian yang lalu ditolak dengan 403 --
     * dan Sebaliknya, ujian yang bisa dimasuki tapi tidak muncul di
     * daftar harus tetap bisa dimasuki lewat token yang benar.
     *
     * @param  Builder<Exam>  $query
     */
    public function scopeOpenForStudent(Builder $query): void
    {
        $query
            ->where('start_time', '<=', now())
            ->where('end_time', '>=', now());
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Relasi many-to-many lewat tabel pivot `exam_questions`.
     */
    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'exam_questions')
            ->withPivot(['position', 'points'])
            ->withTimestamps()
            ->orderByPivot('position');
    }

    public function questionsPivot(): HasMany
    {
        return $this->hasMany(ExamQuestion::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    /**
     * Status efektif berdasarkan jam server — mencegah siswa melihat
     * ujian yang jadwalnya belum dibuka.
     */
    public function effectiveStatus(): ExamStatus
    {
        return ExamStatus::fromSchedule($this->start_time, $this->end_time);
    }

    public function isOpenForStudent(): bool
    {
        return $this->effectiveStatus() === ExamStatus::Ongoing;
    }
}
