<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SessionStatus;
use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Logika inti sesi ujian siswa (PRD Fase 1 § 2A/§ 2B).
 *
 * Semua aturan yang menentukan "apakah jawaban ini sah" hidup di sini,
 * bukan di controller, supaya endpoint auto-save, log pelanggaran, dan
 * submit memakai satu sumber kebenaran yang sama.
 */
final class ExamSessionService
{
    /**
     * Batas panjang jawaban soal essay. Cukup panjang untuk uraian, cukup
     * pendek supaya satu request tidak bisa dipakai menumpuk payload.
     */
    private const ESSAY_MAX_LENGTH = 2000;

    /**
     * Panjang label pilihan ganda (A/B/C/D, atau label kustom).
     */
    private const OPTION_LABEL_MAX_LENGTH = 8;

    /**
     * Mulai (atau lanjutkan) ujian seorang siswa.
     *
     * IDEMPOTEN: kalau sesi untuk pasangan (exam, siswa) ini sudah ada,
     * sesi lama dikembalikan apa adanya -- `deadline` TIDAK dihitung ulang.
     * Ini penting karena `deadline` di-lock sekali (PRD § 4) dan karena
     * klik ganda pada tombol "Mulai" tidak boleh memberi waktu tambahan.
     */
    public function start(User $student, Exam $exam): ExamSession
    {
        $session = ExamSession::query()->firstOrCreate(
            ['exam_id' => $exam->id, 'user_id' => $student->id],
            [
                'start_time' => now(),
                'deadline' => $this->deadlineFor($exam),
                'last_heartbeat_at' => now(),
                'status' => SessionStatus::Ongoing,
                'violation_count' => 0,
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ],
        );

        // Hanya sesi yang benar-benar baru yang perlu diisi jawabannya.
        // Sesi lama sudah punya `student_answers` dengan `position` dan
        // `option_map` yang harus tetap konsisten supaya nilai auto-grading
        // tidak berubah setelah siswa reload (lihat Catatan Teknis no. 4).
        if ($session->wasRecentlyCreated) {
            $this->seedAnswers($session, $exam);
        }

        return $session;
    }

    /**
     * Simpan jawaban satu soal. Dipanggil dari endpoint auto-save.
     *
     * Validasi di sini (bukan di Form Request) karena aturan
     * "label mana yang sah" hanya diketahui setelah `student_answers`
     * untuk sesi tersebut dibaca.
     *
     * @throws ValidationException
     */
    public function saveAnswer(
        ExamSession $session,
        int $questionId,
        ?string $answer,
        bool $isDoubtful,
    ): StudentAnswer {
        $studentAnswer = StudentAnswer::query()
            ->where('session_id', $session->id)
            ->where('question_id', $questionId)
            ->first();

        // Soal di luar paket ujian yang dikumpulkan siswa. Menolak di sini
        // menutup celah mengarang `question_id` untuk menebak jawaban soal
        // lain yang mungkin sedang dikerjakan siswa lain.
        if ($studentAnswer === null) {
            throw ValidationException::withMessages([
                'question_id' => 'Soal ini tidak termasuk dalam paket ujian Anda.',
            ]);
        }

        $studentAnswer->update([
            'answer' => $this->normalizeAnswer($studentAnswer, $answer),
            'is_doubtful' => $isDoubtful,
        ]);

        return $studentAnswer;
    }

    /**
     * Catat satu pelanggaran dari ruang ujian.
     *
     * `violation_count` HANYA naik untuk pelanggaran berbobot > 0; yang
     * ringan tetap masuk tabel `violations` supaya PRD § 3G tetap punya
     * lognya, tapi tidak bisa dipakai menjatuhkan auto-submit hanya karena
     * salah klik.
     *
     * PENTING: counter ini TIDAK LAGI menutup sesi. Dulu, mencapai jatah
     * akan memicu `submit(AutoSubmitted)` -- PRD § 2B "Auto-Submit Paksa".
     * Itu dihapus, dan alasannya substantif, bukan sekadar preferensi:
     *
     *  - Siswa tidak diberi tahu jatahnya, jadi strike berjalan buta. Satu
     *    notifikasi sistem yang mencuri fokus sudah cukup untuk menutup
     *    seluruh ujian secara diam-diam.
     *  - Pelanggaran ringan (klik kanan/copy/paste) ditekan total di sisi
     *    client dan berbobot 0, jadi "toleransi nol" sudah tercapai lewat
     *    PEMBLOKIRAN, bukan lewat penghitungan.
     *  - Pemicunya rapuh sementara konsekuensinya brutal: satu event
     *    `window_blur` akibat timeout Wi-Fi diperlakukan sama dengan
     *    menyontek tiga kali.
     *
     * Pemicu auto-submit sekarang Tunggal: `deadline` habis (middleware
     * `exam.active`) dan client diam lebih dari HEARTBEAT_GRACE_SECONDS
     * (Fase 1C). `exams.max_violations` berubah peran menjadi AMBANG
     * TANDAI MERAH di laporan pengawas (Fase 3) -- kolomnya tetap dipakai
     * apa adanya, tanpa migrasi baru.
     */
    public function logViolation(
        ExamSession $session,
        ViolationType $type,
        ?string $description = null,
    ): Violation {
        $violation = $session->violations()->create([
            'violation_type' => $type,
            // Waktu dicatat dari jam server, BUKAN dari `occurred_at` yang
            // dikirim client -- kalau client yang menentukan jamnya, log
            // ini tidak bisa dipakai jadi bukti apa pun.
            'occurred_at' => now(),
            'description' => $description,
            'ip_address' => request()->ip(),
        ]);

        if (! $type->countsTowardLimit()) {
            return $violation;
        }

        $session->forceFill([
            'violation_count' => $session->violation_count + 1,
        ])->save();

        return $violation;
    }

    /**
     * Tutup sesi ujian. Idempoten: sesi yang sudah final tidak diubah
     * lagi, sehingga auto-submit dan tombol "Selesai" bisa saling menimpa
     * tanpa akibat samping.
     */
    public function submit(
        ExamSession $session,
        SessionStatus $status = SessionStatus::Submitted,
    ): ExamSession {
        if ($session->status->isFinished()) {
            return $session;
        }

        $session->forceFill([
            'status' => $status,
            'submit_time' => now(),
        ])->save();

        return $session;
    }

    /**
     * `deadline` = sekarang + durasi, DIBATAS oleh jadwal berakhir ujian.
     *
     * Siswa tidak boleh mendapat waktu yang melebihi `exams.end_time`
     * hanya karena ujiannya baru dimulai menjelang tutup.
     */
    private function deadlineFor(Exam $exam): Carbon
    {
        $deadline = now()->addMinutes($exam->duration_minutes);

        if ($exam->end_time !== null && $deadline->greaterThan($exam->end_time)) {
            return $exam->end_time->copy();
        }

        return $deadline;
    }

    /**
     * Siapkan baris `student_answers` untuk seluruh soal dalam ujian.
     *
     * Baris dibuat di AWAL sesi (dengan `answer` = null) supaya urutan
     * soal dan acakan opsi milik siswa ini ter-fix SEKALI, bukan dihitung
     * ulang tiap reload. Tanpa ini, siswa bisa memuat ulang halaman dan
     * mendapat urutan berbeda -- dan auto-grading bisa berubah hasilnya.
     */
    private function seedAnswers(ExamSession $session, Exam $exam): void
    {
        $questions = $exam->questions()->get();

        if ($exam->random_questions) {
            $questions = $questions->shuffle();
        }

        $rows = $questions
            ->values()
            ->map(function (Question $question, int $index) use ($session, $exam): array {
                return [
                    'session_id' => $session->id,
                    'question_id' => $question->id,
                    'answer' => null,
                    'is_doubtful' => false,
                    'is_correct' => null,
                    'score' => null,
                    'position' => $index + 1,
                    // WAJIB json_encode manual: bulk `insert()` melewati
                    // cast Eloquent, jadi array akan diteruskan mentah ke
                    // driver dan gagal ("Array to string conversion").
                    'option_map' => json_encode(
                        $this->buildOptionMap($question, $exam->random_options),
                        JSON_THROW_ON_ERROR,
                    ),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            })
            ->all();

        if ($rows !== []) {
            StudentAnswer::query()->insert($rows);
        }
    }

    /**
     * Peta label yang TAMPIL ke siswa -> label ASLI di bank soal.
     *
     * Contoh: ['A' => 'C', 'B' => 'A', 'C' => 'D', 'D' => 'B'] artinya
     * opsi yang muncul di posisi "A" sebenarnya adalah opsi "C" asli.
     * Auto-grading selalu membandingkan label asli, jadi pengacakan tidak
     * merusak kunci jawaban.
     *
     * @return array<string, string>
     */
    private function buildOptionMap(Question $question, bool $randomize): array
    {
        $labels = array_keys($question->options_json ?? []);

        if ($labels === []) {
            return [];
        }

        if (! $randomize) {
            return array_combine($labels, $labels);
        }

        /*
         * Hindari permutasi identitas. Kalau acakan ini kebetulan tidak
         * mengubah apa pun, posisi kunci jadi petunjuk gratis -- misalnya
         * guru selalu menyimpan kunci "A" dan siswa bisa menebaknya tanpa
         * membaca soal. Untuk 4 opsi, peluangnya 1 dari 24 per soal, jadi
         * bukan hal yang bisa diabaikan.
         */
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $shuffled = $labels;
            shuffle($shuffled);

            if (array_values($shuffled) !== array_values($labels)) {
                return array_combine($labels, $shuffled);
            }
        }

        // 5 kali berturut-turut menghasilkan permutasi identitas (sangat
        // mustahil). Kembalikan apa adanya daripada berputar tanpa henti.
        return array_combine($labels, $labels);
    }

    /**
     * Pastikan label yang dikirim client benar-benar label yang TAMPIL
     * untuk soal ini.
     *
     * Tanpa cek ini, siswa bisa mengirim label apa saja -- termasuk label
     * yang tidak pernah muncul sebagai pilihan, atau menebak struktur
     * `option_map` milik soal lain.
     *
     * @throws ValidationException
     */
    private function normalizeAnswer(StudentAnswer $studentAnswer, ?string $answer): ?string
    {
        if ($answer === null || $answer === '') {
            return null;
        }

        $optionMap = $studentAnswer->option_map ?? [];

        // Tanpa peta opsi berarti soal essay: jawaban bebas, jadi yang
        // dibatasi hanya panjangnya.
        if ($optionMap === []) {
            return mb_substr($answer, 0, self::ESSAY_MAX_LENGTH);
        }

        if (! array_key_exists($answer, $optionMap)) {
            throw ValidationException::withMessages([
                'answer' => 'Pilihan jawaban tidak valid untuk soal ini.',
            ]);
        }

        return mb_substr($answer, 0, self::OPTION_LABEL_MAX_LENGTH);
    }
}
