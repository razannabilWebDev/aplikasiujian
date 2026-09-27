<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Services\ExamSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Aturan pembuatan sesi ujian (ExamSessionService::start + seedAnswers).
 *
 * Ini pondasi yangHolding auto-grading tetap konsisten: urutan soal dan
 * acakan opsi harus di-fix SEKALI per siswa, bukan dihitung ulang tiap
 * reload (lihat Catatan Teknis no. 4 di tasklist.md).
 */
class ExamSessionStartTest extends TestCase
{
    use RefreshDatabase;

    private ExamSessionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(ExamSessionService::class);
    }

    public function test_sesi_membekukan_deadline_dan_menabrak_jadwal_ujian(): void
    {
        $exam = $this->makeExam(['duration_minutes' => 30]);
        $siswa = User::factory()->siswa()->create();

        $session = $this->service->start($siswa, $exam);

        $this->assertEqualsWithDelta(1800, $session->remainingSeconds(), 5);
    }

    public function test_deadline_dibatasi_jadwal_berakhir_ujian(): void
    {
        /*
         * Ujian 3 jam tapi baru dibuka 10 menit sebelum ditutup: siswa tidak
         * boleh dapat 3 jam, hanya 10 menit yang tersisa.
         */
        $exam = $this->makeExam([
            'duration_minutes' => 180,
            'end_time' => now()->addMinutes(10),
        ]);

        $session = $this->service->start(User::factory()->siswa()->create(), $exam);

        $this->assertEqualsWithDelta(600, $session->remainingSeconds(), 5);
    }

    public function test_start_idempoten_dan_tidak_memberi_waktu_tambahan(): void
    {
        $exam = $this->makeExam();
        $siswa = User::factory()->siswa()->create();

        $pertama = $this->service->start($siswa, $exam);
        $kedua = $this->service->start($siswa, $exam);

        $this->assertSame($pertama->id, $kedua->id);
        $this->assertDatabaseCount('exam_sessions', 1);

        // Deadline terkunci di sesi pertama -- klik ganda "Mulai" tidak
        // boleh menambah atau mengurangi waktu siswa.
        $this->assertTrue($pertama->deadline->equalTo($kedua->refresh()->deadline));
    }

    public function test_start_tidak_menulis_ulang_jawaban_saat_dipanggil_lagi(): void
    {
        $exam = $this->makeExam();
        $siswa = User::factory()->siswa()->create();

        $session = $this->service->start($siswa, $exam);
        $pertama = $session->answers()->orderBy('position')->get()
            ->map(fn (StudentAnswer $a) => [$a->question_id, $a->position, $a->option_map])
            ->all();

        // Siswa sudah menjawab, lalu membuka halaman ujian lagi.
        $session->answers()->first()->update(['answer' => 'A']);

        $this->service->start($siswa, $exam->refresh());

        $kedua = $session->answers()->orderBy('position')->get()
            ->map(fn (StudentAnswer $a) => [$a->question_id, $a->position, $a->option_map])
            ->all();

        $this->assertSame($pertama, $kedua, 'Urutan & option_map harus tetap sama.');
        $this->assertDatabaseHas('student_answers', ['session_id' => $session->id, 'answer' => 'A']);
    }

    public function test_semua_soal_terisi_dengan_position_urut(): void
    {
        $exam = $this->makeExam();
        $session = $this->service->start(User::factory()->siswa()->create(), $exam);

        $answers = $session->answers()->orderBy('position')->get();

        $this->assertCount(3, $answers);
        $this->assertSame([1, 2, 3], $answers->pluck('position')->all());
        $this->assertEqualsCanonicalizing(
            $exam->questions()->pluck('questions.id')->all(),
            $answers->pluck('question_id')->all(),
        );
    }

    public function test_option_map_tidak_pernah_identik_saat_acak_aktif(): void
    {
        /*
         * Kalau acakan menghasilkan permutasi identitas, posisi kunci jadi
         * petunjuk gratis. Untuk 3 soalx 1 dari 6 peluang per soal, jadi
         * cukup sering untuk diuji.
         */
        $exam = $this->makeExam(['random_options' => true]);

        for ($sesi = 0; $sesi < 15; $sesi++) {
            $session = $this->service->start(User::factory()->siswa()->create(), $exam);

            foreach ($session->answers()->get() as $answer) {
                $map = $answer->option_map;

                $this->assertNotEmpty($map, 'option_map tidak boleh kosong untuk soal pilihan ganda.');
                $this->assertNotEquals(
                    array_keys($map),
                    array_values($map),
                    'option_map tidak boleh berupa permutasi identitas.',
                );

                // Peta harus berupa permutasi yang sah: label sama, urutan
                // nilai tetap satu-satu.
                $this->assertEqualsCanonicalizing(array_keys($map), array_values($map));
            }
        }
    }

    public function test_option_map_identik_saat_acak_nonaktif(): void
    {
        $exam = $this->makeExam(['random_options' => false]);
        $session = $this->service->start(User::factory()->siswa()->create(), $exam);

        foreach ($session->answers()->get() as $answer) {
            $this->assertSame(
                ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D'],
                $answer->option_map,
            );
        }
    }

    public function test_urutan_soal_diacak_saat_acak_aktif(): void
    {
        $exam = $this->makeExam(['random_questions' => true]);

        $urutan = [];

        for ($sesi = 0; $sesi < 12; $sesi++) {
            $session = $this->service->start(User::factory()->siswa()->create(), $exam);

            $urutan[] = $session->answers()->orderBy('position')->pluck('question_id')->implode(',');
        }

        $this->assertGreaterThan(
            1,
            count(array_unique($urutan)),
            '12 sesi harus menghasilkan lebih dari satu urutan soal.',
        );
    }

    public function test_soal_essay_tidak_mendapat_option_map(): void
    {
        $exam = $this->makeExam();

        $essay = Question::factory()->essay()->create(['subject_id' => $exam->subject_id]);
        ExamQuestion::query()->create([
            'exam_id' => $exam->id,
            'question_id' => $essay->id,
            'position' => 4,
            'points' => 10,
        ]);

        $session = $this->service->start(User::factory()->siswa()->create(), $exam->refresh());

        $this->assertSame([], $session->answers()->where('question_id', $essay->id)->firstOrFail()->option_map);
    }

    public function test_policy_join_menolak_ujian_yang_belum_dibuka(): void
    {
        $belumDibuka = $this->makeExam([
            'start_time' => now()->addHour(),
            'end_time' => now()->addDay(),
            'status' => ExamStatus::Scheduled,
        ]);

        $sudahSelesai = $this->makeExam([
            'start_time' => now()->subDay(),
            'end_time' => now()->subHour(),
            'status' => ExamStatus::Finished,
        ]);

        $sedangBerlangsung = $this->makeExam();

        $siswa = User::factory()->siswa()->create();

        $this->assertFalse(Gate::forUser($siswa)->allows('join', $belumDibuka));
        $this->assertFalse(Gate::forUser($siswa)->allows('join', $sudahSelesai));
        $this->assertTrue(Gate::forUser($siswa)->allows('join', $sedangBerlangsung));
    }

    public function test_policy_join_menolak_admin_dan_guru(): void
    {
        $exam = $this->makeExam();

        // Ruang ujian adalah hak siswa. Admin/Guru managing lewat
        // modulExam, bukan dengan ikut mengerjakan.
        $this->assertFalse(Gate::forUser(User::factory()->guru()->create())->allows('join', $exam));
        $this->assertFalse(Gate::forUser(User::factory()->admin()->create())->allows('join', $exam));
    }

    private function makeExam(array $attributes = []): Exam
    {
        $exam = Exam::factory()->ongoing()->create(array_merge([
            'duration_minutes' => 30,
            'random_questions' => false,
            'random_options' => false,
        ], $attributes));

        $questions = Question::factory()->count(3)->create([
            'subject_id' => $exam->subject_id,
        ]);

        foreach ($questions as $index => $question) {
            ExamQuestion::query()->create([
                'exam_id' => $exam->id,
                'question_id' => $question->id,
                'position' => $index + 1,
                'points' => 10,
            ]);
        }

        return $exam->refresh();
    }
}
