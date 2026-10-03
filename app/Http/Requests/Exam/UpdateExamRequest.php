<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use App\Models\Exam;
use App\Models\Question;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi perubahan ujian (PRD § 2E, item 4.2).
 *
 * Saat ujian sudah punya sesi siswa, jadwal, mapel, dan paket soal
 * TERKUNCI — formulir tidak mengirimnya, dan kiriman nakal yang mencoba
 * mengubahnya ditolak di sini (plus dijaga lagi di ExamManagementService).
 */
class UpdateExamRequest extends FormRequest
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
            'subject_id' => ['sometimes', 'integer', Rule::exists('subjects', 'id')],
            'description' => ['nullable', 'string', 'max:2000'],
            'duration_minutes' => ['sometimes', 'integer', 'min:5', 'max:600'],
            'start_time' => ['sometimes', 'date'],
            'end_time' => ['sometimes', 'date'],
            'max_violations' => ['nullable', 'integer', 'min:1', 'max:20'],
            'random_questions' => ['nullable', 'boolean'],
            'random_options' => ['nullable', 'boolean'],
            'show_score' => ['nullable', 'boolean'],
            // KKM terkunci begitu ujian punya sesi (lihat `after()` di bawah).
            'passing_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'question_ids' => ['sometimes', 'array', 'min:1'],
            'question_ids.*' => ['integer', Rule::exists('questions', 'id')->whereNull('deleted_at')],
            'points' => ['array'],
            'points.*' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                /** @var Exam|null $exam */
                $exam = $this->route('exam');

                if ($exam === null || $exam->sessions()->exists()) {
                    // Ujian sudah berjalan: hanya judul/deskripsi/konfigurasi
                    // yang boleh berubah. Field terkunci yang ikut terkirim
                    // ditolak dengan pesan jelas, bukan diam-diam diabaikan.
                    //
                    // `passing_score` ikut terkunci dengan alasan yang sama
                    // seperti jadwal: menaikkan KKM setelah ujian selesai akan
                    // mengubah Lulus menjadi Remidial untuk siswa yang sudah
                    // mengikuti ujian.
                    foreach (['subject_id', 'duration_minutes', 'start_time', 'end_time', 'question_ids'] as $field) {
                        if ($this->filled($field)) {
                            $validator->errors()->add(
                                $field,
                                'Soal, jadwal, dan mata pelajaran terkunci karena ujian sudah berjalan.',
                            );
                        }
                    }

                    if ($this->filled('passing_score')) {
                        $validator->errors()->add(
                            'passing_score',
                            'KKM terkunci karena ujian sudah berjalan.',
                        );
                    }

                    return;
                }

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
            'subject_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'description.max' => 'Deskripsi terlalu panjang (maksimal 2000 karakter).',
            'duration_minutes.integer' => 'Durasi ujian harus berupa angka menit.',
            'duration_minutes.min' => 'Durasi ujian minimal 5 menit.',
            'duration_minutes.max' => 'Durasi ujian maksimal 600 menit.',
            'start_time.date' => 'Format waktu mulai tidak sah.',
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
            'question_ids.array' => 'Daftar soal tidak sah.',
            'question_ids.min' => 'Pilih minimal satu soal untuk ujian ini.',
            'question_ids.*.integer' => 'Daftar soal berisi nilai tidak sah.',
            'question_ids.*.exists' => 'Ada soal yang tidak ditemukan di bank soal.',
            'points.array' => 'Daftar poin tidak sah.',
            'points.*.integer' => 'Poin harus berupa angka.',
            'points.*.min' => 'Poin minimal 1.',
            'points.*.max' => 'Poin maksimal 100.',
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

        $subjectId = (int) ($this->input('subject_id') ?? $this->route('exam')?->subject_id);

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
