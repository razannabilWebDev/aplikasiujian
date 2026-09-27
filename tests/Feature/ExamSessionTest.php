<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_petunjuk_berlaku_berdasarkan_jadwal(): void
    {
        $exam = Exam::factory()->create([
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
        ]);

        $session = ExamSession::factory()->create([
            'exam_id' => $exam->id,
            'deadline' => now()->addMinutes(30),
        ]);

        $this->assertTrue($session->acceptsAutoSave());
        $this->assertEqualsWithDelta(1800, $session->remainingSeconds(), 5);
    }

    public function test_sesi_yang_lewat_deadline_menolak_autosave(): void
    {
        $exam = Exam::factory()->create();
        $session = ExamSession::factory()->create([
            'exam_id' => $exam->id,
            'deadline' => now()->subMinute(),
        ]);

        $this->assertTrue($session->isExpired());
        $this->assertFalse($session->acceptsAutoSave());
        $this->assertSame(0, $session->remainingSeconds());
    }

    public function test_sisa_jatah_pelanggaran(): void
    {
        $exam = Exam::factory()->create(['max_violations' => 3]);
        $session = ExamSession::factory()->create([
            'exam_id' => $exam->id,
            'violation_count' => 1,
        ]);

        $this->assertSame(2, $session->remainingViolationAllowance());
    }

    public function test_jawaban_acak_diterjemahkan_ke_label_asli(): void
    {
        $session = ExamSession::factory()->create();

        $answer = StudentAnswer::factory()->create([
            'session_id' => $session->id,
            // banks soal aslinya: A=..., B=..., C=..., D=...
            // mapAcak: label tampil "C" sebenarnya menunjuk ke label asli "A"
            'answer' => 'C',
            'option_map' => ['A' => 'C', 'B' => 'A', 'C' => 'B', 'D' => 'D'],
        ]);

        $this->assertSame('B', $answer->originalAnswer());
    }

    public function test_jawaban_tanpa_acak_mengembalikan_label_apa_adanya(): void
    {
        $session = ExamSession::factory()->create();

        $answer = StudentAnswer::factory()->create([
            'session_id' => $session->id,
            'answer' => 'A',
            'option_map' => null,
        ]);

        $this->assertSame('A', $answer->originalAnswer());
    }

    public function test_token_ujian_unik_dibuat_otomatis(): void
    {
        $tokens = collect(range(1, 25))
            ->map(fn () => Exam::generateUniqueToken())
            ->all();

        $this->assertCount(25, array_unique($tokens));

        foreach ($tokens as $token) {
            $this->assertSame(6, strlen($token));
        }
    }

    public function test_relasi_sesi_menyertakan_data_yang_dibutuhkan(): void
    {
        $user = User::factory()->siswa()->create();
        $exam = Exam::factory()->create(['created_by' => null]);

        $session = ExamSession::factory()->create([
            'exam_id' => $exam->id,
            'user_id' => $user->id,
        ]);

        $loaded = ExamSession::query()
            ->with(['exam.subject', 'user', 'answers', 'violations'])
            ->findOrFail($session->id);

        $this->assertSame($exam->id, $loaded->exam->id);
        $this->assertSame($user->id, $loaded->user->id);
        $this->assertNotNull($loaded->exam->subject);
    }
}
