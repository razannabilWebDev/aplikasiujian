<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ExamStatus;
use App\Enums\SessionStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    /**
     * REGRESI N+1 (Ronde A, item A2).
     *
     * `@can('delete', $exam)` dipanggil sekali per baris tabel.Ddulu
     * `ExamPolicy::delete()` memakai `$exam->sessions()->doesntExist()`,
     * jadi setiap baris menembak satu query `exists` ke `exam_sessions`:
     * 15 baris = 15 query. `ExamController::index()` sekarang memakai
     * `withExists(['sessions as has_sessions'])`, jadi jawabannya sudah ada
     * di baris yang sama sebagai subselect di SQL.
     *
     * Yang dihitung HANYA query ke `exam_sessions`. Menghitung seluruh query
     * akan gagal karena alasan yang salah (mis. `DB::listen` ikut menangkap
     * query `information_schema` saat `RefreshDatabase`).
     */
    public function test_daftar_ujian_tidak_menembak_satu_query_sesi_per_baris(): void
    {
        Exam::factory()->count(15)->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $count = 0;

        DB::listen(static function ($event) use (&$count): void {
            if (str_contains($event->sql, 'exam_sessions')) {
                $count++;
            }
        });

        $this->actingAs($this->guru)->get(route('exams.index'))->assertOk();

        // `withCount('sessions')` + `withExists('sessions')`: dua subselect
        // di SQL yang sama, nol query terpisah. Tanpa perbaikan ini nilainya
        // 15 (satu per baris).
        $this->assertLessThanOrEqual(
            2,
            $count,
            "Daftar ujian menembak {$count} query ke exam_sessions. "
            .'`ExamPolicy::delete()` kemungkinan kembali memakai relasi '
            .'`sessions()` alih-alih `Exam::hasSessions()`.'
        );
    }

    /**
     * `Exam::hasSessions()` harusnya memakai atribut `has_sessions` kalau
     * ada, dan jatuh ke query kalau tidak. Jalur kedua dipakai halaman form
     * ujian yang memeriksa satu model saja.
     */
    public function test_has_sessions_menghormati_atribut_dan_jalur_query(): void
    {
        $tanpaSesi = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        $denganSesi = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);

        ExamSession::query()->create([
            'exam_id' => $denganSesi->id,
            'user_id' => User::factory()->siswa()->create()->id,
            'status' => SessionStatus::Ongoing,
            'start_time' => now(),
            'deadline' => now()->addHour(),
        ]);

        // Jalur atribut: diisi seperti hasil `withExists()`. `setAttribute()`
        // dipakai, bukan mass assignment, karena `has_sessions` tidak ada di
        // `$fillable` — dan memang seharusnya tidak, itu bukan kolom tabel.
        $count = 0;
        DB::listen(static function ($event) use (&$count): void {
            if (str_contains($event->sql, 'exam_sessions')) {
                $count++;
            }
        });

        $pakaiAtributFalse = new Exam;
        $pakaiAtributFalse->setAttribute('has_sessions', 0);
        $this->assertFalse($pakaiAtributFalse->hasSessions());

        $pakaiAtributTrue = new Exam;
        $pakaiAtributTrue->setAttribute('has_sessions', 1);
        $this->assertTrue($pakaiAtributTrue->hasSessions());

        $this->assertSame(
            0,
            $count,
            'Jalur atribut `has_sessions` harus menjawab tanpa query sama sekali.'
        );

        // Jalur query: atribut tidak ada sama sekali.
        $this->assertFalse($tanpaSesi->hasSessions());
        $this->assertTrue($denganSesi->hasSessions());
    }

    /**
     * REGRESI (Ronde A, item A4).
     *
     * Opsi filter "Draft" pernah ada di daftar ujian, padahal
     * `ExamStatus::fromSchedule()` tidak pernah mengembalikan draft dan
     * tidak ada alur yang mengesetnya — jadi filter itu selalu mengembalikan
     * 0 baris._UI menawarkan sesuatu yang mustahil terjadi_, dan itu lebih
     * buruk daripada tidak menawarkan apa-apa.
     *
     * Case enum `Draft` juga dihapus, jadi `?status=draft` kini jatuh ke
     * `default => $query` (tidak difilter) alih-alih-error.
     */
    public function test_daftar_ujian_tidak_menawarkan_status_yang_mustahil_terjadi(): void
    {
        Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'UJIAN-TETAP-TAMPIL',
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'status' => ExamStatus::Ongoing,
        ]);

        $response = $this->actingAs($this->guru)->get(route('exams.index'));

        $response->assertOk()
            // Opsi "Draft" tidak boleh lagi dirender.
            ->assertDontSee('value="draft"', false)
            // Teks "Draft" tidak boleh muncul di tabel atau badge.
            ->assertDontSee('>Draft<', false);

        // `?status=draft` yang diketik manual tidak boleh error, dan tidak
        // boleh menyaring apa pun (tidak ada status itu).
        $this->actingAs($this->guru)
            ->get(route('exams.index', ['status' => 'draft']))
            ->assertOk()
            ->assertSee('UJIAN-TETAP-TAMPIL');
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

    /**
     * REGRESI — `config('app.timezone')` dulu ditulis hardcode `'UTC'`,
     * sehingga `APP_TIMEZONE` di `.env` tidak pernah dibaca. Akibatnya
     * `now()` berada 7 jam di belakang jam dinding yang diketik guru dari
     * `<input type="datetime-local">`: jendela "1 jam ke depan" terbaca
     * masih 7 jam di depan, ujian tetap "Terjadwal", dan
     * `ExamPolicy::join()` menolak siswa.
     *
     * `phpunit.xml` tidak menimpa `APP_TIMEZONE`, jadi nilai di sini sama
     * dengan yang dipakai aplikasi sungguhan -- assertion ini gagal kalau
     * config di-hardcode lagi.
     */
    public function test_zona_waktu_aplikasi_mengikuti_env_bukan_hardcode(): void
    {
        $this->assertSame(
            env('APP_TIMEZONE') ?: 'UTC',
            config('app.timezone'),
            'config/app.php harus memakai env("APP_TIMEZONE") supaya jam dinding guru dan now() satu zona.',
        );

        // Setiap jam dinding satu-menit dari "sekarang" harus dibaca sebagai
        // waktu yang NYATA di masa depan -- bukan 7 jam (atau +/- offset lain).
        $typed = now()->addHour()->format('Y-m-d\TH:i');

        $this->assertTrue(
            Carbon::parse($typed)->greaterThan(now()->addMinutes(55)),
            'String jam dinding dari datetime-local dihitung di zona yang berbeda dari now().',
        );
    }

    /**
     * REGRESI — nilai yang diketik guru harus persis yang tampil kembali.
     *
     * `<input type="datetime-local">` mengirim string jam dinding tanpa zona
     * (`2026-10-02T17:00`), lalu `Carbon::parse()` membacanya sebagai
     * `config('app.timezone')`. Kalau zona baca dan zona tampil berbeda, guru
     * melihat jam yang bukan miliknya di form edit.
     */
    public function test_jam_dinding_yang_diketik_guru_konsisten_setelah_disimpan(): void
    {
        $soals = $this->soalMtk(1);

        // Persis format yang dikirim datetime-local. Input itu hanya punya
        // presisi MENIT, jadi "sekarang" dipotong ke menit berjalan --
        // `subMinute()` dipakai supaya jendela benar-benar sudah terbuka
        // begitu disimpan (dan agar test tidak bergantung pada detik ke-0).
        $start = now()->subMinute()->format('Y-m-d\TH:i');
        $end = now()->addHour()->format('Y-m-d\TH:i');

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload(
                $soals->pluck('id')->all(),
                ['start_time' => $start, 'end_time' => $end, 'duration_minutes' => 60],
            ))
            ->assertRedirect(route('exams.index'))
            ->assertSessionHasNoErrors();

        $exam = Exam::query()->firstOrFail();

        $this->assertSame($start, $exam->start_time->format('Y-m-d\TH:i'));
        $this->assertSame($end, $exam->end_time->format('Y-m-d\TH:i'));

        // Jendela "sekarang" sampai 1 jam lagi harus langsung ongoing.
        $this->assertSame(ExamStatus::Ongoing, $exam->effectiveStatus());
        $this->assertTrue($exam->isOpenForStudent());
    }

    public function test_form_jadwal_menuliskan_zona_waktu_yang_dipakai(): void
    {
        $soals = $this->soalMtk(1);

        $expected = sprintf(
            'Semua waktu memakai zona %s (%s, UTC%s).',
            config('app.timezone'),
            now()->format('T'),
            ((int) now()->offsetHours >= 0 ? '+' : '-').abs((int) now()->offsetHours),
        );

        $this->actingAs($this->guru)
            ->get(route('exams.create'))
            ->assertOk()
            ->assertSee($expected);

        // Cabang tampilan terkunci (ujian sudah punya sesi) juga wajib
        // menyebut zonanya -- kalau tidak, jam yang ditampilkan tanpa
        // keterangan akan ditafsirkan sebagai jam browser siswa.
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
        ]);
        $exam->questions()->sync([$soals[0]->id => ['position' => 1, 'points' => 10]]);
        ExamSession::factory()->create(['exam_id' => $exam->id, 'user_id' => $this->guru->id]);

        $this->actingAs($this->guru)
            ->get(route('exams.edit', $exam))
            ->assertOk()
            ->assertSee($expected);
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

    // -----------------------------------------------------------------
    // KKM (Fase 3B) — batas 0–100 danTERKUNCI setelah ada sesi siswa
    // -----------------------------------------------------------------

    public function test_kkm_kosong_disimpan_sebagai_null_bukan_nol(): void
    {
        $soal = $this->soalMtk(2)->pluck('id')->all();

        $response = $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($soal, ['passing_score' => '']));

        $response->assertSessionHasNoErrors();

        $exam = Exam::query()->latest('id')->firstOrFail();

        // 0% berarti "semua nilai lulus", sedangkan null berarti "belum ada
        // ambang". Menyamakan keduanya akan membuat guru tanpa KKM melihat
        // seluruh siswa berstatus Lulus.
        $this->assertNull($exam->passing_score);
    }

    public function test_kkm_hanya_menerima_angka_0_sampai_100(): void
    {
        $soal = $this->soalMtk(2)->pluck('id')->all();

        foreach ([-1, 101, 'abc'] as $nilai) {
            $this->actingAs($this->guru)
                ->post(route('exams.store'), $this->payload($soal, ['passing_score' => $nilai]))
                ->assertSessionHasErrors('passing_score');
        }

        $this->assertSame(0, Exam::query()->count());
    }

    public function test_kkm_bisa_diubah_sebelum_ujian_berjalan(): void
    {
        $soal = $this->soalMtk(2)->pluck('id')->all();

        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($soal, ['passing_score' => '70']))
            ->assertSessionHasNoErrors();

        $exam = Exam::query()->latest('id')->firstOrFail();
        $this->assertSame('70.00', $exam->passing_score);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload($soal, ['passing_score' => '85']))
            ->assertSessionHasNoErrors();

        $this->assertSame('85.00', $exam->refresh()->passing_score);
    }

    public function test_kkm_terkunci_setelah_ujian_punya_sesi(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'title' => 'Ujian Berjalan',
            'passing_score' => 70,
        ]);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        // Menaikkan KKM setelah nilai keluar akan mengubah Lulus menjadi
        // Remidial untuk siswa yang sudah mengikuti ujian.
        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload(
                $this->soalMtk(1)->pluck('id')->all(),
                ['passing_score' => '95'],
            ))
            ->assertSessionHasErrors('passing_score');

        $this->assertSame('70.00', $exam->refresh()->passing_score);
    }

    public function test_form_edit_ujian_berjalan_menampilkan_kkm_terkunci(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->mtk->id,
            'passing_score' => 70,
        ]);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->guru)
            ->get(route('exams.edit', $exam))
            ->assertOk()
            ->assertSee('KKM terkunci karena ujian sudah punya sesi siswa.')
            ->assertDontSee('name="passing_score"', false);
    }
}
