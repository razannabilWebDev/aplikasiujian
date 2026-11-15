<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\QuestionType;
use App\Http\Requests\Question\StoreQuestionRequest;
use App\Models\Question;
use App\Models\QuestionBatch;
use App\Support\HtmlSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Logika bisnis Bank Soal (PRD § 2D) — Controller tetap tipis, aturan
 * penyimpanan soal (sanitasi, opsi pilihan ganda, gambar) hidup di sini.
 */
final class QuestionBankService
{
    public function __construct(private readonly ClassTagService $classTags) {}

    /**
     * Buat butir soal baru, termasuk menyimpan gambar dan merapikan HTML.
     *
     * `$batchId` mengaitkan soal ke grup impor (PRD § 2C/2D). Null = soal
     * dibuat manual satu-satu → tampil di grup "Soal dibuat manual".
     *
     * @param  array<string, mixed>  $validated
     */
    public function create(
        array $validated,
        int $creatorId,
        ?UploadedFile $image = null,
        ?int $batchId = null,
    ): Question {
        $question = Question::query()->create([
            'subject_id' => (int) $validated['subject_id'],
            'batch_id' => $batchId,
            'created_by' => $creatorId,
            'type' => (string) $validated['type'],
            'text' => HtmlSanitizer::sanitize((string) $validated['text']),
            // `?? null` wajib: aturan `nullable` membuat kunci ini HILANG dari
            // `validated()` kalau tidak dikirim sama sekali (bukan bernilai
            // null), jadi akses tanpa penjaga = "Undefined array key" = 500.
            'category' => ($validated['category'] ?? null) !== null && $validated['category'] !== ''
                ? (string) $validated['category']
                : null,
            'default_points' => (int) $validated['default_points'],
            'image_path' => $this->storeImage($image),
            'options_json' => $this->optionsPayload($validated),
            'correct_answer' => $this->correctAnswer($validated),
        ]);

        $this->classTags->syncQuestionClasses(
            $question,
            $this->classTags->rawLabels($validated),
        );

        return $question;
    }

    /**
     * Perbarui butir soal. Gambar baru menggantikan gambar lama; gambar
     * tidak bisa dihapus tanpa menggantinya (anti-regresi rekap nilai).
     *
     * @param  array<string, mixed>  $validated
     */
    public function update(Question $question, array $validated, ?UploadedFile $image = null): Question
    {
        if ($image !== null && ! $image->getError()) {
            $this->deleteImage($question->image_path);
        }

        $question->update([
            'subject_id' => (int) $validated['subject_id'],
            'type' => (string) $validated['type'],
            'text' => HtmlSanitizer::sanitize((string) $validated['text']),
            // Sama seperti di create(): kunci `category` bisa saja tidak ada
            // di dalam `validated()` meski aturannya `nullable`.
            'category' => ($validated['category'] ?? null) !== null && $validated['category'] !== ''
                ? (string) $validated['category']
                : null,
            'default_points' => (int) $validated['default_points'],
            'image_path' => $image !== null && ! $image->getError()
                ? $this->storeImage($image)
                : $question->image_path,
            'options_json' => $this->optionsPayload($validated),
            'correct_answer' => $this->correctAnswer($validated),
        ]);

        $this->classTags->syncQuestionClasses(
            $question,
            $this->classTags->rawLabels($validated),
        );

        return $question;
    }

    /**
     * Hapus (soft delete) butir soal. Pivot ujian yang belum dimulai ikut
     * tersembunyi karena relasi `questions` memfilter soft delete — lihat
     * Catatan Teknis № 31 di tasklist.
     */
    public function delete(Question $question): void
    {
        $question->delete();
    }

    /**
     * Hapus SATU GRUP impor sekaligus (PRD § 2C/2D).
     *
     * Guard pemakaian ada di `QuestionBatchPolicy::delete` (menolak 403 dan
     * menyembunyikan tombol via `@can`) dan dijaga LAGI di sini (defense in
     * depth): kalau ada soal yang terpasang di ujian di sela-sela dua
     * permintaan, penghapusan massal batal — rekap nilai menunjuk
     * `question_id` per jawaban siswa, tidak boleh hilang.
     *
     * Transaksi menutup celah nyata: soft-delete soal lama saja, lalu proses
     * mati sebelum baris grup ikut hilang — grup kosong tanpa jejak. Dengan
     * transaksi, keduanya naik atau tidak sama sekali.
     */
    public function deleteBatch(QuestionBatch $batch): void
    {
        if ($batch->hasUsage()) {
            throw ValidationException::withMessages([
                'batch' => 'Grup ini masih berisi soal yang terpasang di ujian, sehingga tidak bisa dihapus sekaligus.',
            ]);
        }

        DB::transaction(function () use ($batch): void {
            $batch->questions()->each(fn (Question $question) => $question->delete());
            $batch->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function optionsPayload(array $validated): ?array
    {
        $type = (string) $validated['type'];

        // Soal uraian WAJIB menyimpan null pada kedua kolom opsi. Kalau
        // `options_json` terisi, `option_map` ikut ter-expand dan auto-save
        // memperlakukan jawaban bebas sebagai label pilihan (lihat
        // database/seeders/ExamSeeder.php).
        if ($type !== QuestionType::MultipleChoice->value) {
            return null;
        }

        $options = array_filter(
            $validated['options'] ?? [],
            static fn (mixed $value): bool => is_string($value) && trim($value) !== '',
        );

        $payload = [];
        foreach (StoreQuestionRequest::OPTION_LABELS as $label) {
            if (isset($options[$label]) && is_string($options[$label])) {
                $payload[$label] = trim($options[$label]);
            }
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function correctAnswer(array $validated): ?string
    {
        $type = (string) $validated['type'];

        if ($type !== QuestionType::MultipleChoice->value) {
            return null;
        }

        return (string) $validated['correct_answer'];
    }

    private function storeImage(?UploadedFile $image): ?string
    {
        if ($image === null || $image->getError()) {
            return null;
        }

        return $image->store('questions', 'public');
    }

    private function deleteImage(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk('public')->delete($path);
    }
}
