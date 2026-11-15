<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $code
 */
#[Fillable(['name', 'code', 'description'])]
class Subject extends Model
{
    use HasFactory;

    /**
     * Pencarian daftar mata pelajaran (nama ATAU kode).
     *
     * `code` ikut dicari karena kode adalah cara singkat guru mengenali mapel
     * ("MTK"), dan kolomnya hanya 20 karakter.
     *
     * @param  Builder<Subject>  $query
     */
    public function scopeSearch(Builder $query, ?string $keyword = null): void
    {
        if (blank($keyword)) {
            return;
        }

        $query->where(function (Builder $query) use ($keyword): void {
            $query->where('name', 'like', '%'.$keyword.'%')
                ->orWhere('code', 'like', '%'.$keyword.'%');
        });
    }

    /**
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class);
    }

    /**
     * @return HasMany<Exam, $this>
     */
    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    /**
     * Guru-guru pengampu mapel ini (PRD § 4H "Guru Pengampu Mapel").
     *
     * Sumber "guru se-mapel" untuk fitur salin ujian — TIDAK mengubah hak
     * edit/hapus soal & ujian milik guru mana pun.
     *
     * @return BelongsToMany<User, $this>
     */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'teacher_subjects', 'subject_id', 'user_id')
            ->withTimestamps();
    }

    /**
     * True kalau mapel sudah dipakai minimal satu soal atau satu ujian.
     *
     * Dua jalur, dan itu disengaja (pola sama dengan `Exam::hasSessions`):
     *
     *  - Kalau `questions_count`/`exams_count` sudah ada di baris (diisi
     *    `withCount()` di daftar mata pelajaran), jawabannya sudah ada di sana:
     *    nol query tambahan. Tanpa ini `SubjectPolicy::delete()` dipanggil
     *    sekali per baris di `@can('delete', $subject)` dan halaman daftar
     *    menjalankan dua query per mapel.
     *  - Kalau atributnya tidak ada, jatuh ke query. Form edit memeriksa satu
     *    model saja, jadi satu query di sini wajar.
     *
     * FALLBACK WAJIB query, bukan `?? 0`: kalau atribut tidak termuat lalu
     * dijawab "belum terpakai", `SubjectPolicy::delete()` akan mengizinkan
     * penghapusan mapel yang masih dipakai dan meninggalkan baris yatim.
     */
    public function hasUsage(): bool
    {
        if (array_key_exists('questions_count', $this->attributes)
            && array_key_exists('exams_count', $this->attributes)) {
            return (int) $this->attributes['questions_count'] > 0
                || (int) $this->attributes['exams_count'] > 0;
        }

        return $this->questions()->exists() || $this->exams()->exists();
    }
}
