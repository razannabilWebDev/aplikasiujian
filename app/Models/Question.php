<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'subject_id',
    'batch_id',
    'created_by',
    'type',
    'text',
    'image_path',
    'options_json',
    'correct_answer',
    'category',
    'default_points',
])]
class Question extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'options_json' => 'array',
            'default_points' => 'integer',
        ];
    }

    /**
     * Pencarian & kategorisasi bank soal (PRD § 2D).
     *
     * @param  Builder<Question>  $query
     */
    public function scopeSearch(Builder $query, ?string $keyword = null): void
    {
        if (blank($keyword)) {
            return;
        }

        $query->where('text', 'like', '%'.$keyword.'%');
    }

    /**
     * @param  Builder<Question>  $query
     */
    public function scopeOfSubject(Builder $query, int $subjectId): void
    {
        $query->where('subject_id', $subjectId);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * Grup impor tempat soal ini berasal (PRD § 2C/2D). Null = dibuat manual
     * atau data sebelum fitur grup impor — ditampilkan di grup "Soal dibuat
     * manual".
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(QuestionBatch::class, 'batch_id');
    }

    /**
     * Ujian yang memakai soal ini — dipakai guard penghapusan grup
     * (`QuestionBatch::hasUsage()`, `QuestionBatchPolicy::delete`).
     */
    public function exams(): BelongsToMany
    {
        return $this->belongsToMany(Exam::class, 'exam_questions');
    }

    /**
     * Kelas yang ditagih pada soal ini (PRD § 2D).
     *
     * Nol baris = berlaku untuk semua kelas. Eager load dengan
     * `with('classTags')` — daftar Bank Soal menampilkan badge kelas per
     * soal, jadi tanpa eager load tiap baris akan menambah satu query.
     *
     * @see QuestionClass untuk alasan pakai pivot model, bukan belongsToMany.
     *
     * @return HasMany<QuestionClass, $this>
     */
    public function classTags(): HasMany
    {
        return $this->hasMany(QuestionClass::class, 'question_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isMultipleChoice(): bool
    {
        return $this->type === QuestionType::MultipleChoice;
    }

    /**
     * URL publik gambar soal, atau null jika soal tidak bergambar.
     */
    public function imageUrl(): ?string
    {
        return $this->image_path ? asset('storage/'.$this->image_path) : null;
    }
}
