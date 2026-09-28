<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\SessionStatus;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Auto-grading Fase 3 (PRD § 2F, item 4.4).
 *
 * Kontrak yang dikunci di sini:
 *  1. Nilai dihitung otomatis SEKALI saat sesi menjadi final, lewat
 *     `ExamSessionService::submit()` → `grade()` -- satu titik yang dilalui
 *     semua jalur penutupan (tombol Kumpulkan, waktu habis, client-diam).
 *  2. Pilihan ganda dibandingkan terhadap label ASLI soal (lewat
 *     `option_map`), sehingga pengacakan opsi tidak merusak kunci.
 *  3. Uraian tidak dinilai otomatis (`is_correct`/`score` tetap null) dan
 *     poinnya hanya ikut di `max_score`.
 *  4. Poin memakai pivot `exam_questions.points` (bobot per ujian dari 2B).
 *  5. Idempoten: grading ulang tidak menggandakan nilai.
 */
class ExamGradingTest extends TestCase
{
    use RefreshDatabase;

    private User $siswa;

    private Exam $exam;

    private Subject $subject;

    /** @var array<string, Question> id butir -> model */
    private array $questions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->siswa = User::factory()->siswa()->create();
        $this->subject = Subject::factory()->create();

        // Paket 4 soal: PG benar = B/C/A (10 poin each) + 1 uraian.
        $this->questions = [
            'q1' => $this->soalPg('B'),
            'q2' => $this->soalPg('C'),
            'q3' => $this->soalPg('A'),
            'q4' => $this->soalUraian(),
        ];

        $this->exam = $this->buatUjian([
            ['model' => $this->questions['q1'], 'points' => 10],
            ['model' => $this->questions['q2'], 'points' => 10],
            ['model' => $this->questions['q3'], 'points' => 10],
            ['model' => $this->questions['q4'], 'points' => 10],
        ]);
    }

    // -----------------------------------------------------------------
    // Auto-grading dasar
    // -----------------------------------------------------------------

    public function test_submit_menilai_benar_salah_dan_kosong(): void
    {
        $session = $this->mulaiSesi();

        // q1 benar (B), q2 salah (A, kunci C), q3 kosong, q4 uraian terisi.
        $this->jawab($session, $this->questions['q1'], 'B');
        $this->jawab($session, $this->questions['q2'], 'A');
        $this->jawab($session, $this->questions['q4'], 'Jawaban uraian panjang');

        app(ExamSessionService::class)->submit($session, SessionStatus::Submitted);

        $session->refresh();

        $this->assertTrue($session->isGraded());
        $this->assertEqualsWithDelta(10.0, (float) $session->score, 0.01);
        $this->assertEqualsWithDelta(40.0, (float) $session->max_score, 0.01);

        $q1 = $this->jawaban($session, $this->questions['q1']);
        $q2 = $this->jawaban($session, $this->questions['q2']);
        $q3 = $this->jawaban($session, $this->questions['q3']);
        $q4 = $this->jawaban($session, $this->questions['q4']);

        $q1->refresh();
        $q2->refresh();
        $q3->refresh();
        $q4->refresh();

        $this->assertTrue($q1->is_correct);
        $this->assertEqualsWithDelta(10.0, (float) $q1->score, 0.01);

        $this->assertFalse($q2->is_correct);
        $this->assertEqualsWithDelta(0.0, (float) $q2->score, 0.01);

        // Kosong dihitung salah (nilai 0), bukan dikecualikan.
        $this->assertFalse($q3->is_correct);
        $this->assertEqualsWithDelta(0.0, (float) $q3->score, 0.01);

        // Uraian menunggu penilaian manual -- tidak dinilai otomatis.
        $this->assertNull($q4->is_correct);
        $this->assertNull($q4->score);
    }

    public function test_grading_mengikuti_option_map_saat_opsi_diacak(): void
    {
        // Paket baru dengan random_options ON; nilai maksimal semua PG benar.
        $exam = Exam::factory()->ongoing()->create([
            'duration_minutes' => 30,
            'random_questions' => false,
            'random_options' => true,
            'max_violations' => 3,
        ]);

        $pg = [
            $this->soalPg('B'),
            $this->soalPg('C'),
            $this->soalPg('A'),
        ];

        foreach ($pg as $index => $question) {
            ExamQuestion::query()->create([
                'exam_id' => $exam->id,
                'question_id' => $question->id,
                'position' => $index + 1,
                'points' => 10,
            ]);
        }

        $exam = $exam->refresh();
        $session = app(ExamSessionService::class)->start($this->siswa, $exam);

        // Jawab SEMUA soal PG dengan label yang TAMPIL untuk kunci aslinya.
        foreach ($session->answers()->with('question')->get() as $answer) {
            $kunciAsli = $answer->question->correct_answer;

            // option_map = [label tampil => label asli]; cari label tampil
            // yang menunjuk ke kunci asli.
            $labelTampil = array_search($kunciAsli, $answer->option_map, true);
            $this->assertNotFalse($labelTampil, 'Kunci harus muncul di option_map.');

            app(ExamSessionService::class)->saveAnswer($session, $answer->question_id, $labelTampil, false);
        }

        app(ExamSessionService::class)->submit($session, SessionStatus::Submitted);

        $session->refresh();

        // Label yang diketik siswa BUKAN label asli (kecuali kebetulan
        // permutasi identitas), tapi grading tetap membaca kunci asli.
        $this->assertEqualsWithDelta(30.0, (float) $session->score, 0.01);
        $this->assertEqualsWithDelta(30.0, (float) $session->max_score, 0.01);

        foreach ($session->answers()->whereNotNull('is_correct')->get() as $answer) {
            $this->assertTrue($answer->is_correct);
            $this->assertEqualsWithDelta(10.0, (float) $answer->score, 0.01);
        }
    }

    public function test_grading_memakai_poin_pivot_per_ujian(): void
    {
        $exam = Exam::factory()->ongoing()->create([
            'duration_minutes' => 30,
            'random_questions' => false,
            'random_options' => false,
            'max_violations' => 3,
        ]);

        $benar = $this->soalPg('B');
        $salah = $this->soalPg('C');
        $uraian = $this->soalUraian();

        // Bobot kustom per ujian (2B): berbeda dari default_points soal.
        ExamQuestion::query()->insert([
            ['exam_id' => $exam->id, 'question_id' => $benar->id, 'position' => 1, 'points' => 5],
            ['exam_id' => $exam->id, 'question_id' => $salah->id, 'position' => 2, 'points' => 7],
            ['exam_id' => $exam->id, 'question_id' => $uraian->id, 'position' => 3, 'points' => 100],
        ]);

        $exam = $exam->refresh();
        $session = app(ExamSessionService::class)->start($this->siswa, $exam);

        $this->jawab($session, $benar, 'B');
        $this->jawab($session, $salah, 'A');

        app(ExamSessionService::class)->submit($session, SessionStatus::Submitted);

        $session->refresh();

        // Hanya jawaban benar yang dihitung; bobot uraian tetap di max_score.
        $this->assertEqualsWithDelta(5.0, (float) $session->score, 0.01);
        $this->assertEqualsWithDelta(112.0, (float) $session->max_score, 0.01);
    }

    // -----------------------------------------------------------------
    // Idempotensi & batas
    // -----------------------------------------------------------------

    public function test_grading_idempoten_tidak_menggandakan_nilai(): void
    {
        $session = $this->mulaiSesi();
        $this->jawab($session, $this->questions['q1'], 'B');

        app(ExamSessionService::class)->submit($session, SessionStatus::Submitted);

        $pertama = $session->refresh()->score;

        // Panggil `grade()` lagi secara manual (jalur submit idempoten).
        app(ExamSessionService::class)->grade($session->refresh());

        $session->refresh();

        $this->assertEquals($pertama, $session->score);
        $this->assertEqualsWithDelta(40.0, (float) $session->max_score, 0.01);

        $q1 = $this->jawaban($session, $this->questions['q1'])->refresh();
        $this->assertTrue($q1->is_correct);
        $this->assertEqualsWithDelta(10.0, (float) $q1->score, 0.01);
    }

    public function test_grading_menolak_sesi_yang_masih_berjalan(): void
    {
        $session = $this->mulaiSesi();
        $this->jawab($session, $this->questions['q1'], 'B');

        $hasil = app(ExamSessionService::class)->grade($session);

        $this->assertSame($session->id, $hasil->id);
        $this->assertNull($session->refresh()->score);
        $this->assertNull($this->jawaban($session, $this->questions['q1'])->refresh()->is_correct);
    }

    public function test_grading_sesi_tanpa_soal_menghasilkan_nol(): void
    {
        $exam = Exam::factory()->ongoing()->create();
        $session = app(ExamSessionService::class)->start($this->siswa, $exam);

        app(ExamSessionService::class)->submit($session, SessionStatus::Submitted);

        $session->refresh();

        $this->assertTrue($session->isGraded());
        $this->assertEqualsWithDelta(0.0, (float) $session->score, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $session->max_score, 0.01);
    }

    // -----------------------------------------------------------------
    // Semua jalur penutupan sesi menilai
    // -----------------------------------------------------------------

    public function test_endpoint_submit_menilai_dan_tidak_mengekspos_skor(): void
    {
        $session = $this->mulaiSesi();
        $this->jawab($session, $this->questions['q1'], 'B');

        $this->actingAs($this->siswa)
            ->postJson(route('exam.submit', $session))
            ->assertOk()
            // Nilai tidak boleh bocor ke payload ruang ujian: visibilitas
            // ke siswa diatur `show_score` pada sub-tahap hasil/rekap.
            ->assertJsonMissingPath('state.score');

        $session->refresh();

        $this->assertTrue($session->isGraded());
        $this->assertEqualsWithDelta(10.0, (float) $session->score, 0.01);
    }

    public function test_waktu_habis_ikut_dinilai(): void
    {
        $session = $this->mulaiSesi();
        $this->jawab($session, $this->questions['q1'], 'B');

        // Paksa deadline lewat; middleware `exam.active` menutup paksa
        // dengan AutoSubmitted lalu menolak request (403 JSON).
        $session->forceFill(['deadline' => now()->subMinute()])->save();

        $this->actingAs($this->siswa)
            ->postJson(route('exam.submit', $session))
            ->assertForbidden();

        $session->refresh();

        $this->assertSame(SessionStatus::AutoSubmitted, $session->status);
        $this->assertTrue($session->isGraded());
        $this->assertEqualsWithDelta(10.0, (float) $session->score, 0.01);
    }

    public function test_client_diam_ikut_dinilai(): void
    {
        $session = $this->mulaiSesi();
        $this->jawab($session, $this->questions['q1'], 'B');

        // Sesi "diam": heartbeat lama, deadline masih depan.
        $session->forceFill(['last_heartbeat_at' => now()->subMinutes(10)])->save();

        $ditungup = app(ExamSessionService::class)->closeIdleSessions();

        $session->refresh();

        $this->assertSame(1, $ditungup);
        $this->assertSame(SessionStatus::AutoSubmitted, $session->status);
        $this->assertTrue($session->isGraded());
        $this->assertEqualsWithDelta(10.0, (float) $session->score, 0.01);
    }

    // -----------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------

    private function mulaiSesi(): ExamSession
    {
        return app(ExamSessionService::class)->start($this->siswa, $this->exam);
    }

    private function jawab(ExamSession $session, Question $question, string $label): void
    {
        app(ExamSessionService::class)->saveAnswer($session, $question->id, $label, false);
    }

    private function jawaban(ExamSession $session, Question $question)
    {
        return $session->answers()
            ->where('question_id', $question->id)
            ->firstOrFail();
    }

    /**
     * @param  array<int, array{model: Question, points: int}>  $items
     */
    private function buatUjian(array $items): Exam
    {
        $exam = Exam::factory()->ongoing()->create([
            'duration_minutes' => 30,
            'random_questions' => false,
            'random_options' => false,
            'max_violations' => 3,
        ]);

        foreach ($items as $index => $item) {
            ExamQuestion::query()->create([
                'exam_id' => $exam->id,
                'question_id' => $item['model']->id,
                'position' => $index + 1,
                'points' => $item['points'],
            ]);
        }

        return $exam->refresh();
    }

    private function soalPg(string $kunci): Question
    {
        return Question::factory()->create([
            'subject_id' => $this->subject->id,
            'options_json' => [
                'A' => 'Opsi A',
                'B' => 'Opsi B',
                'C' => 'Opsi C',
                'D' => 'Opsi D',
            ],
            'correct_answer' => $kunci,
            'default_points' => 10,
        ]);
    }

    private function soalUraian(): Question
    {
        return Question::factory()->essay()->create([
            'subject_id' => $this->subject->id,
            'default_points' => 10,
        ]);
    }
}
