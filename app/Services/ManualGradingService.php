<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\StudentAnswer;
use DomainException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penilaian manual soal uraian (sub-tahap 3C).
 *
 * Mengisi celah yang auto-grading tidak bisa tutup: `ExamSessionService::grade()`
 * dengan sengaja tidak menilai soal uraian, jadi `is_correct`/`score`-nya
 * tetap null sampai ada orang yang membacanya. Sebelum sub-tahap ini, tidak
 * ada jalan untuk menutup celah itu — dan `ResultStatus::AwaitingManual`
 * tidak akan pernah bisa dilepas, sehingga paket yang memuat uraian tidak
 * pernah menghasilkan status Lulus/Remidial.
 *
 * ATURAN SATU-SATUNYA SUMBER KEBENARAN: angka yang diketik guru.
 *
 * `is_correct` TIDAK pernah ditanyakan terpisah dari `score`, dan tidak
 * pernah dihitung dari perband lain. Ia diturunkan:
 *
 *     is_correct = score > 0
 *
 * Alasan memilih aturan ini, dan bukan tiga state (Benar / Parsial / Salah):
 *
 *  1. `ResultStatus` menghitung "menunggu penilaian" lewat
 *     `answers_ungraded` = `whereNull('is_correct')`. Kalau "parsial"
 *     diwakili `is_correct = null`, sesi itu tidak akan PERNAH keluar dari
 *     `AwaitingManual` — persis bug yang ada sebelum sub-tahap ini. Butuh
 *     kolom baru plus perubahan urutan `ResultStatus::fromSession()` yang
 *     tasklist tegaskan tidak boleh ditukar.
 *  2. Dua sumber kebenaran menghasilkan data yang bisa tidak konsisten:
 *     guru bisa mencetrik "Benar" lalu mengetik 3 dari 10. Dengan model ini
 *     satu-satunya input adalah angka, jadi tidak mungkin tidak konsisten
 *     karena tidak ada pilihan kedua yang bisa bertentangan.
 *  3. Kolom Benar/Salah di rekap memang konsep pilihan ganda. Dengan aturan
 *     ini kolom itu berarti "soal yang menyumbang poin", dan angka
 *    angka presisinya (`7 dari 10 poin`) selalu tampil di baris yang sama
 *     pada rekap maupun CSV. Tidak ada nuansa yang hilang, hanya dipindah ke
 *     tempat yang memang bisa menampilkannya.
 *
 * Konsekuensi yang perlu diingat: uraian parsial (mis. 7 dari 10) menambah
 * kolom BENAR di rekap. Itu pilihan sadar, bukan kelalaian — lihat
 * `resources/views/reports/show.blade.php` yang menjelaskan hal ini di kaki
 * tabel.
 */
class ManualGradingService
{
    public function __construct(private readonly ExamSessionService $sessions) {}

    /**
     * Nilai satu jawaban uraian, lalu hitung ulang total sesinya.
     *
     * Total sesi dihitung ulang dengan memanggil `ExamSessionService::grade()`.
     * Method itu meng-JUMLAHKAN `score` yang tersimpan, bukan menghitung dari
     * nol, jadi nilai uraian yang baru diisi ikut terhitung dan angka lama tidak
     * hilang. Pemanggilan ulang ini aman karena `grade()` melewati jawaban yang
     * sudah dinilai — termasuk jawaban uraian yang baru diisi di sini.
     *
     * Memperbaiki nilai yang sudah pernah diisi juga disengaja: guru boleh
     * salah Giving angka, dan harus bisa memperbaikinya tanpa jalur khusus.
     *
     * @throws DomainException bila jawaban bukan uraian, sesinya masih
     *                         berjalan, soalnya sudah hilang, atau angkanya
     *                         di luar rentang 0..skor maksimum.
     */
    public function gradeEssay(StudentAnswer $answer, float $score): ExamSession
    {
        $answer->loadMissing('session');

        /*
         * `question` dimuat DENGAN `withTrashed()`. Tanpa itu, `question()`
         * mengembalikan `null` untuk soal yang di-soft-delete dan dua kondisi
         * yang butuh pesan berbeda itu akan tercampur jadi satu.
         */
        $answer->loadMissing(['question' => fn (BelongsTo $question): BelongsTo => $question->withTrashed()]);

        $session = $answer->session;
        $question = $answer->question;

        if ($session === null) {
            throw new DomainException('Jawaban tidak terhubung ke sesi mana pun.');
        }

        /*
         * Sesi yang sedang berjalan TIDAK boleh dinilai. Jawaban bisa berubah
         * kapan saja lewat auto-save, jadi nilai yang disimpan guru bisa
         * kedaluwarsa sedetik setelah diketik. Aturan yang sama dengan
         * `ExamSessionService::grade()`.
         */
        if ($session->status->isActive()) {
            throw new DomainException('Sesi masih berjalan, penilaian harus menunggu sesi berakhir.');
        }

        /*
         * Soal yang di-soft-delete diLUAR dari hitungan nilai, dan alasannya
         * bukan sekadar soal: `Exam::questions()` tidak memakai `withTrashed()`
         * sehingga `max_score` sesi tidak menghitungnya, dan
         * `ExamSessionService::grade()` melewatinya. Nilai yang kita terima
         * di sini akan masuk ke pembilang tanpa pernah masuk ke penyebut --
         * persentase rekap jadi angka yang tidak bisa dijelaskan.
         *
         * Diperiksa di sini, bukan hanya di FormRequest, karena service ini
         * juga bisa dipanggil dari command atau console.
         */
        if ($question !== null && $question->trashed()) {
            throw new DomainException('Soal ini sudah dihapus dari Bank Soal, jadi tidak lagi dihitung dalam nilai.');
        }

        if ($question === null) {
            throw new DomainException('Soal sudah dihapus permanen, penilaian tidak bisa dilanjutkan.');
        }

        /*
         * Menolak pilihan ganda itu WAJIB, bukan sekadar detail kecil. Tanpa
         * penjagaan ini, endpoint ini jadi jalur untuk menimpa hasil
         * auto-grading — dan auto-grading adalah hal yang paling boleh
         * dipercaya di sistem ini, karena tidak bisa dimanipulasi client.
         */
        if ($question->isMultipleChoice()) {
            throw new DomainException('Pilihan ganda dinilai otomatis dan tidak bisa dinilai manual.');
        }

        $max = $this->maxPoints($session, $question);

        /*
         * Ditolak, bukan di-clamp. Menjepit 99 menjadi 10 akan terlihat seperti
         * nilai 10 yang sah, dan guru tidak akan pernah tahu angkanya salah
         * ketik — kunci jawaban hilang tanpa jejak. Membiarkan 99 tersimpan
         * juga tidak benar: `max_score` sesi tidak bergerak, jadi rekap akan
         * menampilkan persentase di atas 100%.
         */
        if ($score < 0 || $score > $max) {
            throw new DomainException("Nilai harus antara 0 dan {$max} poin.");
        }

        $answer->forceFill([
            'is_correct' => $score > 0,
            'score' => $score,
        ])->save();

        return $this->sessions->grade($session);
    }

    /**
     * Peta `{question_id => points}` dari pivot, untuk dipakai sekali pada
     * seluruh uraian di satu sesi.
     *
     * Dipisah dari `maxPoints()` supaya halaman dengan 9 soal uraian tidak
     * menjalankan 9 query — tiap soal butuh peta yang sama.
     *
     * @return array<int, int>
     */
    public function pointsMap(ExamSession $session): array
    {
        return ExamQuestion::query()
            ->where('exam_id', $session->exam_id)
            ->pluck('points', 'question_id')
            ->all();
    }

    /**
     * Skor maksimum satu soal pada ujian tertentu.
     *
     * Sumbernya persis sama dengan `ExamSessionService::grade()`: pivot
     * `exam_questions.points` lebih dulu, `questions.default_points` sebagai
     * jaring pengaman pivot warisan. Kalau form penilaian dan perhitungan
     * memakai sumber berbeda, angka yang diketik guru bisa berbeda dari angka
     * yang dipakai server — dan itu kelas bug yang paling sulit dibaca karena
     * keduanya sama-sama "benar".
     *
     * @param  array<int, int>|null  $points  peta dari `pointsMap()`, diteruskan
     *                                        ulang agar tidak query per soal.
     */
    public function maxPoints(ExamSession $session, Question $question, ?array $points = null): float
    {
        $points ??= $this->pointsMap($session);

        return (float) ($points[$question->getKey()] ?? $question->default_points);
    }
}
