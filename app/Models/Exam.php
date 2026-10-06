<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExamStatus;
use App\Policies\ExamPolicy;
use App\Support\ClassLabel;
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

    /**
     * Ujian yang boleh dilihat DAN dimasuki siswa tertentu, berdasarkan
     * penandaan kelas (PRD § 2D).
     *
     * **Dua baris sudah menjadi satu suara.** Diawalnya 2D hanya memberi
     * penandaan kelas sebagai metadata untuk guru: query daftar siswa tidak
     * menyentuhnya sama sekali, jadi ujian bertag `XI-A` tetap tampil untuk
     * siswa kelas `X`. Cousin per-model {@see self::isForStudent()} adalah
     * pasangan wajib dari scope ini — keduanya harus diperbarui bersama,
     * persis seperti `scopeOpenForStudent()` dan `isOpenForStudent()`.
     *
     * Kalau scope ini longgar sementara `isForStudent()` ketat, siswa melihat
     * ujian yang ditolak tokennya; kalau sebaliknya, ujian menghilang dari
     * daftar padahal tokennya benar. Dua-duanya rusak, jadi aturannya ditulis
     * sekali di sini dan dipakai dua tempat.
     *
     * **Dua pengecualian yang disengaja, keduanya mengarah ke "jangan pernah
     * mengunci siswa dari ujian":**
     *
     *  1. Ujian tanpa penandaan kelas = berlaku untuk semua kelas. Seluruh
     *     data sebelum 2D tidak punya baris pivot, jadi memperlakukannya
     *     sebagai "semua kelas" membuat fitur ini bisa dipasang tanpa
     *     mengubah data lama (keputusan 2D № 4).
     *  2. Siswa yang `class_name`-nya kosong TIDAK pernah dikunci. Tanpa kelas
     *     tidak ada informasi untuk memutuskan, dan mengunci siswa dari semua
     *     ujian bertag adalah kegagalan yang jauh lebih merusak daripada
     *     menampilkan satu ujian yang tidak dimaksudkan. Aturan ini juga
     *     berlaku bagi akun yang dibuat sebelum kolom `class_name` menjadi
     *     wajib.
     *
     * @param  Builder<Exam>  $query
     */
    public function scopeForStudent(Builder $query, User $student): void
    {
        $label = ClassLabel::normalize($student->class_name);

        if ($label === null) {
            return;
        }

        /*
         * `orWhereDoesntHave` HARUS di dalam closure. Ditulis di luar, `OR`
         * akan membatalkan seluruh `WHERE` lain pada query — termasuk
         * `openForStudent()` — sehingga siswa melihat ujian yang jadwalnya
         * belum dibuka. Pola yang sama dipakai `ClassTagService::filterExams()`.
         */
        $query->where(function (Builder $outer) use ($label): void {
            $outer
                ->whereHas(
                    'classTags',
                    static fn ($sub) => $sub->where('exam_classes.class_name', $label),
                )
                ->orWhereDoesntHave('classTags');
        });
    }

    /**
     * Pasangan per-model dari {@see self::scopeForStudent()}: apakah ujian ini
     * boleh dimasuki siswa tertentu berdasarkan kelasnya.
     *
     * Dipakai {@see ExamPolicy::join()} supaya gerbang token
     * memakai aturan yang sama persis dengan daftar ujian.
     */
    public function isForStudent(User $student): bool
    {
        $label = ClassLabel::normalize($student->class_name);

        if ($label === null) {
            return true;
        }

        // Pakai relasi yang sudah di-eager-load kalau ada. Tanpa ini, satu
        // query per ujian saat policy dipanggil dari daftar.
        if ($this->relationLoaded('classTags')) {
            $labels = $this->classTags->pluck('class_name');

            return $labels->isEmpty() || $labels->contains($label);
        }

        // "Tidak ada tag yang berbeda dari kelas saya" = nol tag (semua kelas)
        // atau semua tag memang kelas saya. Satu query, bukan dua.
        return ! $this->classTags()->where('class_name', '!=', $label)->exists();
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

    /**
     * Kelas tujuan ujian ini (PRD § 2D).
     *
     * Nol baris = berlaku untuk semua kelas. Eager load dengan
     * `with('classTags')`.
     *
     * Kelas ini TIDAK diturunkan dari soal-soalnya: kelas tujuan adalah
     * keputusan guru sendiri saat menyusun ujian, dan belum tentu sama
     * dengan kelas terbanyak dari soal yang dipilih.
     *
     * @see ExamClass untuk alasan pakai pivot model, bukan belongsToMany.
     *
     * @return HasMany<ExamClass, $this>
     */
    public function classTags(): HasMany
    {
        return $this->hasMany(ExamClass::class, 'exam_id', 'id');
    }

    /**
     * @return HasMany<ExamSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(ExamSession::class);
    }

    /**
     * Sudah punya sesi siswa atau belum — dipakai `ExamPolicy::delete()`
     * dan `$locked` pada form ujian.
     *
     * Dua jalur, dan itu disengaja:
     *
     *  - Kalau atribut `has_sessions` ada (diisi `withExists()` di daftar
     *    ujian), jawabannya sudah ada di baris yang sama. Nol query
     *    tambahan. Tanpa ini `ExamPolicy::delete()` dipanggil sekali per
     *    baris di `@can('delete', $exam)` dan halaman daftar ujian
     *    menjalankan satu query per ujian.
     *  - Kalau atributnya tidak ada, jatuh ke query. Halaman form ujian
     *    hanya memeriksa satu model, jadi satu query di sini wajar.
     *
     * `withExists()` dipakai, bukan `with('sessions')`: yang dibutuhkan
     * cuma satu boolean. `with()` akan menarik seluruh baris sesi hanya
     * untuk menjawab "ada atau tidak" — untuk ujian 200 siswa itu
     * ratusan baris per halaman daftar.
     */
    public function hasSessions(): bool
    {
        if (array_key_exists('has_sessions', $this->attributes)) {
            return (bool) $this->attributes['has_sessions'];
        }

        return $this->sessions()->exists();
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
