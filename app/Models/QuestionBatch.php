<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grup impor Bank Soal (PRD § 2C/2D) — "folder import" di dalam folder
 * mapel.
 *
 * Satu proses simpan dari pratinjau Import Word = satu baris di sini. Soal
 * yang dibuat manual satu-satu TIDAK punya baris ini (`batch_id = null`)
 * dan tampil di grup "Soal dibuat manual" — makanya kolom-kolomnya boleh
 * nullable dan tidak ada data lama yang perlu dimigrasikan.
 *
 * `source` dibuat sebagai kolom (bukan enum PHP) karena saat ini hanya ada
 * satu nilai yang sah (`SOURCE_IMPORT`); kalau nanti ada sumber lain,
 * konstanta baru di sini + satu cabang label, bukan mengubah skema lagi.
 */
#[Fillable(['subject_id', 'created_by', 'source', 'file_name'])]
class QuestionBatch extends Model
{
    public const SOURCE_IMPORT = 'import';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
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
     * Soal-soal anggota grup, terurut seperti di bank. FK-nya `batch_id`
     * (bukan tebakan default `question_batch_id`).
     *
     * @return HasMany<Question, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'batch_id');
    }

    /**
     * Label header grup di Bank Soal — nama berkas asal, atau fallback.
     */
    public function label(): string
    {
        $name = trim((string) $this->file_name);

        return $name !== ''
            ? $name
            : 'Impor '.$this->created_at?->format('d M Y H:i');
    }

    /**
     * True kalau minimal satu soal di grup ini sudah terpasang di ujian.
     *
     * Pola yang sama dengan `Subject::hasUsage()` dan `Exam::hasSessions()`:
     * jika atribut `used_questions_count` ada (diisi `withCount` dengan
     * subselect `whereHas('exams')` di daftar Bank Soal), jawabannya sudah
     * ada di baris — nol query tambahan saat `QuestionBatchPolicy::delete`
     * dipanggil per header grup. Tanpa atribut, jatuh ke query.
     *
     * FALLBACK WAJIB query, bukan `?? 0`: jika atribut tidak termuat lalu
     * dijawab "belum dipakai", grup yang berisi soal terpasang bisa ikut
     * terhapus dan merusak rekap nilai.
     */
    public function hasUsage(): bool
    {
        if (array_key_exists('used_questions_count', $this->attributes)) {
            return (int) $this->attributes['used_questions_count'] > 0;
        }

        return $this->questions()
            ->whereHas('exams')
            ->exists();
    }

    /**
     * Urutan header grup di Bank Soal: impor terbaru dulu.
     *
     * @param  Builder<QuestionBatch>  $query
     */
    public function scopeLatestFirst(Builder $query): void
    {
        $query->orderByDesc('created_at')->orderByDesc('id');
    }
}
