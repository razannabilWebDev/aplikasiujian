<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model pivot untuk tabel `question_classes` (PRD § 2D).
 *
 * Kenapa pivot model, bukan `belongsToMany()`: `belongsToMany` mengharuskan
 * tabel pivot menyimpan **key model terkait**, dan join-nya dibangun dari
 * asumsi itu. `question_classes` menyimpan label kelas bebas ("X-A",
 * "XI IPA 1") yang sama sekali bukan key milik `Question` — sehingga
 * `belongsToMany` menghasilkan join yang salah
 * (`questions.id = question_classes.class_name`) dan relasi selalu kosong.
 * `sync()` tetap menulis baris yang terlihat benar, jadi kesalahan ini
 * baru muncul saat dibaca. Pola pivot model dipakai karena sudah dipakai
 * `ExamQuestion`, konsisten dengan tabel pivot lain di proyek ini.
 */
#[Fillable(['question_id', 'class_name'])]
class QuestionClass extends Model
{
    /**
     * Tabel pivot 2 kolom ini tidak punya `created_at`/`updated_at` — yang
     * disimpan cuma penandaan kelas, tidak ada audit yang perlu disimpan.
     * Tanpa ini Eloquent akan mencoba menulis timestamp dan gagal.
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'question_id' => 'integer',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
