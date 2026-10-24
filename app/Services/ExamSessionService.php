<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SessionStatus;
use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamReleaseToken;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Models\Violation;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    private const VISIBILITY_MIN_MS = 1500;
    private const LOCK_THRESHOLD = 2;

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
        $counted = $type->countsTowardLimit();

        $violation = $session->violations()->create([
            'violation_type' => $type,
            // Waktu dicatat dari jam server, BUKAN dari `occurred_at` yang
            // dikirim client -- kalau client yang menentukan jamnya, log
            // ini tidak bisa dipakai jadi bukti apa pun.
            'occurred_at' => now(),
            'description' => $description,
            'counted' => $counted,
            'ip_address' => request()->ip(),
        ]);

        if (! $counted) {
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
     *
     * Fase 3 (auto-grading): begitu sesi menjadi final, `grade()` langsung
     * dipanggil di titik ini. Karena SELURUH jalur penutupan sesi -- tombol
     * Kumpulkan, waktu habis lewat middleware `exam.active`, dan enforcement
     * client-diam `closeIdleSessions()` -- melewati method ini, tidak ada
     * jalur yang bisa menutup sesi tanpa menilainya.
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
            'submit_time' => $session->submit_time ?? now(),
        ])->save();

        // Sesi yang ditolak atau di-submit paksa tidak perlu token aktif.
        if ($status !== SessionStatus::Ongoing) {
            $this->invalidateReleaseTokens($session);
        }

        $this->grade($session);

        return $session;
    }

    /**
     * Hitung nilai otomatis (auto-grading) untuk sesi yang sudah final.
     *
     * Kontrak Fase 3 (PRD § 2F + `skills/scoring_report.md`):
     *
     *  - Pilihan ganda: `is_correct` dibandingkan terhadap label ASLI soal
     *    melalui `StudentAnswer::originalAnswer()` (petakan `option_map`),
     *    sehingga pengacakan opsi per siswa tidak merusak kunci. Soal
     *    terjawab benar diberi poin pivot `exam_questions.points` (fallback
     *    `questions.default_points`); salah/kosong = 0.
     *  - Uraian: tidak bisa dinilai otomatis. Yang DIJAWAB dibiarkan null
     *    sampai guru menilai manual (sub-tahap 3C); yang TIDAK dijawab langsung
     *    diisi `is_correct = false, score = 0` di sini — persis seperti
     *    jawaban kosong pada pilihan ganda. Poinnya tetap masuk `max_score`
     *    di kedua kasus.
     *  - Ambang sesi: `score` = jumlah poin seluruh jawaban yang SUDAH
     *    dinilai (otomatis + manual), `max_score` = jumlah poin seluruh soal
     *    dalam paket.
     *
     * KENAPA uraian kosong diotomatiskan (sub-tahap 3C):
     *
     * Uraian yang tidak dijawab siswa tidak ada yang perlu dibaca guru, dan
     * membiarkan ia null berarti satu siswa yang leave 2 dari 3 uraian
     * kosong akan mengunci SELURUH rekap kelas pada `AwaitingManual` — guru
     * harus membuka tiap drilldown untuk mengetik "0" di soal yang jelas
     * kosong. Hambatan itu tidak sebanding dengan hasilnya.
     *
     * Konsekuensinya harus diingat: `answers_ungraded` (dan dengan itu
     * `ResultStatus::AwaitingManual`) hanya menghitung uraian yang BENAR-BENAR
     * menunggu penilaian. Meaning of "perlu dinilai manual" dipersempit, bukan
     * diperlebar.
     *
     * IDEMPOTEN: `is_correct`/`score` per jawaban hanya ditulis kalau masih
     * null, dan total sesi dihitung ulang dari nilai yang tersimpan. Jadi
     * memanggil ulang tidak menggandakan nilai, dan nilai uraian yang
     * diisikan guru secara manual di kemudian hari tidak hilang ketika sesi
     * dinilai ulang.
     *
     * EFFISIENSI: grading berjalan per-sesi dengan eager loading
     * `exam.questions` + `answers.question` -- dua query untuk paket paling
     * banyak ~100 soal (batas import Word), bukan pemrosesan massal ribuan
     * baris di memori (pedoman `skills/scoring_report.md`).
     */
    public function grade(ExamSession $session): ExamSession
    {
        // Sesi yang sedang berjalan TIDAK boleh dinilai: jawabannya bisa
        // berubah kapan saja lewat auto-save.
        if ($session->status->isActive() || $session->status->isLocked()) {
            return $session;
        }

        $session->loadMissing('exam.questions');

        /*
         * Bobot tiap soal sudah di-fix per ujian saat paket soal disinkron
         * (2B, kolom `points` pivot). Fallback `default_points` hanya
         * melindungi pivot warisan yang belum pernah diset.
         *
         * @var array<int, int> $points
         */
        $points = $session->exam->questions
            ->mapWithKeys(fn (Question $question): array => [
                $question->id => $question->pivot->points ?? $question->default_points,
            ])
            ->all();

        foreach ($session->answers()->with('question')->get() as $answer) {
            $question = $answer->question;

            if ($question === null) {
                continue;
            }

            /*
             * Sudah dinilai (otomatis atau manual) -> dilewati, supaya
             * idempoten. `isGraded()` membaca atribut mentah, bukan hasil
             * cast `boolean` yang mengubah NULL menjadi `false` (lihat
             * docblock method itu) — tanpa ini, uraian yang sudah dinilai
             * guru akan terbaca belum dinilai dan ditimpa 0 setiap kali
             * `grade()` dijalankan ulang.
             */
            if ($answer->isGraded()) {
                continue;
            }

            // Uraian: menunggu penilaian manual, KECUALI yang kosong (lihat
            // docblock method ini soal alasannya).
            if (! $question->isMultipleChoice()) {
                if (blank($answer->answer)) {
                    $answer->forceFill(['is_correct' => false, 'score' => 0])->save();
                }

                continue;
            }

            // Bandingkan label ASLI soal, bukan label yang tampil di layar
            // siswa (lihat StudentAnswer::originalAnswer()).
            $correct = $answer->answer !== null
                && $answer->originalAnswer() === $question->correct_answer;

            $answer->forceFill([
                'is_correct' => $correct,
                'score' => $correct ? ($points[$question->id] ?? $question->default_points) : 0,
            ])->save();
        }

        $maxScore = $session->exam->questions
            ->sum(fn (Question $question): int => $question->pivot->points ?? $question->default_points);

        $session->forceFill([
            // `sum('score')` dipakai langsung ke database supaya nilai
            // uraian yang diisi guru secara manual ikut terhitung, dan
            // pengulangan tidak menggandakan.
            'score' => (float) $session->answers()->whereNotNull('score')->sum('score'),
            'max_score' => (float) $maxScore,
        ])->save();

        return $session;
    }

    /**
     * Tutup semua sesi yang client-nya "diam" (enforcement sub-tahap 1C).
     *
     * Pemicu auto-submit sekarang tinggal dua: `deadline` habis (ditangani
     * middleware `exam.active`) dan client diam lebih dari
     * HEARTBEAT_GRACE_SECONDS -- method inilah yang kedua. Dipanggil dari
     * command terjadwal `exam:enforce-idle` (penutup utama) dan dari
     * halaman daftar ujian siswa (lazy-close, jaring pengaman saat cron
     * belum dikonfigurasi).
     *
     * Querinya sengaja TIDAK menyentuh sesi yang `deadline`-nya sudah
     * lewat: itu domain middleware 1A. Menutupnya di dua tempat membuat
     * status `expired` vs `auto_submitted` tidak bisa ditelusuri
     * asal-usulnya.
     *
     * `last_heartbeat_at` null dianggap mati -- konsisten dengan
     * `isClientAlive()` -- karena sesi yang sehat selalu mendapat
     * heartbeat sejak `start()`.
     *
     * @param  int|null  $graceSeconds  Ambang keheningan; default konstanta
     *                                  model (90 detik).
     * @param  int  $limit  Batch maksimum per pemanggilan, supaya satu run
     *                      scheduler tidak berusaha menutup seluruh sekolah
     *                      sekaligus (sisanya tertutup di run berikutnya).
     */
    public function closeIdleSessions(?int $graceSeconds = null, int $limit = 100): int
    {
        $count = 0;
        $cutoff = now()->subSeconds($graceSeconds ?? ExamSession::HEARTBEAT_GRACE_SECONDS);

        $stale = ExamSession::query()
            ->ongoing()
            ->where('deadline', '>', now())
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('last_heartbeat_at')
                    ->orWhere('last_heartbeat_at', '<', $cutoff);
            })
            ->limit($limit)
            ->get();

        foreach ($stale as $session) {
            // Idempoten: kalau salah satu sudah kena tombol "Selesai" di
            // antara query dan loop, `submit()` tidak menimpa statusnya.
            $this->submit($session, SessionStatus::AutoSubmitted);
            $count++;
        }

        // Sesi terkunci yang deadline-nya sudah lewat harus ditutup
        // otomatis agar token guru tidak bisa dipakai selamanya.
        $expiredLocked = ExamSession::query()
            ->where('status', SessionStatus::LockedByViolation->value)
            ->where('deadline', '<=', now())
            ->limit($limit)
            ->get();

        foreach ($expiredLocked as $session) {
            $this->submit($session, SessionStatus::AutoSubmitted);
            $count++;
        }

        return $count;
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
    /**
     * Catat peristiwa keluar layar penuh / halaman tidak terlihat.
     *
     * @return array<string, mixed>
     */
    public function recordExit(
        ExamSession $session,
        string $strategy,
        string $reason,
        ?int $durationMs,
        ?string $deviceType
    ): array {
        $strategy = in_array($strategy, ['fullscreen', 'visibility'], true) ? $strategy : 'fullscreen';
        $reason = Str::limit((string) $reason, 50, '');
        $deviceType = in_array($deviceType, ['desktop', 'mobile', 'tablet'], true) ? $deviceType : 'desktop';
        $durationMs = $durationMs !== null ? max(0, (int) $durationMs) : null;

        return DB::transaction(function () use ($session, $strategy, $reason, $durationMs, $deviceType): array {
            $lockedSession = ExamSession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedSession->status->isFinished()) {
                return ['action' => 'finished', 'locked' => false, 'counted' => false];
            }

            if ($lockedSession->status->isLocked()) {
                return [
                    'action' => 'locked',
                    'locked' => true,
                    'counted' => true,
                    'redirect' => route('exam.locked', $lockedSession),
                ];
            }

            if ($lockedSession->isExpired()) {
                $this->submit($lockedSession, SessionStatus::AutoSubmitted);

                return ['action' => 'expired', 'locked' => false, 'counted' => false];
            }

            $qualifies = $strategy === 'fullscreen'
                || ($strategy === 'visibility' && ($durationMs ?? 0) >= self::VISIBILITY_MIN_MS);

            $strikeEvents = $lockedSession->violations()
                ->whereNotNull('strategy')
                ->where(function ($query): void {
                    $query->where('strategy', 'fullscreen')
                        ->orWhere(function ($q): void {
                            $q->where('strategy', 'visibility')
                                ->whereNotNull('duration_ms')
                                ->where('duration_ms', '>=', self::VISIBILITY_MIN_MS);
                        });
                })
                ->count();

            $shouldLock = $qualifies && ($lockedSession->release_count > 0 || $strikeEvents >= 1);
            $counted = $shouldLock;

            if ($qualifies && ! $shouldLock) {
                // Peristiwa pertama yang layak: peringatan, tidak dihitung ke ambang.
                $counted = false;
            }

            if (! $qualifies) {
                // Durasi terlalu singkat untuk visibility; log audit tanpa hukuman.
                $counted = false;
            }

            $type = $strategy === 'visibility' ? ViolationType::VisibilityExit : ViolationType::FullscreenExit;

            $description = match ($strategy) {
                'fullscreen' => $shouldLock ? 'Keluar layar penuh (sesi dikunci)' : 'Keluar layar penuh (peringatan)',
                'visibility' => $qualifies
                    ? ($shouldLock ? 'Halaman ujian tidak terlihat cukup lama (sesi dikunci)' : 'Halaman ujian tidak terlihat cukup lama (peringatan)')
                    : 'Halaman ujian tidak terlihat dalam waktu singkat',
                default => 'Keluar dari area ujian',
            };

            if (filled($reason)) {
                $description .= ' — '.$reason;
            }

            $violation = $lockedSession->violations()->create([
                'violation_type' => $type,
                'occurred_at' => now(),
                'description' => Str::limit($description, 255),
                'counted' => $counted,
                'duration_ms' => $durationMs,
                'reason' => $reason !== '' ? $reason : null,
                'device_type' => $deviceType,
                'strategy' => $strategy,
                'ip_address' => request()?->ip(),
            ]);

            if ($counted) {
                $lockedSession->increment('violation_count');
            }

            if ($shouldLock) {
                $lockedSession->forceFill([
                    'status' => SessionStatus::LockedByViolation,
                    'locked_at' => now(),
                    'lock_sequence' => (int) $lockedSession->lock_sequence + 1,
                ])->save();

                $this->invalidateReleaseTokens($lockedSession);

                return [
                    'action' => 'locked',
                    'locked' => true,
                    'counted' => true,
                    'violation_id' => $violation->id,
                    'redirect' => route('exam.locked', $lockedSession),
                ];
            }

            if ($qualifies) {
                return [
                    'action' => 'warning',
                    'locked' => false,
                    'counted' => false,
                    'violation_id' => $violation->id,
                ];
            }

            return [
                'action' => 'ignored',
                'locked' => false,
                'counted' => false,
                'violation_id' => $violation->id,
            ];
        });
    }

    /**
     * Perbarui durasi peristiwa visibility setelah siswa kembali.
     */
    public function updateExitDuration(ExamSession $session, Violation $violation, int $durationMs): void
    {
        if ((int) $violation->session_id !== (int) $session->id) {
            abort(404);
        }

        if ($violation->duration_ms !== null) {
            return;
        }

        $violation->forceFill([
            'duration_ms' => max(0, $durationMs),
        ])->save();
    }

    /**
     * Keluarkan token pelepasan sekali pakai untuk sesi yang terkunci.
     *
     * @return array{token:string, expires_at:string}
     */
    public function issueReleaseToken(ExamSession $session, User $teacher, ?string $reason): array
    {
        if (! $session->status->isLocked()) {
            throw new DomainException('Sesi ini tidak terkunci.');
        }

        if ($session->isExpired()) {
            $this->submit($session, SessionStatus::AutoSubmitted);
            throw new DomainException('Waktu ujian sudah habis saat sesi terkunci.');
        }

        return DB::transaction(function () use ($session, $teacher, $reason): array {
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isLocked()) {
                throw new DomainException('Sesi ini tidak terkunci.');
            }

            if ($locked->isExpired()) {
                $this->submit($locked, SessionStatus::AutoSubmitted);
                throw new DomainException('Waktu ujian sudah habis saat sesi terkunci.');
            }

            $this->invalidateReleaseTokens($locked);

            $plain = $this->generateReleaseToken();
            $hash = hash('sha256', strtoupper($plain));
            $expiresAt = now()->addMinutes(10);

            ExamReleaseToken::query()->create([
                'session_id' => $locked->id,
                'issued_by' => $teacher->id,
                'token_hash' => $hash,
                'lock_sequence' => (int) $locked->lock_sequence,
                'reason' => filled($reason) ? Str::limit($reason, 255) : null,
                'expires_at' => $expiresAt,
            ]);

            return [
                'token' => $plain,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        });
    }

    /**
     * Konsumsi token pelepasan. Mengembalikan status pesan ringkas.
     */
    public function consumeReleaseToken(ExamSession $session, string $plain): string
    {
        $plain = strtoupper(trim($plain));

        if ($plain === '') {
            return 'invalid';
        }

        return DB::transaction(function () use ($session, $plain): string {
            $locked = ExamSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isLocked()) {
                return 'not_locked';
            }

            if ($locked->isExpired()) {
                $this->submit($locked, SessionStatus::AutoSubmitted);

                return 'expired';
            }

            $hash = hash('sha256', $plain);

            $token = ExamReleaseToken::query()
                ->where('session_id', $locked->id)
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if (! $token || ! $token->isUsable()) {
                return 'invalid';
            }

            if ((int) $token->lock_sequence !== (int) $locked->lock_sequence) {
                return 'invalid';
            }

            $token->forceFill(['used_at' => now()])->save();

            $locked->forceFill([
                'status' => SessionStatus::Ongoing,
                'locked_at' => null,
                'release_count' => (int) $locked->release_count + 1,
                'last_heartbeat_at' => now(),
            ])->save();

            return 'ok';
        });
    }

    /**
     * Tolak membuka kunci dan tutup sesi, nilai dari jawaban tersimpan.
     */
    public function rejectLock(ExamSession $session): ExamSession
    {
        if ($session->status->isFinished()) {
            return $session;
        }

        $this->invalidateReleaseTokens($session);

        return $this->submit($session, SessionStatus::Terminated);
    }

    /**
     * Finalisasikan sesi terkunci yang sudah melewati deadline.
     */
    public function finalizeIfExpiredLocked(ExamSession $session): void
    {
        if ($session->status->isLocked() && $session->isExpired() && ! $session->status->isFinished()) {
            $this->submit($session, SessionStatus::AutoSubmitted);
        }
    }

    private function invalidateReleaseTokens(ExamSession $session): void
    {
        ExamReleaseToken::query()
            ->where('session_id', $session->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    private function generateReleaseToken(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        $token = '';
        $max = strlen($alphabet) - 1;

        for ($i = 0; $i < 8; $i++) {
            $token .= $alphabet[random_int(0, $max)];
        }

        return $token;
    }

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
