<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model pivot untuk tabel `exam_questions`.
 *
 * Sengaja bukan pivot anonymous agar `position` (urutan tampil) dan
 * `points` (bobot nilai) bisa diakses & diubah lewat Eloquent.
 */
#[Fillable(['exam_id', 'question_id', 'position', 'points'])]
class ExamQuestion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'points' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
