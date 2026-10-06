<?php

declare(strict_types=1);

namespace App\Http\Requests\Question;

use App\Enums\QuestionType;
use App\Support\ClassLabel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi pembuatan soal di Bank Soal (PRD § 2D).
 *
 * Yang dijaga di sini hanya BENTUK input. Sanitasi HTML teks dilakukan di
 * QuestionBankService::sanitizeText() — request ini tidak pernah menyimpan
 * teks apa pun.
 */
class StoreQuestionRequest extends FormRequest
{
    /**
     * Label opsi pilihan ganda yang diperbolehkan (A s.d. E).
     *
     * @var array<int, string>
     */
    public const OPTION_LABELS = ['A', 'B', 'C', 'D', 'E'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'type' => ['required', Rule::in(QuestionType::values())],
            /*
             * Teks boleh berisi HTML dari editor rich-text ({!! !!} saat
             * render). Panjang dibatasi 5000 karakter dan DIRAPIKAN oleh
             * HtmlSanitizer di service — bukan di sini.
             */
            'text' => ['required', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:80'],
            'default_points' => ['required', 'integer', 'min:1', 'max:100'],
            'image' => ['nullable', 'image', 'max:2048'],
            /*
             * Penandaan kelas (PRD § 2D). Dua sumber input digabung di
             * ClassTagService::rawLabels(): `class_names[]` dari checkbox,
             * `new_classes` dari teks yang dipisah koma.
             *
             * Batas panjang label diambil dari ClassLabel::MAX_LENGTH yang
             * sama dengan kolom `users.class_name` — bukan angka bulat
             * yang ditulis ulang di sini, supaya tidak bisa meleset dari
             * skema.
             */
            'class_names' => ['nullable', 'array', 'max:20'],
            'class_names.*' => ['string', 'max:'.ClassLabel::MAX_LENGTH],
            'new_classes' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->isMultipleChoice()) {
            $rules['options'] = ['required', 'array', 'min:2', 'max:5'];
            $rules['options.*'] = ['required', 'string', 'max:500'];
            $rules['correct_answer'] = ['required', 'string', Rule::in(self::OPTION_LABELS)];
        }

        return $rules;
    }

    /**
     * Menegakkan aturan yang butuh konteks lintas kolom: kunci jawaban
     * harus menunjuk ke salah satu opsi yang benar-benar terisi.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->isMultipleChoice()) {
                    return;
                }

                $options = $this->input('options') ?? [];

                $unknownLabels = array_diff(array_keys($options), self::OPTION_LABELS);
                if ($unknownLabels !== []) {
                    $validator->errors()->add('options', 'Label opsi tidak sah.');
                }

                $filled = array_keys(array_filter(
                    $options,
                    static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
                ));

                if (! in_array($this->input('correct_answer'), $filled, true)) {
                    $validator->errors()->add(
                        'correct_answer',
                        'Kunci jawaban harus salah satu opsi yang terisi.',
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'subject_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'type.required' => 'Jenis soal wajib dipilih.',
            'type.in' => 'Jenis soal tidak sah.',
            'text.required' => 'Teks soal wajib diisi.',
            'text.max' => 'Teks soal terlalu panjang (maksimal 5000 karakter).',
            'default_points.required' => 'Poin wajib diisi.',
            'default_points.min' => 'Poin minimal 1.',
            'default_points.max' => 'Poin maksimal 100.',
            'image.image' => 'Berkas harus berupa gambar (JPG/PNG/WebP).',
            'image.max' => 'Ukuran gambar maksimal 2 MB.',
            'class_names.array' => 'Daftar kelas tidak sah.',
            'class_names.max' => 'Maksimal 20 kelas per soal.',
            'class_names.*.string' => 'Nama kelas harus berupa teks.',
            'class_names.*.max' => 'Nama kelas maksimal '.ClassLabel::MAX_LENGTH.' karakter.',
            'new_classes.string' => 'Daftar kelas tambahan harus berupa teks.',
            'new_classes.max' => 'Daftar kelas tambahan terlalu panjang.',
            'options.required' => 'Opsi jawaban wajib diisi.',
            'options.min' => 'Minimal 2 opsi jawaban.',
            'options.max' => 'Maksimal 5 opsi jawaban.',
            'options.*.required' => 'Teks opsi tidak boleh kosong.',
            'options.*.max' => 'Teks opsi terlalu panjang (maksimal 500 karakter).',
            'correct_answer.required' => 'Kunci jawaban wajib dipilih.',
            'correct_answer.in' => 'Kunci jawaban tidak sah.',
        ];
    }

    public function isMultipleChoice(): bool
    {
        return $this->input('type') === QuestionType::MultipleChoice->value;
    }

    /**
     * Opsi yang terisi saja, dengan label A–E yang sudah terbukti sah.
     *
     * @return array<string, string>
     */
    public function filledOptions(): array
    {
        $payload = [];

        foreach (self::OPTION_LABELS as $label) {
            $value = $this->input("options.{$label}");
            if (is_string($value) && trim($value) !== '') {
                $payload[$label] = trim($value);
            }
        }

        return $payload;
    }
}
