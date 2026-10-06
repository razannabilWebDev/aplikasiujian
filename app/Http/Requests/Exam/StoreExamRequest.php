<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use App\Models\Question;
use App\Support\ClassLabel;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi pembuatan ujian (PRD § 2E, item 4.2).
 *
 * Wajib minimal satu soal, dan seluruh soal harus berasal dari mapel yang
 * sama dengan ujian (soal di luar mapel ditolak). Jadwal/soal belum terkunci
 * pada tahap pembuatan.
 */
class StoreExamRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:150'],
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'description' => ['nullable', 'string', 'max:2000'],
            // Durasi dalam menit; 5–600 agar angka mustahil (0 atau 60.000)
            // ditolak sejak input.
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'start_time' => ['required', 'date'],
            'end_time' => ['required', 'date'],
            'max_violations' => ['nullable', 'integer', 'min:1', 'max:20'],
            'random_questions' => ['nullable', 'boolean'],
            'random_options' => ['nullable', 'boolean'],
            'show_score' => ['nullable', 'boolean'],
            // KKM dalam persen 0–100. `nullable` (bukan default numerik)
            // supaya "belum ditetapkan" tetap berbeda dari 0 — lihat
            // ResultStatus::NoKkm.
            'passing_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'question_ids' => ['required', 'array', 'min:1'],
            'question_ids.*' => ['integer', Rule::exists('questions', 'id')->whereNull('deleted_at')],
            'points' => ['array'],
            'points.*' => ['nullable', 'integer', 'min:1', 'max:100'],
            // Penandaan kelas tujuan (PRD § 2D). Gabungan checkbox + teks
            // koma digabung di ClassTagService::rawLabels().
            'class_names' => ['nullable', 'array', 'max:20'],
            'class_names.*' => ['string', 'max:'.ClassLabel::MAX_LENGTH],
            'new_classes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Aturan lintas kolom yang tidak bisa ditulis sebagai rule tunggal:
     * batas akhir harus setelah waktu mulai, dan semua soal satu mapel.
     *
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->assertEndAfterStart($validator);
                $this->assertQuestionsMatchSubject($validator);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Judul ujian wajib diisi.',
            'title.max' => 'Judul ujian maksimal 150 karakter.',
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'subject_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'description.max' => 'Deskripsi terlalu panjang (maksimal 2000 karakter).',
            'duration_minutes.required' => 'Durasi ujian wajib diisi.',
            'duration_minutes.integer' => 'Durasi ujian harus berupa angka menit.',
            'duration_minutes.min' => 'Durasi ujian minimal 5 menit.',
            'duration_minutes.max' => 'Durasi ujian maksimal 600 menit.',
            'start_time.required' => 'Waktu mulai wajib diisi.',
            'start_time.date' => 'Format waktu mulai tidak sah.',
            'end_time.required' => 'Batas akhir wajib diisi.',
            'end_time.date' => 'Format batas akhir tidak sah.',
            'max_violations.integer' => 'Batas pelanggaran harus berupa angka.',
            'max_violations.min' => 'Batas pelanggaran minimal 1.',
            'max_violations.max' => 'Batas pelanggaran maksimal 20.',
            'random_questions.boolean' => 'Nilai acak urutan soal tidak sah.',
            'random_options.boolean' => 'Nilai acak opsi jawaban tidak sah.',
            'show_score.boolean' => 'Nilai visibilitas skor tidak sah.',
            'passing_score.numeric' => 'KKM harus berupa angka.',
            'passing_score.min' => 'KKM minimal 0.',
            'passing_score.max' => 'KKM maksimal 100.',
            'question_ids.required' => 'Pilih minimal satu soal untuk ujian ini.',
            'question_ids.array' => 'Daftar soal tidak sah.',
            'question_ids.min' => 'Pilih minimal satu soal untuk ujian ini.',
            'question_ids.*.integer' => 'Daftar soal berisi nilai tidak sah.',
            'question_ids.*.exists' => 'Ada soal yang tidak ditemukan di bank soal.',
            'points.array' => 'Daftar poin tidak sah.',
            'points.*.integer' => 'Poin harus berupa angka.',
            'points.*.min' => 'Poin minimal 1.',
            'points.*.max' => 'Poin maksimal 100.',
            'class_names.array' => 'Daftar kelas tidak sah.',
            'class_names.max' => 'Maksimal 20 kelas per ujian.',
            'class_names.*.string' => 'Nama kelas harus berupa teks.',
            'class_names.*.max' => 'Nama kelas maksimal '.ClassLabel::MAX_LENGTH.' karakter.',
            'new_classes.string' => 'Daftar kelas tambahan harus berupa teks.',
            'new_classes.max' => 'Daftar kelas tambahan terlalu panjang.',
        ];
    }

    private function assertEndAfterStart(Validator $validator): void
    {
        $start = $this->input('start_time');
        $end = $this->input('end_time');

        if (! is_string($start) || ! is_string($end)) {
            return;
        }

        if (Carbon::parse($end)->lte(Carbon::parse($start))) {
            $validator->errors()->add('end_time', 'Batas akhir harus setelah waktu mulai.');
        }
    }

    private function assertQuestionsMatchSubject(Validator $validator): void
    {
        $ids = array_values(array_filter(
            array_map('intval', (array) $this->input('question_ids', [])),
            static fn (int $id): bool => $id > 0,
        ));

        if ($ids === []) {
            return;
        }

        $subjectId = (int) $this->input('subject_id');

        $mismatch = Question::query()
            ->whereKey($ids)
            ->where('subject_id', '!=', $subjectId)
            ->count();

        if ($mismatch > 0) {
            $validator->errors()->add(
                'question_ids',
                'Semua soal harus berasal dari mata pelajaran yang sama dengan ujian.',
            );
        }
    }
}
