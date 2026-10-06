<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model pivot untuk tabel `exam_classes` (PRD § 2D).
 *
 * Alasan memakai pivot model dan bukan `belongsToMany()` sama dengan
 * {@see QuestionClass}: tabel ini menyimpan label kelas bebas, bukan key
 * model `Exam`, jadi join `belongsToMany` akan dibangun di kolom yang salah.
 */
#[Fillable(['exam_id', 'class_name'])]
class ExamClass extends Model
{
    /**
     * Tabel pivot 2 kolom ini tidak punya `created_at`/`updated_at` — yang
     * disimpan cuma penandaan kelas, tidak ada audit yang perlu disimpan.
     */
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'exam_id' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }
}
