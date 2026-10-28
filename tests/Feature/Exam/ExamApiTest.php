<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\QuestionType;
use App\Enums\SessionStatus;
use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\User;
use App\Services\ExamSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kontrak backend ruang ujian (PRD Fase 1 § 2A/§ 2B).
 *
 * Fokus test ini adalah ATURAN yang hanya bisa dipatuhi server,
 * bukan hal yang bisa dipatuhi client:
 * aturan penghitungan pelanggaran.
 */
class ExamApiTest extends TestCase
{
    use RefreshDatabase;

    private User $siswa;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siswa = User::factory()->siswa()->create();

        $this->exam = $this->makeExamWithQuestions();
    }

    // -----------------------------------------------------------------
    // Auto-save jawaban
    // -----------------------------------------------------------------

    public function test_autosave_menyimpan_jawaban_dan_mengembalikan_state(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $questionId = $session->answers()->first()->question_id;

        $response = $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $questionId,
                'answer' => 'A',
                'is_doubtful' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Saved')
            ->assertJsonPath('answer', 'A')
            ->assertJsonPath('is_doubtful', true)
            ->assertJsonStructure([
                'success', 'message', 'timestamp',
                'state' => ['status', 'is_finished', 'remaining_seconds', 'violation_count', 'remaining_violations', 'client_alive'],
            ]);

        $this->assertDatabaseHas('student_answers', [
            'session_id' => $session->id,
            'question_id' => $questionId,
            'answer' => 'A',
            'is_doubtful' => true,
        ]);
    }

    public function test_autosave_menolak_label_yang_bukan_pilihan_sah(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $questionId = $session->answers()->first()->question_id;

        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $questionId,
                // "Z" tidak pernah muncul sebagai pilihan. Tanpa validasi
                // option_map, siswa bisa mengirim label apa saja.
                'answer' => 'Z',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('answer');

        $this->assertDatabaseHas('student_answers', [
            'session_id' => $session->id,
            'question_id' => $questionId,
            'answer' => null,
        ]);
    }

    /**
     * REGRESSION untuk bug laten Fase 1A: `SaveAnswerRequest` pernah
     * memakai `max:8` untuk field `answer`, yang mengasumsikan semua soal
     * adalah pilihan ganda. Setiap jawaban uraian yang lebih dari 8
     * karakter akan ditolak 422 -- jadi auto-save uraian mati total, dan
     * tidak ada test yang menangkapnya karena seluruh test auto-save
     * hanya mengirim label satu karakter.
     */
    public function test_autosave_menyimpan_jawaban_uraian_panjang(): void
    {
        // `makeExamWithQuestions()` hanya membuat soal pilihan ganda, jadi
        // soal uraian ditambahkan eksplisit. Bug `max:8` cuma bisa muncul
        // kalau ada soal uraian di paket ujian -- dan tiga dari enam soal
        // di seed demo memang uraian, jadi kasusnya bukan hipotetis.
        $this->tambahSoalUraian();

        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        // `options_json` kosong, jadi `option_map`-nya juga kosong dan
        // `normalizeAnswer()` memperlakukan isinya sebagai teks bebas.
        $uraian = $session->answers()
            ->whereHas('question', fn ($query) => $query->where('type', QuestionType::Essay))
            ->firstOrFail();

        /*
         * `trim()` eksplisit karena middleware `TrimStrings` bawaan Laravel
         * memangkas spasi di kedua ujung setiap input. Tanpa itu, assertion
         * akan gagal bukan karena auto-save rusak, tapi karena fixture-nya
         * yang salah -- dan test yang gagal untuk alasan yang salah jauh
         * lebih berbahaya daripada test yang tidak ada.
         *
         * Panjang hasil ~1.860 karakter: jauh melewati batas lama
         * 8 karakter, tapi masih di bawah `ESSAY_MAX_LENGTH` (2.000) dan
         * `maxlength="2000"` pada `<textarea>`, jadi yang diuji di sini
         * benar-benar "panjang", bukan "dipotong".
         */
        $teks = trim(str_repeat('Jawaban uraian yang panjang. ', 60));

        $this->assertGreaterThan(8, mb_strlen($teks), 'Fixture harus melampaui batas lama 8 karakter.');
        $this->assertLessThanOrEqual(2000, mb_strlen($teks), 'Fixture harus di bawah batas 2000 karakter.');

        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $uraian->question_id,
                'answer' => $teks,
                'is_doubtful' => true,
            ])
            ->assertOk()
            ->assertJsonPath('answer', $teks)
            ->assertJsonPath('is_doubtful', true);

        $this->assertDatabaseHas('student_answers', [
            'session_id' => $session->id,
            'question_id' => $uraian->question_id,
            'answer' => $teks,
        ]);
    }

    /**
     * Aturan label yang sebenarnya harus tetap utuh setelah `max:8`
     * dilonggarkan menjadi `max:2000`. Yang menegakkan aturan ini adalah
     * `normalizeAnswer()` terhadap `option_map`, BUKAN panjang string di
     * Form Request.
     */
    public function test_autosave_masih_menolak_label_panjang_yang_bukan_pilihan(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $pilihanGanda = $session->answers()
            ->whereHas('question', fn ($query) => $query->where('type', QuestionType::MultipleChoice))
            ->firstOrFail();

        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $pilihanGanda->question_id,
                // 20 karakter: jauh melewati `max:8` yang lama, tapi juga
                // bukan key `option_map`, jadi harus ditolak.
                'answer' => 'AAAAAAAAAAAAAAAAAAAA',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('answer');

        $this->assertDatabaseHas('student_answers', [
            'session_id' => $session->id,
            'question_id' => $pilihanGanda->question_id,
            'answer' => null,
        ]);
    }

    public function test_autosave_menolak_soal_luar_paket_ujian(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $asing = Question::factory()->create(['subject_id' => $this->exam->subject_id]);

        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $asing->id,
                'answer' => 'A',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('question_id');
    }

    public function test_autosave_ditolak_setelah_deadline_dan_sesi_langsung_ditutup(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $questionId = $session->answers()->first()->question_id;

        $session->forceFill(['deadline' => now()->subSecond()])->save();

        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $questionId,
                'answer' => 'A',
            ])
            ->assertStatus(403);

        // Waktu habis harus menutup sesi di server, bukan hanya menolak request.
        $this->assertSame(
            SessionStatus::AutoSubmitted,
            $session->refresh()->status,
        );
    }

    public function test_sesi_yang_sudah_final_menolak_autosave(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $questionId = $session->answers()->first()->question_id;

        $session->forceFill([
            'status' => SessionStatus::Submitted,
            'submit_time' => now(),
        ])->save();

        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $questionId,
                'answer' => 'A',
            ])
            ->assertStatus(409);
    }

    // -----------------------------------------------------------------
    // Isolasi antar siswa
    // -----------------------------------------------------------------

    public function test_siswa_lain_tidak_bisa_menyentuh_sesi_bukan_miliknya(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $penyusup = User::factory()->siswa()->create();
        $questionId = $session->answers()->first()->question_id;

        $this->actingAs($penyusup)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $questionId,
                'answer' => 'A',
            ])
            ->assertStatus(403);

        $this->actingAs($penyusup)
            ->getJson(route('exam.heartbeat', $session))
            ->assertStatus(403);

        $this->assertDatabaseHas('student_answers', [
            'session_id' => $session->id,
            'answer' => null,
        ]);
    }

    // -----------------------------------------------------------------
    // Pelanggaran & auto-submit
    // -----------------------------------------------------------------

    public function test_pelanggaran_berbobot_nol_tercatat_tanpa_naikkan_counter(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->actingAs($this->siswa)
            ->postJson(route('exam.violation', $session), [
                'violation_type' => ViolationType::RightClick->value,
            ])
            ->assertOk()
            ->assertJsonPath('state.violation_count', 0);

        // Tetap ada di log karena PRD § 3G minta riwayatnya.
        $this->assertDatabaseHas('violations', [
            'session_id' => $session->id,
            'violation_type' => ViolationType::RightClick->value,
        ]);
    }

    public function test_pelanggaran_berbobot_satu_menaikkan_counter(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->actingAs($this->siswa)
            ->postJson(route('exam.violation', $session), [
                'violation_type' => ViolationType::TabSwitch->value,
            ])
            ->assertOk()
            ->assertJsonPath('state.violation_count', 1)
            ->assertJsonPath('state.remaining_violations', 2);
    }

    /**
     * PENYIMPANGAN SADAR dari PRD § 2B "Auto-Submit Paksa".
     *
     * Dulu, mencapai `max_violations` menutup sesi otomatis. Sekarang
     * counter itu tidak punya efek samping apa pun: sesi tetap
     * `ongoing`, auto-save tetap jalan, dan `remaining_violations` boleh
     * bernilai 0 tanpa berarti apa-apa.
     *
     * Yang diuji di sini bukan "seharusnya tetap hidup" saja, tapi
     * KONSEKUENSINYA: kalau 0 hanya jadi ambang tandai di laporan pengawas
     * (Fase 3), maka angka 0 tidak boleh berarti "tidak bisa lagi
     * menjawab" -- karena itulah yang akan dibaca pengawas nanti.
     */
    public function test_mencapai_batas_pelanggaran_tidak_lagi_menutup_sesi(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);
        $questionId = $session->answers()->first()->question_id;

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($this->siswa)
                ->postJson(route('exam.violation', $session), [
                    'violation_type' => ViolationType::FullscreenExit->value,
                ])
                ->assertOk()
                ->assertJsonPath('state.status', SessionStatus::Ongoing->value)
                ->assertJsonPath('state.is_finished', false);
        }

        $session->refresh();

        $this->assertSame(SessionStatus::Ongoing, $session->status);
        $this->assertSame(3, $session->violation_count);
        $this->assertSame(0, $session->remainingViolationAllowance());
        $this->assertFalse($session->status->isFinished());
        $this->assertTrue($session->status->isActive());

        // Auto-save harus tetap diterima. Ini assertion yang paling
        // penting: kalau ini gagal, siswa yang sudah tiga kali keluar
        // fullscreen akan kehilangan ability menjawab sisa soal.
        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $session), [
                'question_id' => $questionId,
                'answer' => 'A',
            ])
            ->assertOk()
            ->assertJsonPath('answer', 'A');

        // Dan heartbeat masih menyala, supaya job Fase 1C nanti masih
        // bisa membedakan "diam karena sudah selesai" dari "diam karena
        // tabnya ditutup".
        $this->actingAs($this->siswa)
            ->getJson(route('exam.heartbeat', $session))
            ->assertOk()
            ->assertJsonPath('state.status', SessionStatus::Ongoing->value);
    }

    /**
     * Pelanggaran berbobot 0 (klik kanan/copy/paste) tidak boleh menaikkan
     * counter sama sekali. Kalau iya, `max_violations` kembali menjadi
     * kill switch -- lewat pintu belakang, karena tiga klik kanan
     * berturut-turut akan sama pentingnya dengan tiga kali menyontek.
     */
    public function test_pelanggaran_berbobot_nol_tidak_menaikkan_counter(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        foreach ([
            ViolationType::RightClick,
            ViolationType::Copy,
            ViolationType::Paste,
            ViolationType::RightClick,
        ] as $type) {
            $this->actingAs($this->siswa)
                ->postJson(route('exam.violation', $session), [
                    'violation_type' => $type->value,
                ])
                ->assertOk()
                ->assertJsonPath('state.violation_count', 0)
                ->assertJsonPath('state.status', SessionStatus::Ongoing->value);
        }

        $this->assertSame(0, $session->refresh()->violation_count);
        $this->assertSame(3, $session->remainingViolationAllowance());

        // Lognya tetap harus tercatat -- PRD § 3G tetap butuh buktinya,
        // dan baris `violations` itulah satu-satunya tempat yang bisa
        // menunjukkan "siswa ini menekan F12 lima kali".
        $this->assertSame(4, $session->violations()->count());
    }

    public function test_jenis_pelanggaran_tidak_dikenal_ditolak(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->actingAs($this->siswa)
            ->postJson(route('exam.violation', $session), [
                'violation_type' => 'nilai_pal_range',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('violation_type');
    }

    public function test_waktu_pelanggaran_dicatat_dari_server_bukan_klien(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->actingAs($this->siswa)
            ->postJson(route('exam.violation', $session), [
                'violation_type' => ViolationType::TabSwitch->value,
                'description' => 'Pindah tab saat menjawab',
                // Field waktu sengaja DIABAIKAN: kalau client yang
                // menentukan jamnya, log ini tidak ada nilainya sebagai bukti.
                'occurred_at' => '2000-01-01 00:00:00',
            ])
            ->assertOk();

        $violation = $session->violations()->firstOrFail();

        $this->assertTrue($violation->occurred_at->isAfter(now()->subMinute()));
    }

    // -----------------------------------------------------------------
    // Submit
    // -----------------------------------------------------------------

    public function test_submit_menutup_sesi_dan_menghitung_nilai(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->actingAs($this->siswa)
            ->postJson(route('exam.submit', $session))
            ->assertOk()
            ->assertJsonPath('state.status', SessionStatus::Submitted->value)
            ->assertJsonPath('state.is_finished', true);

        $session->refresh();

        $this->assertNotNull($session->submit_time);

        // Fase 3 (auto-grading): nilai dihitung SEKALI saat sesi menjadi
        // final. Fixture `makeExamWithQuestions()` memuat 3 soal PG @ 10
        // poin yang tidak dijawab sama sekali → score 0.00, max_score 30.00.
        // (Kontrak lama 1A/2 -- "submit tidak menilai" -- sengaja diganti:
        // grading memang ditugaskan ke Fase 3, lihat Catatan Teknis № 34.)
        $this->assertNotNull($session->score);
        $this->assertNotNull($session->max_score);
        $this->assertEqualsWithDelta(0.0, (float) $session->score, 0.01);
        $this->assertEqualsWithDelta(30.0, (float) $session->max_score, 0.01);
    }

    public function test_submit_berulang_tidak_menimpa_status(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->actingAs($this->siswa)->postJson(route('exam.submit', $session))->assertOk();

        $sebelum = $session->refresh()->submit_time;

        // Request kedua kena 409 dari middleware `exam.active` (sesi sudah
        // final). Yang dibuktikan di sini adalah `submit_time` tidak
        // bergeser -- yaitu service-nya benar-benar idempoten.
        $this->actingAs($this->siswa)
            ->postJson(route('exam.submit', $session))
            ->assertStatus(409);

        $this->assertEquals($sebelum, $session->refresh()->submit_time);
    }

    // -----------------------------------------------------------------
    // Heartbeat
    // -----------------------------------------------------------------

    public function test_heartbeat_memperbarui_bukti_kasih_hidup_client(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $session->forceFill(['last_heartbeat_at' => now()->subMinutes(10)])->save();

        $this->assertFalse($session->isClientAlive());

        $this->actingAs($this->siswa)
            ->getJson(route('exam.heartbeat', $session))
            ->assertOk()
            ->assertJsonPath('state.client_alive', true);

        $this->assertLessThan(
            ExamSession::HEARTBEAT_GRACE_SECONDS,
            $session->refresh()->silentSeconds(),
        );
    }

    public function test_heartbeat_mengembalikan_sisa_waktu_dari_server(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $response = $this->actingAs($this->siswa)
            ->getJson(route('exam.heartbeat', $session))
            ->assertOk();

        // Nilai harus berasal dari deadline server, bukan dihitung browser.
        $this->assertEqualsWithDelta(
            1800,
            $response->json('state.remaining_seconds'),
            5,
        );
    }

    // -----------------------------------------------------------------
    // Keamanan
    // -----------------------------------------------------------------

    public function test_endpoint_menolak_tamu_belum_login(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        $this->postJson(route('exam.answer', $session), [])->assertUnauthorized();
        $this->getJson(route('exam.heartbeat', $session))->assertUnauthorized();
    }

    public function test_endpoint_menolak_admin_dan_guru(): void
    {
        $session = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        foreach (['admin', 'guru'] as $role) {
            $user = User::factory()->{$role}()->create();

            $this->actingAs($user)
                ->postJson(route('exam.answer', $session), [
                    'question_id' => $session->answers()->first()->question_id,
                    'answer' => 'A',
                ])
                ->assertForbidden();
        }
    }

    /**
     * Mengunci KONTRAK middleware endpoint ujian, bukan perilakunya.
     *
     * CSRF tidak bisa diuji dengan cara memancing status 419 karena
     * `ValidateCsrfToken` otomatis dilewati saat PHPUnit berjalan. Yang
     * penting dan bisa diuji justru alasannya: endpoint ini harus tetap di
     * dalam grup `web` -- memindahkannya ke `routes/api.php` akan
     * menghilangkan CSRF dan session auth sekaligus.
     */
    public function test_endpoint_ujian_dijaga_seluruh_middleware_wajib(): void
    {
        $middleware = collect($this->app['router']->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/exam'))
            ->flatMap(fn ($route) => $route->gatherMiddleware())
            ->unique()
            ->values()
            ->all();

        $this->assertContains('web', $middleware, 'Harus di grup `web` agar CSRF aktif.');
        $this->assertContains('auth', $middleware, 'Harus ada session auth.');
        $this->assertContains('role:siswa', $middleware, 'Hanya siswa yang boleh.');
        $this->assertContains('exam.active', $middleware, 'Harus lewat gerbang sesi.');
        $this->assertContains('throttle:exam-autosave', $middleware, 'Auto-save wajib dibatasi.');
        $this->assertContains('throttle:exam-poll', $middleware, 'Heartbeat wajib dibatasi.');

        // Kontrak: endpoint ruang ujian di api/exam
        $examRoutes = collect($this->app['router']->getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/exam'));

        $this->assertCount(6, $examRoutes);
    }

    // -----------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------

    private function makeExamWithQuestions(int $count = 3): Exam
    {
        $exam = Exam::factory()->ongoing()->create([
            'duration_minutes' => 30,
            'random_questions' => true,
            'random_options' => true,
            'max_violations' => 3,
        ]);

        $questions = Question::factory()
            ->count($count)
            ->create(['subject_id' => $exam->subject_id]);

        foreach ($questions as $index => $question) {
            // ExamQuestion tidak punya factory (model pivot), jadi dibuat langsung.
            ExamQuestion::query()->create([
                'exam_id' => $exam->id,
                'question_id' => $question->id,
                'position' => $index + 1,
                'points' => 10,
            ]);
        }

        return $exam->refresh();
    }

    /**
     * Tambahkan satu soal uraian ke ujian aktif.
     *
     * Dipisah dari `makeExamWithQuestions()` karena fixture itu sengaja
     * semua pilihan ganda: ini menjaga test lain tetap sederhana, sementara
     * test yang memang butuh soal uraian memanggilnya sendiri.
     */
    private function tambahSoalUraian(): Question
    {
        $question = Question::factory()
            ->essay()
            ->create(['subject_id' => $this->exam->subject_id]);

        ExamQuestion::query()->create([
            'exam_id' => $this->exam->id,
            'question_id' => $question->id,
            'position' => $this->exam->questions()->count() + 1,
            'points' => 10,
        ]);

        return $question;
    }

    private function mulaiSesi(): ExamSession
    {
        return app(ExamSessionService::class)->start($this->siswa, $this->exam);
    }
}
