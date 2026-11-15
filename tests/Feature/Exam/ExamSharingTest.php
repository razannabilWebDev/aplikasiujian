<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sharing ujian antar guru se-mapel (PRD § 4H "Sharing Ujian Se-Mapel").
 *
 * Aturan inti yang dijaga di sini:
 *  - Guru pengampu mapel yang sama melihat ujian rekan di MENU TERPISAH
 *    "Salin Ujian" (`exams.shared`, guru-saja) dan boleh MENYALINNYA —
 *    salinan jadi ujian miliknya (token baru, jadwal netral, paket soal
 *    dirujuk bersama tanpa menggandakan data soal). Daftar Kelola Ujian
 *    hanya memuat ujian milik sendiri.
 *  - Guru yang TIDAK mengampu mapel itu tidak melihat apa pun dan ditolak 403.
 *  - `view`/`update`/`delete` tetap kepemilikan: rekap nilai & kunci sesi
 *    ujian asal tidak pernah bocor ke rekan se-mapel.
 *  - Tanpa penetapan admin (pivot kosong), perilaku kembali persis seperti
 *    sebelum fitur ini: guru hanya melihat ujian miliknya sendiri.
 */
final class ExamSharingTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $guruSeMapel;

    private User $guruLainMapel;

    private User $admin;

    private Subject $mtk;

    private Subject $fis;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create(['name' => 'Budi Guru A']);
        $this->guruSeMapel = User::factory()->guru()->create(['name' => 'Sinta Guru B']);
        $this->guruLainMapel = User::factory()->guru()->create(['name' => 'Rani Guru C']);
        $this->admin = User::factory()->admin()->create();

        $this->mtk = Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        $this->fis = Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);

        /*
         * Penetapan pengampu versi singkat (normalnya lewat UI Admin):
         * Sinta mengampu Matematika — sama dengan Budi. Rani mengampu
         * Fisika saja, jadi TIDAK se-mapel dengan Budi.
         */
        $this->guruSeMapel->subjects()->attach($this->mtk->id);
        $this->guruLainMapel->subjects()->attach($this->fis->id);
    }

    /**
     * Ujian milik Budi dengan satu soal + poin + kelas tujuan.
     */
    private function ujianMtk(array $overrides = []): Exam
    {
        $exam = Exam::factory()->create(array_merge([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'UJIAN-MTK-MILIK-BUDI',
        ], $overrides));

        $soal = Question::factory()->create([
            'subject_id' => $this->mtk->id,
            'created_by' => $this->guru->id,
            'text' => 'Soal paket asli',
        ]);

        $exam->questionsPivot()->create([
            'question_id' => $soal->id,
            'position' => 1,
            'points' => 25,
        ]);

        $exam->classTags()->create(['class_name' => 'X-A']);

        return $exam;
    }

    public function test_guru_se_mapel_melihat_ujian_rekan_di_menu_salin(): void
    {
        $exam = $this->ujianMtk();

        /*
         * Pemisahan menu (keputusan revisi): daftar Kelola Ujian hanya
         * memuat ujian milik sendiri; ujian rekan hidup di halaman
         * terpisah `exams.shared`.
         */
        $this->actingAs($this->guruSeMapel)
            ->get(route('exams.index'))
            ->assertOk()
            ->assertDontSee('UJIAN-MTK-MILIK-BUDI');

        $this->actingAs($this->guruSeMapel)
            ->get(route('exams.shared'))
            ->assertOk()
            ->assertSee('UJIAN-MTK-MILIK-BUDI')
            // Label pemilik + aksi salin (URL form POST) di halaman ini.
            ->assertSee('dari: Budi Guru A')
            ->assertSee(route('exams.duplicate', $exam));
    }

    public function test_pemilik_tidak_melihat_ujian_sendiri_di_menu_salin(): void
    {
        $this->ujianMtk();

        // Ujian milik sendiri tidak ada di halaman Salin — sudah dikelola di
        // Kelola Ujian; halaman ini hanya untuk ujian GURU LAIN.
        $this->actingAs($this->guru)
            ->get(route('exams.shared'))
            ->assertOk()
            ->assertDontSee('UJIAN-MTK-MILIK-BUDI');
    }

    public function test_admin_ditanggung_403_di_menu_salin(): void
    {
        $this->actingAs($this->admin)
            ->get(route('exams.shared'))
            ->assertForbidden();

        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('exams.shared'))
            ->assertForbidden();
    }

    public function test_guru_yang_bukan_se_mapel_tidak_melihat_ujian_rekan(): void
    {
        $this->ujianMtk();

        $this->actingAs($this->guruLainMapel)
            ->get(route('exams.index'))
            ->assertOk()
            ->assertDontSee('UJIAN-MTK-MILIK-BUDI');

        $this->actingAs($this->guruLainMapel)
            ->get(route('exams.shared'))
            ->assertOk()
            ->assertDontSee('UJIAN-MTK-MILIK-BUDI');
    }

    public function test_tanpa_penetapan_pengampu_daftar_kembali_hanya_milik_sendiri(): void
    {
        $this->ujianMtk();

        // Guru tanpa satu pun penetapan mapel tidak tiba-tiba melihat ujian
        // se-mapel — pivot kosong tidak mengizinkan apa pun.
        $tanpaAmpu = User::factory()->guru()->create();

        $this->actingAs($tanpaAmpu)
            ->get(route('exams.index'))
            ->assertOk()
            ->assertDontSee('UJIAN-MTK-MILIK-BUDI');

        $this->actingAs($tanpaAmpu)
            ->get(route('exams.shared'))
            ->assertOk()
            ->assertDontSee('UJIAN-MTK-MILIK-BUDI');
    }

    public function test_guru_se_mapel_menyalin_ujian_rekan(): void
    {
        $exam = $this->ujianMtk();

        $this->actingAs($this->guruSeMapel)
            ->post(route('exams.duplicate', $exam))
            ->assertRedirect(route('exams.edit', Exam::query()->latest('id')->firstOrFail()))
            ->assertSessionHas('success');

        $copy = Exam::query()->latest('id')->firstOrFail();

        // Salinan milik penyalin, mapel & metadata sama.
        $this->assertNotSame($exam->id, $copy->id);
        $this->assertSame($this->guruSeMapel->id, $copy->created_by);
        $this->assertSame($this->mtk->id, $copy->subject_id);
        $this->assertSame($exam->title, $copy->title);
        $this->assertSame($exam->duration_minutes, $copy->duration_minutes);

        // Token baru: unik dan mengikuti format PIN tanpa karakter ambigu.
        $this->assertNotSame($exam->token, $copy->token);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $copy->token);

        /*
         * Jadwal dinetralkan ke masa lampau: status efektif "Selesai", jadi
         * salinan mustahil dimasuki siswa dengan token barunya sebelum guru
         * mengatur jadwal baru di halaman edit.
         */
        $this->assertTrue($copy->end_time->isPast());
        $this->assertSame(ExamStatus::Finished, $copy->effectiveStatus());

        // Paket soal DIRUJUK BERSAMA — pivot salinan menunjuk soal yang sama
        // dengan position + points utuh, dan tabel soal tidak bertambah.
        $this->assertSame(1, $copy->questions()->count());
        $pivot = $copy->questionsPivot()->firstOrFail();
        $this->assertSame($exam->questions()->firstOrFail()->id, $pivot->question_id);
        $this->assertSame(1, $pivot->position);
        $this->assertSame(25, $pivot->points);
        $this->assertSame(1, Question::count());

        // Kelas tujuan ikut disalin — kosong justru berbahaya karena nol tag
        // berarti "berlaku untuk semua kelas".
        $this->assertSame(
            ['X-A'],
            $copy->classTags->pluck('class_name')->all(),
        );
    }

    public function test_salinan_diatasi_dengan_jadwal_baru_lalu_milik_penyalin(): void
    {
        $exam = $this->ujianMtk();

        $this->actingAs($this->guruSeMapel)
            ->post(route('exams.duplicate', $exam))
            ->assertRedirect();

        $copy = Exam::query()->latest('id')->firstOrFail();

        // Guru penyalin boleh mengatur salinannya sendiri — ia pemilik baru.
        $this->actingAs($this->guruSeMapel)
            ->put(route('exams.update', $copy), [
                'title' => 'Salinan Sinta',
                'subject_id' => $this->mtk->id,
                'description' => 'dari ujian Budi',
                'duration_minutes' => 60,
                'start_time' => now()->addDay()->format('Y-m-d\TH:i'),
                'end_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
                'max_violations' => 3,
                'question_ids' => [$copy->questions()->firstOrFail()->id],
                'class_names' => ['X-A'],
            ])
            ->assertRedirect(route('exams.index'));

        $copy->refresh();

        $this->assertSame('Salinan Sinta', $copy->title);
        $this->assertSame(ExamStatus::Scheduled, $copy->effectiveStatus());
        // Ujian asal tidak tersentuh sama sekali.
        $this->assertSame('UJIAN-MTK-MILIK-BUDI', $exam->refresh()->title);
    }

    public function test_guru_yang_bukan_se_mapel_ditanggung_403_saat_menyalin(): void
    {
        $exam = $this->ujianMtk();

        $this->actingAs($this->guruLainMapel)
            ->post(route('exams.duplicate', $exam))
            ->assertForbidden();

        // Admin boleh menyalin apa pun (konsisten dengan owns()).
        $this->actingAs($this->admin)
            ->post(route('exams.duplicate', $exam))
            ->assertRedirect();

        $this->assertSame(2, Exam::count());
    }

    public function test_ujian_tanpa_soal_tidak_bisa_disalin(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $this->actingAs($this->guruSeMapel)
            ->post(route('exams.duplicate', $exam))
            ->assertRedirect(route('exams.index'))
            ->assertSessionHas('warning');

        $this->assertSame(1, Exam::count());
    }

    public function test_rekap_dan_pengubahan_ujian_asal_tetap_terkunci_dari_rekan(): void
    {
        $exam = $this->ujianMtk();

        $soalBaru = Question::factory()->create([
            'subject_id' => $this->mtk->id,
            'created_by' => $this->guruSeMapel->id,
        ]);

        // `update`/`delete` tetap kepemilikan — ability duplicate tidak melebarkannya.
        $this->actingAs($this->guruSeMapel)
            ->put(route('exams.update', $exam), [
                'title' => 'DIREBUT',
                'subject_id' => $this->mtk->id,
                'duration_minutes' => 60,
                'start_time' => now()->addDay()->format('Y-m-d\TH:i'),
                'end_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
                'question_ids' => [$soalBaru->id],
            ])
            ->assertForbidden();

        $this->actingAs($this->guruSeMapel)
            ->delete(route('exams.destroy', $exam))
            ->assertForbidden();

        $this->assertSame('UJIAN-MTK-MILIK-BUDI', $exam->refresh()->title);
        $this->assertDatabaseHas('exams', ['id' => $exam->id]);

        /*
         * `view` juga tetap kepemilikan: laporan nilai ujian asal (route yang
         * memanggil `ExamPolicy::view`) tidak terbuka untuk rekan se-mapel.
         * Salin tidak butuh membuka halaman itu — service membaca data secara
         * internal.
         */
        $this->actingAs($this->guruSeMapel)
            ->get(route('reports.show', $exam))
            ->assertForbidden();

        // Ujian tanpa sesi siswa tidak masuk rekap, jadi cukup satu pernyataan
        // kunci: penolakan terjadi sebelum konten apa pun dirender.
        $this->assertSame(0, ExamSession::count());
    }

    public function test_picker_soal_memuat_soal_guru_se_mapel(): void
    {
        Question::factory()->create([
            'subject_id' => $this->mtk->id,
            'created_by' => $this->guru->id,
            'text' => 'SOAL-REKAN-SEMAPEL-UNIK',
        ]);

        // Soal mapel lain milik guru yang sama TIDAK ikut — sharing menurut
        // mapel, bukan menurut orang.
        Question::factory()->create([
            'subject_id' => $this->fis->id,
            'created_by' => $this->guru->id,
            'text' => 'SOAL-MAPEL-LAIN-UNIK',
        ]);

        $this->actingAs($this->guruSeMapel)
            ->get(route('exams.create'))
            ->assertOk()
            ->assertSee('SOAL-REKAN-SEMAPEL-UNIK')
            // Asal soal ditandai supaya guru tahu ini bukan miliknya.
            ->assertSee('dari: Budi Guru A')
            ->assertDontSee('SOAL-MAPEL-LAIN-UNIK');

        // Guru non-se-mapel tidak melihat soal rekan sama sekali.
        $this->actingAs($this->guruLainMapel)
            ->get(route('exams.create'))
            ->assertOk()
            ->assertDontSee('SOAL-REKAN-SEMAPEL-UNIK');
    }

    public function test_soal_rekan_bisa_dipakai_dalam_ujian_baru(): void
    {
        $soalRekan = Question::factory()->create([
            'subject_id' => $this->mtk->id,
            'created_by' => $this->guru->id,
        ]);

        $this->actingAs($this->guruSeMapel)
            ->post(route('exams.store'), [
                'title' => 'Ujian Sinta dari Soal Budi',
                'subject_id' => $this->mtk->id,
                'duration_minutes' => 60,
                'start_time' => now()->addDay()->format('Y-m-d\TH:i'),
                'end_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
                'question_ids' => [$soalRekan->id],
            ])
            ->assertRedirect(route('exams.index'));

        $exam = Exam::query()->latest('id')->firstOrFail();

        $this->assertSame($this->guruSeMapel->id, $exam->created_by);
        $this->assertSame([$soalRekan->id], $exam->questions()->pluck('questions.id')->all());
    }
}
