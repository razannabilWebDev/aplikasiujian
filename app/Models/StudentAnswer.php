<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\StudentAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'session_id',
    'question_id',
    'answer',
    'is_doubtful',
    'is_correct',
    'score',
    'position',
    'option_map',
])]
class StudentAnswer extends Model
{
    /** @use HasFactory<StudentAnswerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_doubtful' => 'boolean',
            'is_correct' => 'boolean',
            'score' => 'decimal:2',
            'position' => 'integer',
            'option_map' => 'array',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class, 'session_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /**
     * Terjemahkan label jawaban yang TAMPIL ke siswa menjadi label jawaban
     * ASLI pada bank soal, memakai `option_map` yang diacak saat sesi dibuat.
     * Auto-grading selalu membandingkan terhadap label asli.
     */
    public function originalAnswer(): ?string
    {
        if ($this->answer === null) {
            return null;
        }

        return $this->option_map[$this->answer] ?? $this->answer;
    }

    /**
     * Opsi dalam urutan yang harus TAMPIL ke siswa untuk soal ini.
     *
     * Deskripsi:
     *   option_map = ['A' => 'C', 'B' => 'A', 'C' => 'D', 'D' => 'B']
     *   options_json['A'] = '24', ['B'] = '33', ['C'] = '42', ['D'] = '45'
     *   hasil      = ['A' => '42', 'B' => '24', 'C' => '45', 'D' => '33']
     *
     * Di-expand DI SERVER, bukan di JavaScript, supaya apa pun yang
     * dikirim ke browser benar-benar hanya label + teks opsi.
     * `correct_answer` tidak pernah ikut — kolom itu hanya dibaca
     * auto-grading (Fase 3) di sisi server.
     *
     * @return array<string, string>
     */
    public function displayOptions(): array
    {
        $options = $this->question?->options_json ?? [];

        if ($options === []) {
            return [];
        }

        $map = $this->option_map ?? [];

        $displayed = [];

        foreach (array_keys($options) as $label) {
            // Label yang tidak ada di peta berarti soal ini dibuat sebelum
            // opsi diacak (atau exam-nya `random_options` nonaktif).
            $displayed[$label] = $options[$map[$label] ?? $label] ?? '';
        }

        return $displayed;
    }

    /**
     * Label pilihan yang sah untuk soal ini -- daftar putih yang dipakai
     * frontend saat merender `<input type="radio">`.
     *
     * @return array<int, string>
     */
    public function optionLabels(): array
    {
        return array_keys($this->displayOptions());
    }
}
