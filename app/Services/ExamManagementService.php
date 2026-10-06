<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\Question;
use Carbon\Carbon;

/**
 * Logika bisnis Kelola Ujian (PRD § 2E) — Controller tetap tipis.
 *
 * Yang hidup di sini:
 *  - pembuatan ujian + token PIN 6 karakter unik,
 *  - sinkronisasi pivot `exam_questions` (position + points),
 *  - penandaan kelas tujuan (`exam_classes`, PRD § 2D),
 *  - kunci jadwal/mapel/paket soal/kelas saat ujian sudah punya sesi siswa.
 */
final class ExamManagementService
{
    public function __construct(private readonly ClassTagService $classTags) {}

    /**
     * Buat ujian baru beserta paket soalnya.
     *
     * @param  array<string, mixed>  $validated
     */
    public function create(array $validated, int $creatorId): Exam
    {
        $start = Carbon::parse((string) $validated['start_time']);
        $end = Carbon::parse((string) $validated['end_time']);

        $exam = Exam::query()->create([
            'subject_id' => (int) $validated['subject_id'],
            'created_by' => $creatorId,
            'title' => trim((string) $validated['title']),
            'description' => $this->nullableString($validated['description'] ?? null),
            'duration_minutes' => (int) $validated['duration_minutes'],
            'start_time' => $start,
            'end_time' => $end,
            'token' => Exam::generateUniqueToken(),
            'max_violations' => (int) ($validated['max_violations'] ?? 3),
            'random_questions' => $this->checkbox($validated['random_questions'] ?? false),
            'random_options' => $this->checkbox($validated['random_options'] ?? false),
            'show_score' => $this->checkbox($validated['show_score'] ?? true),
            'passing_score' => $this->optionalNumber($validated['passing_score'] ?? null),
            // Status diturunkan dari jadwal, bukan disimpan permanen,
            // supaya `effectiveStatus()`, filter daftar, dan ekspektasi
            // siswa selalu satu suara (PRD § 2E). Bandingkan
            // `ExamStatus::fromSchedule()`.
            'status' => ExamStatus::fromSchedule($start, $end),
        ]);

        $this->syncQuestions($exam, $validated);
        $this->syncClasses($exam, $validated);

        return $exam;
    }

    /**
     * Perbarui ujian.
     *
     * Saat ujian sudah punya sesi siswa, jadwal, mapel, dan paket soal
     * TERKUNCI: jawaban siswa disimpan per `question_id`, jadi mengubah
     * paket/jadwal setelahnya akan merusak rekap. Formulir tidak mengirim
     * field-field itu, dan di sini tetap dijaga lagi (defense in depth) —
     * klien nakal tidak pernah dipercaya.
     *
     * @param  array<string, mixed>  $validated
     */
    public function update(Exam $exam, array $validated): Exam
    {
        $attributes = [
            'title' => trim((string) $validated['title']),
            'description' => $this->nullableString($validated['description'] ?? null),
            'max_violations' => (int) ($validated['max_violations'] ?? $exam->max_violations),
            'random_questions' => $this->checkbox($validated['random_questions'] ?? $exam->random_questions),
            'random_options' => $this->checkbox($validated['random_options'] ?? $exam->random_options),
            'show_score' => $this->checkbox($validated['show_score'] ?? $exam->show_score),
        ];

        $locked = $exam->sessions()->exists();

        if (! $locked) {
            $start = Carbon::parse((string) $validated['start_time']);
            $end = Carbon::parse((string) $validated['end_time']);

            $attributes['subject_id'] = (int) $validated['subject_id'];
            $attributes['duration_minutes'] = (int) $validated['duration_minutes'];
            $attributes['start_time'] = $start;
            $attributes['end_time'] = $end;
            $attributes['status'] = ExamStatus::fromSchedule($start, $end);
            /*
             * KKM hanya boleh diatur SEBELUM ada sesi siswa. Menariknya
             * setelah ujian selesai berarti menaikkan ambang batas atas
             * nilai yang sudah keluar — siswa yang tadinya Lulus menjadi
             * Remidial tanpa mengulang ujian. Formulir menyembunyikan
             * inputnya di mode terkunci dan `UpdateExamRequest::after()`
             * menolak field yang dikirim diam-diam; baris di sini
             * penjaga terakhirnya.
             */
            $attributes['passing_score'] = $this->optionalNumber($validated['passing_score'] ?? null);
        }

        $exam->update($attributes);

        if (! $locked) {
            $this->syncQuestions($exam, $validated);
            // Kelas tujuan ikut terkunci: menukarnya setelah siswa mengikuti
            // ujian membuat rekap nilai ujian itu menyesatkan.
            $this->syncClasses($exam, $validated);
        }

        return $exam->refresh();
    }

    /**
     * Sinkronkan penandaan kelas tujuan ujian (PRD § 2D).
     *
     * Nol label = berlaku untuk semua kelas.
     *
     * @param  array<string, mixed>  $validated
     */
    private function syncClasses(Exam $exam, array $validated): void
    {
        $this->classTags->syncExamClasses(
            $exam,
            $this->classTags->rawLabels($validated),
        );
    }

    /**
     * Sinkronkan daftar soal ujian. `position` = urutan pilihan guru;
     * `points` = bobot per soal (default: poin bawaan soal di bank).
     *
     * @param  array<string, mixed>  $validated
     */
    private function syncQuestions(Exam $exam, array $validated): void
    {
        $questionIds = array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $id): int => (int) $id,
                (array) ($validated['question_ids'] ?? []),
            ),
            static fn (int $id): bool => $id > 0,
        )));

        $points = (array) ($validated['points'] ?? []);

        $defaults = Question::query()
            ->whereKey($questionIds)
            ->pluck('default_points', 'id');

        $pivot = [];

        foreach ($questionIds as $position => $questionId) {
            $point = $points[$questionId] ?? $defaults[$questionId] ?? 10;

            $pivot[$questionId] = [
                'position' => $position + 1,
                'points' => (int) $point,
            ];
        }

        $exam->questions()->sync($pivot);
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Checkbox HTML tidak mengirim nilai saat tidak dicentang; sentinel
     * "0" yang ikut terkirim harus diperlakukan sebagai false.
     */
    private function checkbox(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * Angka opsional (KKM). String kosong dari `<input type="number">` yang
     * tidak diisi berarti "tanpa KKM", jadi harus jadi `null` — kalau
     * di-cast ke float ia akan menjadi 0.00, dan 0% membuat setiap nilai
     * berarti "lulus", bukan "belum ada ambang". Angka 0 yang benar
     * (KKM 0%) tetap dihormati karena sudah lewat validasi `numeric`.
     */
    private function optionalNumber(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}
