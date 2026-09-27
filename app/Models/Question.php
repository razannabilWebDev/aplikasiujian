<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuestionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'subject_id',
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
