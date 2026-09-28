<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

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
 * Enforcement sub-tahap 1C: menutup sesi yang client-nya diam.
 *
 * Pemicu auto-submit sekarang tinggal dua: `deadline` habis (middleware
 * `exam.active`, sudah diuji 1A) dan client diam lebih dari
 * HEARTBEAT_GRACE_SECONDS. Yang diuji di sini hanya yang kedua --
 * `ExamSessionService::closeIdleSessions()` dan command `exam:enforce-idle`.
 *
 * Kasus-kasus yang tidak boleh dipegang command ini ikut dikunci:
 * sesi final dan sesi yang `deadline`-nya sudah lewat (domain 1A).
 */
class ExamIdleEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private ExamSessionService $sessions;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sessions = app(ExamSessionService::class);

        $this->exam = Exam::factory()->ongoing()->create([
            'duration_minutes' => 30,
            'max_violations' => 3,
        ]);

        // `start()` me-seed jawaban dari soal, jadi ujian harus punya soal
        // supaya sesi terbentuk identik dengan jalur produksi.
        $question = Question::factory()->create(['subject_id' => $this->exam->subject_id]);

        ExamQuestion::query()->create([
            'exam_id' => $this->exam->id,
            'question_id' => $question->id,
            'position' => 1,
            'points' => 10,
        ]);
    }

    private function startIdleSession(): ExamSession
    {
        $student = User::factory()->siswa()->create();

        return $this->sessions->start($student, $this->exam);
    }

    private function makeStale(ExamSession $session, int $extraSeconds = 1): void
    {
        $session->forceFill([
            'last_heartbeat_at' => now()->subSeconds(
                ExamSession::HEARTBEAT_GRACE_SECONDS + $extraSeconds,
            ),
        ])->save();
    }

    private function freshSession(): ExamSession
    {
        $session = $this->startIdleSession();

        // Sesi yang baru mulai sudah punya `last_heartbeat_at = now()`.
        $session->refresh();

        return $session;
    }

    public function test_sesi_dengan_heartbeat_segar_tidak_ditutup(): void
    {
        $session = $this->freshSession();

        $closed = $this->sessions->closeIdleSessions();

        $this->assertSame(0, $closed);
        $this->assertSame(SessionStatus::Ongoing, $session->refresh()->status);
    }

    public function test_sesi_diam_lebih_dari_grace_ditutup_otomatis(): void
    {
        $session = $this->freshSession();
        $this->makeStale($session);

        $this->assertFalse($session->isClientAlive());

        $closed = $this->sessions->closeIdleSessions();

        $this->assertSame(1, $closed);
        $this->assertSame(SessionStatus::AutoSubmitted, $session->refresh()->status);
        $this->assertNotNull($session->refresh()->submit_time);
    }

    public function test_sesi_diam_persis_di_batas_grace_masih_hidup(): void
    {
        $session = $this->freshSession();

        // Tepat HEARTBEAT_GRACE_SECONDS: `silent <= grace` => masih hidup.
        $session->forceFill([
            'last_heartbeat_at' => now()->subSeconds(ExamSession::HEARTBEAT_GRACE_SECONDS),
        ])->save();

        $this->assertTrue($session->isClientAlive());

        $closed = $this->sessions->closeIdleSessions();

        $this->assertSame(0, $closed);
        $this->assertSame(SessionStatus::Ongoing, $session->refresh()->status);
    }

    public function test_enforcement_idempoten_tidak_menggeser_submit_time(): void
    {
        $session = $this->freshSession();
        $this->makeStale($session);

        $this->assertSame(1, $this->sessions->closeIdleSessions());

        $submitTime = $session->refresh()->submit_time;
        $this->assertNotNull($submitTime);

        // Panggilan kedua (mis. command + lazy-close di saat yang sama)
        // tidak boleh menggeser apa pun.
        $this->assertSame(0, $this->sessions->closeIdleSessions());
        $this->assertSame(SessionStatus::AutoSubmitted, $session->refresh()->status);
        $this->assertEquals($submitTime, $session->refresh()->submit_time);
    }

    public function test_last_heartbeat_null_dianggap_mati(): void
    {
        $session = $this->startIdleSession();

        $session->forceFill(['last_heartbeat_at' => null])->save();

        $closed = $this->sessions->closeIdleSessions();

        $this->assertSame(1, $closed);
        $this->assertSame(SessionStatus::AutoSubmitted, $session->refresh()->status);
    }

    public function test_sesi_final_tidak_disentuh(): void
    {
        $session = $this->freshSession();
        $this->makeStale($session);

        // Siswa sempat menekan "Selesai" sebelum command berjalan.
        $this->sessions->submit($session, SessionStatus::Submitted);

        $closed = $this->sessions->closeIdleSessions();

        $this->assertSame(0, $closed);
        $this->assertSame(SessionStatus::Submitted, $session->refresh()->status);
    }

    public function test_sesi_yang_deadline_nya_sudah_lewat_tidak_disentuh(): void
    {
        $session = $this->freshSession();
        $this->makeStale($session);

        // Batas waktu lewat: itu domain middleware 1A (`expired`), bukan
        // urusan command ini. Menutupnya di dua tempat membuat status
        // tidak bisa ditelusuri asal-usulnya.
        $session->forceFill(['deadline' => now()->subMinute()])->save();

        $closed = $this->sessions->closeIdleSessions();

        $this->assertSame(0, $closed);
        $this->assertSame(SessionStatus::Ongoing, $session->refresh()->status);
    }

    public function test_batch_limit_dihormati(): void
    {
        // Tiga siswa, satu ujian -> tiga sesi basi.
        $sessions = collect();
        foreach (range(1, 3) as $ignored) {
            $session = $this->startIdleSession();
            $this->makeStale($session);
            $sessions->push($session);
        }

        $closed = $this->sessions->closeIdleSessions(limit: 1);

        $this->assertSame(1, $closed);

        $autoCount = $sessions->map(fn ($session) => $session->refresh()->status)
            ->filter(fn ($status) => $status === SessionStatus::AutoSubmitted)
            ->count();

        $this->assertSame(1, $autoCount);
    }

    public function test_command_enforce_idle_menutup_sesi_diam(): void
    {
        $session = $this->freshSession();
        $this->makeStale($session);

        $this->artisan('exam:enforce-idle')->assertSuccessful();

        $this->assertSame(SessionStatus::AutoSubmitted, $session->refresh()->status);
    }

    public function test_log_pelanggaran_tidak_mengganggu_penutupan(): void
    {
        $session = $this->freshSession();

        // Log pelanggaran apa pun (termasuk bobot 1) tidak boleh
        // menghidupkan kembali sesi yang client-nya sudah pergi.
        $this->sessions->logViolation($session, ViolationType::TabSwitch, 'test');
        $this->makeStale($session);

        $this->assertSame(1, $this->sessions->closeIdleSessions());
        $this->assertSame(SessionStatus::AutoSubmitted, $session->refresh()->status);
    }
}
