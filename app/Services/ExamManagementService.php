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
 *  - kunci jadwal/mapel/paket soal/kelas saat ujian sudah punya sesi siswa,
 *  - salin ujian antar guru se-mapel (PRD § 4H "Sharing Ujian Se-Mapel").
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

    /**
     * Salin ujian milik guru pengampu mapel lain (PRD § 4H).
     *
     * Pembatasan disiplin salinan, semuanya dengan alasan keamanan:
     *
     *  - `created_by` = guru penyalin → ia langsung pemilik salinan
     *    (`update`/`delete` lulus `ExamPolicy` untuk dirinya sendiri), dan
     *    rekap nilai/kunci sesi ujian ASAL tidak bergeser sedikit pun.
     *  - Token PIN dibuat baru lewat `generateUniqueToken()` — kolom ini
     *    `unique`, dan membagikan token yang sama berarti siswa rekan bisa
     *    masuk ke ujian yang salah.
     *  - JADWAL DINETRALKAN ke masa lampau: status ujian diturunkan dari
     *    jadwal (`ExamStatus::fromSchedule()`, bukan kolom tersimpan), jadi
     *    menyalin jadwal ujian yang sedang berjalan akan membuat salinan
     *    langsung "Berlangsung" dan bisa dimasuki siswa dengan token barunya
     *    sebelum guru mengatur apa pun. Masa lampau = "Selesai" = tidak bisa
     *    dimasuki & tidak tampil di daftar siswa; guru wajib menyimpan
     *    jadwal baru lewat halaman edit (controller langsung mengarahkan ke
     *    sana) untuk mengaktifkan salinan.
     *  - Baris `exam_questions` disalin utuh (position + points). Soal TIDAK
     *    digandakan: salinan menunjuk baris `questions` yang sama, persis
     *    tujuan fitur ini — guru lain memakai soal tanpa mengimpor lagi.
     *  - Penandaan kelas tujuan ikut disalin. Kosongkan justru berbahaya:
     *    nol tag berarti "berlaku untuk semua kelas" (keputusan § 2D), jadi
     *    salinan harus mulai dari pembatasan ujian asal.
     *
     * @return Exam salinan baru (sudah tersimpan)
     */
    public function duplicate(Exam $exam, int $forUserId): Exam
    {
        $copy = $exam->replicate(['token', 'created_by', 'status']);

        $start = now()->subMinutes(10);
        $end = now()->subMinutes(5);

        $copy->created_by = $forUserId;
        $copy->token = Exam::generateUniqueToken();
        $copy->start_time = $start;
        $copy->end_time = $end;
        // Kolom `status` ikut dikunci ke turunan jadwal netral — bukan dari
        // ujian asal, yang bisa basi (mis. asalnya "Berlangsung").
        $copy->status = ExamStatus::fromSchedule($start, $end);

        $copy->save();

        $this->copyExamQuestions($exam, $copy);
        $this->copyClassTags($exam, $copy);

        return $copy;
    }

    /**
     * Salin paket soal (pivot `exam_questions`) — position & points utuh.
     */
    private function copyExamQuestions(Exam $source, Exam $copy): void
    {
        $rows = $source->questionsPivot()
            ->orderBy('position')
            ->get(['question_id', 'position', 'points']);

        foreach ($rows as $row) {
            $copy->questionsPivot()->create([
                'question_id' => $row->question_id,
                'position' => $row->position,
                'points' => $row->points,
            ]);
        }
    }

    /**
     * Salin penandaan kelas tujuan. Nol tag pada ujian asal tetap disalin
     * sebagai nol tag — maknanya "semua kelas" secara sengaja, bukan
     * kelalaian salinan.
     */
    private function copyClassTags(Exam $source, Exam $copy): void
    {
        $source->loadMissing('classTags');

        $this->classTags->syncExamClasses(
            $copy,
            $source->classTags->pluck('class_name')->all(),
        );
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
