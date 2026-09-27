<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi payload auto-save jawaban (skills/ajax_autosave.md § 2).
 *
 * Yang divalidasi di sini hanya BENTUK input. Aturan "label mana yang
 * sah untuk soal ini" tidak bisa diperiksa di sini karena baru diketahui
 * setelah baris `student_answers` dibaca -- aturan itu ada di
 * ExamSessionService::saveAnswer().
 *
 * Kepemilikan sesi dan sisa waktu TIDAK diperiksa di sini; keduanya
 * ditangani middleware `exam.active`.
 */
class SaveAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'question_id' => ['required', 'integer', Rule::exists('questions', 'id')],
            /*
             * Batas 2000 karakter, BUKAN 8.
             *
             * `answer` serves two question types at once: label pilihan
             * ganda (A/B/C/D) dan jawaban uraian bebas. Aturan `max:8`
             * asalnya mengasumsikan semua soal pilihan ganda, sehingga
             * SETIAP jawaban uraian yang lebih dari 8 karakter akan ditolak
             * dengan 422. Bug itu tidak pernah terlihat di Fase 1A karena
             * seluruh test auto-save hanya mengirim label satu karakter.
             *
             * Aturan label yang sebenarnya ("harus salah satu key
             * `option_map` milik soal ini") TIDAK ikut dilonggarkan -- ia
             * ditegakkan di ExamSessionService::normalizeAnswer(), yang
             * satu-satunya tempat yang bisa membaca peta opsi. Di sini
             * hanya bentuk input yang dijaga.
             */
            'answer' => ['nullable', 'string', 'max:2000'],
            'is_doubtful' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'question_id.required' => 'Nomor soal wajib diisi.',
            'question_id.exists' => 'Soal tidak ditemukan.',
            'answer.max' => 'Jawaban terlalu panjang (maksimal 2000 karakter).',
        ];
    }

    public function questionId(): int
    {
        return (int) $this->validated('question_id');
    }

    public function answerLabel(): ?string
    {
        $answer = $this->validated('answer');

        return $answer === null || $answer === '' ? null : (string) $answer;
    }

    public function isDoubtful(): bool
    {
        return (bool) $this->boolean('is_doubtful');
    }
}
