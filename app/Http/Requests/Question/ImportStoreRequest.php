<?php

declare(strict_types=1);

namespace App\Http\Requests\Question;

use App\Enums\QuestionType;
use App\Services\WordQuestionParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi isi ulang pratinjau hasil ekstraksi Word sebelum disimpan ke
 * Bank Soal. Aturan mengikuti StoreQuestionRequest (poin, opsi, kunci) dan
 * menegakkan batas jumlah butir per import.
 *
 * Baris dengan `keep = false` (soal yang dicabut guru di pratinjau) tetap
 * ikut ter-submit oleh form, jadi validasi per-butir hanya dievaluasi untuk
 * soal yang dipertahankan (`keptQuestions()`/`payloadFor()`).
 */
class ImportStoreRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'category' => ['nullable', 'string', 'max:80'],
            'questions' => ['required', 'array', 'min:1', 'max:'.WordQuestionParser::MAX_QUESTIONS],
            'questions.*.keep' => ['nullable', 'boolean'],
            'questions.*.type' => ['required', Rule::in(QuestionType::values())],
            'questions.*.text' => ['required', 'string', 'max:5000'],
            'questions.*.points' => ['required', 'integer', 'min:1', 'max:100'],
            'questions.*.options' => ['nullable', 'array', 'max:5'],
            /*
             * `nullable`, bukan `string` polos: pratinjau merender lima slot
             * opsi (A–E) dan hanya mengisinya yang berisi, jadi slot kosong
             * ikut terkirim sebagai `""` — yang oleh middleware
             * ConvertEmptyStringsToNull menjadi `null`. Tanpa `nullable`
             * setiap soal pilihan ganda dengan kurang dari 5 opsi gagal
             * dengan pesan teknis "must be a string". Slot kosong disaring
             * lagi di `filledOptions()`.
             */
            'questions.*.options.*' => ['nullable', 'string', 'max:500'],
            'questions.*.correct_answer' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $kept = $this->keptQuestions();

                if ($kept === []) {
                    $validator->errors()->add('questions', 'Pilih minimal satu soal untuk diimpor.');

                    return;
                }

                foreach ($kept as $index => $row) {
                    $this->checkMultipleChoice($validator, $index, $row);
                    $this->checkEssay($validator, $index, $row);
                }
            },
        ];
    }

    /**
     * Opsi/kunci wajib & sah untuk soal pilihan ganda.
     *
     * @param  array<string, mixed>  $row
     */
    private function checkMultipleChoice(Validator $validator, int $index, array $row): void
    {
        if ($row['type'] !== QuestionType::MultipleChoice->value) {
            return;
        }

        $path = "questions.{$index}";
        $options = is_array($row['options'] ?? null) ? $row['options'] : [];

        $filled = array_keys(array_filter(
            $options,
            static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        ));

        if (count($filled) < 2) {
            $validator->errors()->add("{$path}.options", 'Soal pilihan ganda wajib punya minimal 2 opsi terisi.');
        }

        $invalidLabels = array_diff(array_keys($options), StoreQuestionRequest::OPTION_LABELS);
        if ($invalidLabels !== []) {
            $validator->errors()->add("{$path}.options", 'Label opsi tidak sah.');
        }

        $correct = is_string($row['correct_answer'] ?? null) ? $row['correct_answer'] : null;
        if ($correct === null || ! in_array($correct, $filled, true)) {
            $validator->errors()->add(
                "{$path}.correct_answer",
                'Kunci jawaban wajib salah satu opsi yang terisi.',
            );
        }
    }

    /**
     * Soal uraian tidak boleh membawa opsi/kunci (data kunci bocor bisa
     * mengubah opsi yang tercetak ke siswa — defense-in-depth).
     *
     * @param  array<string, mixed>  $row
     */
    private function checkEssay(Validator $validator, int $index, array $row): void
    {
        if ($row['type'] !== QuestionType::Essay->value) {
            return;
        }

        $hasOptions = is_array($row['options'] ?? null)
            && array_filter($row['options'], static fn (mixed $v): bool => is_string($v) && trim($v) !== '') !== [];
        $hasKey = is_string($row['correct_answer'] ?? null) && $row['correct_answer'] !== '';

        if ($hasOptions || $hasKey) {
            $validator->errors()->add(
                "questions.{$index}.type",
                'Soal uraian tidak boleh memiliki opsi jawaban atau kunci.',
            );
        }
    }

    /**
     * Baris soal yang dipertahankan guru (`keep` tercentang), dengan bentuk
     * data yang sudah dibersihkan. Index = posisi butir di dokumen asli.
     *
     * Membaca INPUT MENTAH, bukan `validated()`: `validated()` melempar
     * ValidationException begitu ada satu saja rule dasar yang gagal — di
     * dalam `after()` itu berarti seluruh pesan kustom di bawah ini tidak
     * pernah sempat ditambahkan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function keptQuestions(): array
    {
        $kept = [];

        foreach ($this->rawQuestions() as $index => $row) {
            if (is_array($row) && $this->isKept($row)) {
                $kept[$index] = $row;
            }
        }

        return $kept;
    }

    /**
     * Baris `questions` dari input mentah; selalu array, tidak pernah melempar.
     *
     * @return array<array-key, mixed>
     */
    private function rawQuestions(): array
    {
        $rows = $this->validationData()['questions'] ?? null;

        return is_array($rows) ? $rows : [];
    }

    /**
     * Payload siap-tulis untuk satu butir, atau null bila butir dilewati.
     *
     * @return array<string, mixed>|null
     */
    public function payloadFor(int $index): ?array
    {
        $rows = $this->validated()['questions'] ?? [];
        if (! isset($rows[$index]) || ! $this->isKept($rows[$index])) {
            return null;
        }

        $row = $rows[$index];
        $isMultipleChoice = $row['type'] === QuestionType::MultipleChoice->value;
        $options = $isMultipleChoice ? $this->filledOptions($row['options'] ?? []) : [];

        return [
            'subject_id' => (int) $this->validated('subject_id'),
            'category' => $this->filledOrNull($this->validated('category')),
            'type' => (string) $row['type'],
            'text' => (string) $row['text'],
            'default_points' => (int) $row['points'],
            'options' => $options,
            'correct_answer' => $isMultipleChoice ? (string) $row['correct_answer'] : null,
            'image' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function isKept(array $row): bool
    {
        $keep = $row['keep'] ?? false;

        return $keep === true || $keep === 1 || $keep === '1' || $keep === 'true' || $keep === 'on';
    }

    /**
     * Opsi terisi saja, label A–E, tanpa memunculkan nilai kosong.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, string>
     */
    private function filledOptions(array $options): array
    {
        $payload = [];

        foreach (StoreQuestionRequest::OPTION_LABELS as $label) {
            $value = $options[$label] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $payload[$label] = trim($value);
            }
        }

        return $payload;
    }

    private function filledOrNull(mixed $value): ?string
    {
        if (is_string($value) && trim($value) !== '') {
            return trim($value);
        }

        return null;
    }
}
