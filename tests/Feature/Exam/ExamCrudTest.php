<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kelola Ujian (PRD § 2E — item 4.2): CRUD, token PIN unik, sinkronisasi
 * pivot (position + points), RBAC per-guru, dan kunci jadwal/soal untuk
 * ujian yang sudah berjalan.
 */
final class ExamCrudTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $guruLain;

    private User $admin;

    private Subject $mtk;

    private Subject $fis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create();
        $this->guruLain = User::factory()->guru()->create();
        $this->admin = User::factory()->admin()->create();
        $this->mtk = Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        $this->fis = Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);
    }

    /**
     * Payload lengkap pembuatan/ubahan ujian.
     *
     * @param  array<int, int>  $questionIds
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $questionIds, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Ulangan Harian Matematika',
            'subject_id' => $this->mtk->id,
            'description' => 'Ujian bab 1 — aljabar dan geometri.',
            'duration_minutes' => 90,
            'start_time' => now()->addDay()->format('Y-m-d\TH:i'),
            'end_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'max_violations' => 3,
            'random_questions' => '1',
            'random_options' => '0',
            'show_score' => '1',
            'question_ids' => $questionIds,
        ], $overrides);
    }

    /**
     * @return Collection<int, Question>
     */
    private function soalMtk(int $count): Collection
    {
        return Question::factory()->count($count)->create([
            'subject_id' => $this->mtk->id,
            'created_by' => $this->guru->id,
        ]);
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('exams.index'))->assertRedirect(route('login'));
        $this->get(route('exams.create'))->assertRedirect(route('login'));
    }

    public function test_siswa_tidak_boleh_membuka_kelola_ujian(): void
    {
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('exams.create'))
            ->assertForbidden();
    }

    public function test_guru_membuat_ujian_dengan_token_dan_paket_soal(): void
    {
        $soals = $this->soalMtk(2);

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload(
                $soals->pluck('id')->all(),
                ['points' => [$soals[0]->id => 10, $soals[1]->id => 15]],
            ))
            ->assertRedirect(route('exams.index'));

        $exam = Exam::query()->firstOrFail();

        $this->assertSame($this->mtk->id, $exam->subject_id);
        $this->assertSame($this->guru->id, $exam->created_by);
        $this->assertSame(90, $exam->duration_minutes);
        $this->assertSame(ExamStatus::Scheduled, $exam->status);
        $this->assertTrue($exam->random_questions);
        $this->assertFalse($exam->random_options);
        $this->assertTrue($exam->show_score);
        $this->assertSame(6, strlen($exam->token));
        $this->assertMatchesRegularExpression(
            '/^[A-HJ-NP-Z2-9]{6}$/',
            $exam->token,
            'Token harus 6 karakter dari alfabet tanpa karakter ambigu (0/O, 1/I/L).',
        );

        // Pivot tersinkron: urutan sesuai pilihan guru, poin sesuai kiriman.
        $this->assertSame([1, 2], $exam->questions->pluck('pivot.position')->all());
        $this->assertSame([10, 15], $exam->questions->pluck('pivot.points')->all());
    }

    public function test_token_dibuat_unik_untuk_setiap_ujian(): void
    {
        $soals = $this->soalMtk(1);

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($soals->pluck('id')->all()));
        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($soals->pluck('id')->all()));

        $tokens = Exam::query()->pluck('token');

        $this->assertCount(2, $tokens);
        $this->assertSame(2, $tokens->unique()->count());
    }

    public function test_ujian_wajib_minimal_satu_soal(): void
    {
        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload([]))
            ->assertSessionHasErrors('question_ids');

        $this->assertSame(0, Exam::query()->count());
    }

    public function test_soal_lintas_mapel_ditolak(): void
    {
        $soalMtk = $this->soalMtk(1)->first();
        $soalFis = Question::factory()->create([
            'subject_id' => $this->fis->id,
            'created_by' => $this->guru->id,
        ]);

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload([$soalMtk->id, $soalFis->id]))
            ->assertSessionHasErrors('question_ids');
    }

    public function test_batas_akhir_harus_setelah_waktu_mulai(): void
    {
        $soals = $this->soalMtk(1);
        $payload = $this->payload($soals->pluck('id')->all());
        $payload['end_time'] = $payload['start_time'];

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $payload)
            ->assertSessionHasErrors('end_time');
    }

    public function test_poin_per_soal_harus_minimal_satu(): void
    {
        $soal = $this->soalMtk(1)->first();

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload(
                [$soal->id],
                ['points' => [$soal->id => 0]],
            ))
            ->assertSessionHasErrors('points.'.$soal->id);
    }

    public function test_guru_hanya_melihat_ujian_milik_sendiri(): void
    {
        $milikSaya = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'UJIAN-SAYA-UNIK',
        ]);

        Exam::factory()->create([
            'created_by' => $this->guruLain->id,
            'subject_id' => $this->mtk->id,
            'title' => 'UJIAN-ORANG-LAIN',
        ]);

        $this->actingAs($this->guru)
            ->get(route('exams.index'))
            ->assertOk()
            ->assertSee('UJIAN-SAYA-UNIK')
            ->assertDontSee('UJIAN-ORANG-LAIN');

        // Admin melihat keduanya.
        $this->actingAs($this->admin)
            ->get(route('exams.index'))
            ->assertOk()
            ->assertSee('UJIAN-SAYA-UNIK')
            ->assertSee('UJIAN-ORANG-LAIN');

        $this->assertSame(1, Exam::query()
            ->where('created_by', $this->guru->id)
            ->count());
        $this->assertSame($milikSaya->id, Exam::query()
            ->where('created_by', $this->guru->id)
            ->value('id'));
    }

    public function test_filter_status_berdasarkan_jadwal(): void
    {
        Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'UJIAN-BERLANGSUNG',
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'status' => ExamStatus::Ongoing,
        ]);

        Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'UJIAN-TERJADWAL',
            'start_time' => now()->addHour(),
            'end_time' => now()->addDays(2),
            'status' => ExamStatus::Scheduled,
        ]);

        $this->actingAs($this->guru)
            ->get(route('exams.index', ['status' => 'ongoing']))
            ->assertOk()
            ->assertSee('UJIAN-BERLANGSUNG')
            ->assertDontSee('UJIAN-TERJADWAL');
    }

    public function test_form_tambah_merender_hook_picker_soal(): void
    {
        $this->soalMtk(1);

        $this->actingAs($this->guru)
            ->get(route('exams.create'))
            ->assertOk()
            ->assertSee('data-exam-form', false)
            ->assertSee('data-exam-subject', false)
            ->assertSee('data-question-row', false)
            ->assertSee('data-question-check', false);
    }

    public function test_guru_mengubah_ujian_milik_sendiri_sebelum_berjalan(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $soals = $this->soalMtk(2);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload(
                $soals->pluck('id')->all(),
                [
                    'title' => 'Judul Baru',
                    'duration_minutes' => 60,
                    'points' => [$soals[0]->id => 10, $soals[1]->id => 20],
                ],
            ))
            ->assertRedirect(route('exams.index'));

        $exam->refresh();

        $this->assertSame('Judul Baru', $exam->title);
        $this->assertSame(60, $exam->duration_minutes);
        $this->assertSame(2, $exam->questions()->count());
        $this->assertSame([10, 20], $exam->questions->pluck('pivot.points')->all());
    }

    public function test_guru_tidak_boleh_mengubah_atau_menghapus_ujian_orang_lain(): void
    {
        $milikLain = Exam::factory()->create([
            'created_by' => $this->guruLain->id,
            'subject_id' => $this->mtk->id,
        ]);

        $soals = $this->soalMtk(1);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $milikLain), $this->payload($soals->pluck('id')->all()))
            ->assertForbidden();

        $this->actingAs($this->guru)
            ->delete(route('exams.destroy', $milikLain))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', ['id' => $milikLain->id]);
    }

    public function test_admin_boleh_mengubah_ujian_milik_guru(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $soals = $this->soalMtk(1);

        $this->actingAs($this->admin)
            ->put(route('exams.update', $exam), $this->payload(
                $soals->pluck('id')->all(),
                ['title' => 'Diubah Admin'],
            ))
            ->assertRedirect(route('exams.index'));

        $this->assertSame('Diubah Admin', $exam->refresh()->title);
    }

    public function test_ujian_tanpa_sesi_bisa_dihapus(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $this->actingAs($this->guru)
            ->delete(route('exams.destroy', $exam))
            ->assertRedirect(route('exams.index'));

        $this->assertDatabaseMissing('exams', ['id' => $exam->id]);
    }

    public function test_ujian_yang_sudah_ada_sesi_tidak_bisa_dihapus(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->guru)
            ->delete(route('exams.destroy', $exam))
            ->assertForbidden();

        $this->assertDatabaseHas('exams', ['id' => $exam->id]);
    }

    public function test_ujian_berjalan_terkunci_soal_dan_jadwal(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'Ujian Berjalan',
            'duration_minutes' => 90,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'status' => ExamStatus::Ongoing,
        ]);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $soals = $this->soalMtk(1);

        // Klien nakal mengirim jadwal & soal baru; semuanya wajib ditolak.
        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload(
                $soals->pluck('id')->all(),
                ['duration_minutes' => 45],
            ))
            ->assertSessionHasErrors([
                'subject_id', 'duration_minutes', 'start_time', 'end_time', 'question_ids',
            ]);

        $this->assertSame('Ujian Berjalan', $exam->refresh()->title);
        $this->assertSame(90, $exam->duration_minutes);
        $this->assertSame(0, $exam->questions()->count());
    }

    public function test_ujian_berjalan_masih_bisa_ubah_judul_dan_konfigurasi(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'Ujian Berjalan',
            'duration_minutes' => 90,
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'status' => ExamStatus::Ongoing,
            'max_violations' => 3,
            'show_score' => true,
        ]);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), [
                'title' => 'Judul Baru',
                'description' => 'Deskripsi baru',
                'max_violations' => 5,
                'random_questions' => '1',
                'random_options' => '1',
                'show_score' => '0',
            ])
            ->assertRedirect(route('exams.index'));

        $exam->refresh();

        $this->assertSame('Judul Baru', $exam->title);
        $this->assertSame('Deskripsi baru', $exam->description);
        $this->assertSame(5, $exam->max_violations);
        $this->assertTrue($exam->random_questions);
        $this->assertTrue($exam->random_options);
        $this->assertFalse($exam->show_score);
        // Jadwal & durasi tidak tersentuh.
        $this->assertSame(90, $exam->duration_minutes);
        $this->assertTrue($exam->start_time->lt(now()));
    }

    public function test_form_edit_ujian_berjalan_menampilkan_paket_terkunci(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $soal = $this->soalMtk(1)->first();
        $exam->questions()->attach($soal->id, ['position' => 1, 'points' => 10]);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->guru)
            ->get(route('exams.edit', $exam))
            ->assertOk()
            ->assertSee('Paket Soal (Terkunci)', false)
            ->assertDontSee('data-question-check', false)
            ->assertSee($exam->token);
    }
}
