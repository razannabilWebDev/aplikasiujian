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
     * Apakah soal jawaban ini sudah di-soft-delete?
     *
     * Bedanya dengan `question === null` itu penting, dan tidak boleh
     * disamakan. `question()` memakai `belongsTo` biasa, sehingga ia
     * mengembalikan `null` untuk soal yang sudah di-soft-delete. Dua kondisi
     * itu require tindakan yang BERBEDA:
     *
     *  - `question === null` karena baris soal hilang permanen (foreign key
     *    `cascadeOnDelete` sebenarnya sudah menghapus baris jawabannya, jadi
     *    kondisi ini praktis tak tercapai) -> tidak ada yang bisa dilakukan.
     *  - soal masih ada tapi di-soft-delete -> jawabannya masih terbaca dan
     *    masih ditampilkan, tapi soal ini DIKECUALIKAN dari penilaian.
     *
     * Alasan pengecualiannya mengikuti `Exam::questions()` yang tidak memakai
     * `withTrashed()`: `max_score` sesi tidak menghitung soal yang
     * di-soft-delete, dan `ExamSessionService::grade()` juga melewatinya.
     * Kalau soal seperti ini boleh dinilai manual, nilainya masuk ke
     * pembilang tanpa pernah masuk ke penyebut -- persentase rekap jadi
     * angka yang tidak bisa dijelaskan.
     *
     * ⚠️ Eager loading: relasi `question` di sini harus sudah dimuat DENGAN
     * `withTrashed()`, kalau tidak `trashedQuestion()` selalu `false` untuk
     * soal yang sudah dihapus. Halaman drilldown sudah melakukannya lewat
     * `ReportController::showSession()`.
     */
    public function trashedQuestion(): bool
    {
        return $this->question !== null && $this->question->trashed();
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

    /**
     * Apakah jawaban ini sudah dinilai (benar/salah) oleh auto-grading.
     *
     * PENTING: `is_correct` di-cast `boolean`, dan cast boolean Laravel
     * mengubah nilai NULL menjadi `false`. Jadi di level model,
     * `$answer->is_correct === null` SELALU tidak berlaku — termasuk untuk
     * soal uraian yang justru belum dinilai. Satu-satunya sumber kebenaran
     * adalah nilai mentah di database, karena `ExamSessionService::grade()`
     * hanya mengisi kolom ini untuk pilihan ganda.
     *
     * Tanpa helper ini, halaman rekap akan menampilkan soal uraian yang
     * belum dinilai sebagai "Salah" — persis status yang tidak boleh
     * diasosiasikan dengan siswa sebelum nilainya benar-benar dihitung.
     */
    public function isGraded(): bool
    {
        return ($this->getAttributes()['is_correct'] ?? null) !== null;
    }

    /**
     * Label TAMPIL dari kunci jawaban pilihan ganda, atau null untuk soal
     * uraian / kunci yang tidak ditemukan.
     *
     * Dibalik dari `option_map` (label tampil -> label asli) supaya halaman
     * rekap menampilkan kunci pada posisi yang sama seperti yang dilihat
     * siswa. Kalau kunci ditampilkan dengan label asli sementara opsi sudah
     * diacak, guru akan mengira auto-grading salah — padahal yang berbeda
     * hanya hurufnya.
     */
    public function displayKey(): ?string
    {
        $key = $this->question?->correct_answer;

        if ($key === null || $key === '') {
            return null;
        }

        // Tanpa peta (opsi tidak diacak), label kunci == label asli.
        if (($this->option_map ?? []) === []) {
            return $key;
        }

        $originalToDisplay = array_flip($this->option_map);

        return $originalToDisplay[$key] ?? null;
    }
}
