<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Support\ClassLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Penandaan kelas tujuan pada Ujian (PRD § 2D — pengelompokan berdasarkan
 * Kelas).
 *
 * Berbeda dari Bank Soal, di sini ada dua aturan tambahan yang diuji:
 *  - kelas ujian TIDAK diturunkan dari soal-soalnya, dan
 *  - kelas tujuan terkunci begitu ujian punya sesi siswa — menukarnya
 *    setelah itu akan membuat rekap nilai ujian itu menyesatkan.
 */
final class ExamClassTagTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create();
        $this->subject = Subject::factory()->create();
    }

    /**
     * @param  array<int, int>  $questionIds
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $questionIds, array $overrides = []): array
    {
        return array_merge([
            'title' => 'Ulangan Harian',
            'subject_id' => $this->subject->id,
            'duration_minutes' => 90,
            'start_time' => now()->addDay()->format('Y-m-d\TH:i'),
            'end_time' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'question_ids' => $questionIds,
        ], $overrides);
    }

    /**
     * @return array<int, int>
     */
    private function soal(int $count = 1): array
    {
        return Question::factory()->count($count)->create([
            'subject_id' => $this->subject->id,
            'created_by' => $this->guru->id,
        ])->pluck('id')->all();
    }

    /**
     * @return array<int, string>
     */
    private function labelUjian(Exam $exam): array
    {
        return $exam->classTags()->orderBy('class_name')->pluck('class_name')->all();
    }

    public function test_kelas_ujian_tersimpan_dan_ternormalisasi(): void
    {
        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($this->soal(), [
                'class_names' => ['x-a', 'X-A'],
                'new_classes' => 'xi ipa 1',
            ]))
            ->assertRedirect(route('exams.index'));

        $exam = Exam::query()->firstOrFail();

        $this->assertSame(['X-A', 'XI IPA 1'], $this->labelUjian($exam));
    }

    public function test_kelas_ujian_terpisah_dari_kelas_pada_soal(): void
    {
        $soalId = $this->soal()[0];
        Question::query()->findOrFail($soalId)->classTags()->create(['class_name' => 'X-A']);

        // Ujian untuk kelas X-B dari soal ber-tag X-A harus tetap bisa
        // disimpan: kelas tujuan adalah keputusan guru, bukan hasil turunan.
        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload([$soalId], [
                'class_names' => ['X-B'],
            ]))
            ->assertRedirect(route('exams.index'));

        $exam = Exam::query()->firstOrFail();

        $this->assertSame(['X-B'], $this->labelUjian($exam));
    }

    public function test_ujian_tanpa_kelas_berlaku_untuk_semua_kelas(): void
    {
        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($this->soal()))
            ->assertRedirect(route('exams.index'));

        $exam = Exam::query()->firstOrFail();

        $this->assertSame([], $this->labelUjian($exam));
    }

    public function test_filter_kelas_ujian_menyertakan_ujian_tanpa_tag(): void
    {
        $bertag = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'title' => 'UJIAN-KELAS-X-A',
        ]);
        $bertag->classTags()->create(['class_name' => 'X-A']);

        Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'title' => 'UJIAN-SEMUA-KELAS',
        ]);

        Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'title' => 'UJIAN-KELAS-LAIN',
        ])->classTags()->create(['class_name' => 'X-B']);

        // Tanpa tag = berlaku untuk semua kelas, jadi HARUS ikut muncul saat
        // guru menyaring kelas tertentu.
        $this->actingAs($this->guru)
            ->get(route('exams.index', ['class' => 'x-a']))
            ->assertOk()
            ->assertSee('UJIAN-KELAS-X-A')
            ->assertSee('UJIAN-SEMUA-KELAS')
            ->assertDontSee('UJIAN-KELAS-LAIN');
    }

    public function test_kelas_ujian_bisa_diubah_sebelum_ujian_berjalan(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $exam->classTags()->create(['class_name' => 'X-A']);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload($this->soal(), [
                'class_names' => ['X-B'],
            ]))
            ->assertRedirect(route('exams.index'));

        $this->assertSame(['X-B'], $this->labelUjian($exam));
    }

    public function test_kelas_ujian_yang_dibuang_guru_hilang(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $exam->classTags()->create(['class_name' => 'X-A']);
        $exam->classTags()->create(['class_name' => 'X-B']);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload($this->soal(), [
                'class_names' => ['X-B'],
            ]));

        $this->assertSame(['X-B'], $this->labelUjian($exam));
    }

    public function test_kelas_ujian_terkunci_setelah_ujian_punya_sesi(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'title' => 'Ujian Berjalan',
        ]);
        $exam->classTags()->create(['class_name' => 'X-A']);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), $this->payload($this->soal(), [
                'class_names' => ['X-B'],
            ]))
            ->assertSessionHasErrors('class_names');

        $this->assertSame(['X-A'], $this->labelUjian($exam));
    }

    public function test_kelas_ujian_yang_sama_tidak_ditolak_walau_ujian_sudah_berjalan(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'title' => 'Ujian Berjalan',
        ]);
        $exam->classTags()->create(['class_name' => 'X-A']);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        // Form terkunci hanya menampilkan badge (tidak mengirim input), jadi
        // request biasa tidak mengirim field kelas sama sekali. Kalau lock
        // dibandingkan hanya dengan "ada tidaknya field terkunci terkirim",
        // perubahan judul yang biasa tidak akan pernah bisa disimpan.
        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), [
                'title' => 'Judul Baru Saja',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Judul Baru Saja', $exam->refresh()->title);
        $this->assertSame(['X-A'], $this->labelUjian($exam));
    }

    public function test_kelas_ujian_yang_sama_dikirim_ulang_tidak_ditolak(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $exam->classTags()->create(['class_name' => 'X-A']);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        // Nilai yang sama persis = bukan perubahan, jadi tidak boleh gagal.
        $this->actingAs($this->guru)
            ->put(route('exams.update', $exam), [
                'title' => 'Judul Baru Saja',
                'class_names' => ['X-A'],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_form_edit_ujian_berjalan_menampilkan_kelas_terkunci_tanpa_input(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        // Label unik supaya assertion tidak bisa lolos karena label yang sama
        // muncul di tempat lain pada halaman (mis. opsi filter).
        $exam->classTags()->create(['class_name' => 'X-Z9']);

        ExamSession::factory()->create(['exam_id' => $exam->id]);

        $this->actingAs($this->guru)
            ->get(route('exams.edit', $exam))
            ->assertOk()
            // Label tetap terbaca sebagai badge supaya guru tahu ujian ini
            // sebenarnya diarahkan ke kelas mana.
            ->assertSee('X-Z9')
            ->assertSee('Kelas tujuan terkunci karena ujian sudah berjalan.')
            // Tanpa `name`, badge read-only tidak ikut ter-submit.
            ->assertDontSee('name="class_names[]"', false)
            ->assertDontSee('name="new_classes"', false);
    }

    public function test_form_ujian_menampilkan_kelas_yang_tersimpan(): void
    {
        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $exam->classTags()->create(['class_name' => 'X-A']);

        $this->actingAs($this->guru)
            ->get(route('exams.edit', $exam))
            ->assertOk()
            ->assertSee('value="X-A"', false)
            ->assertSee('name="class_names[]"', false);
    }

    public function test_daftar_ujian_tidak_melakukan_query_kelas_per_baris(): void
    {
        $ujians = Exam::factory()->count(15)->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        foreach ($ujians as $exam) {
            $exam->classTags()->create(['class_name' => 'X-A']);
        }

        $count = 0;

        DB::listen(static function ($event) use (&$count): void {
            if (str_contains($event->sql, 'exam_classes')) {
                $count += 1;
            }
        });

        $this->actingAs($this->guru)->get(route('exams.index'))->assertOk();

        // Hanya yang dihitung adalah query ke pivot kelas: 1 untuk eager load
        // badge + 1 untuk daftar label yang sudah dikenal. Tanpa
        // `with('classTags')` angka ini jadi 16 (satu per baris).
        $this->assertLessThanOrEqual(
            2,
            $count,
            'Badge kelas pada daftar ujian belum eager-load: satu query per baris.',
        );
    }

    public function test_daftar_ujian_siswa_tidak_melakukan_query_kelas_per_baris(): void
    {
        /*
         * `scopeForStudent()` menyaring lewat subquery EXISTS/NOT EXISTS,
         * jadi penyaringan kelas tidak menambah query sama sekali. Yang diuji
         * di sini adalah bentuk besarnya: kalau suatu saat view mulai
         * memanggil `isForStudent()` per baris, angka ini naik satu per
         * ujian tanpa ada yang terlihat salah di layar.
         */
        foreach (Exam::factory()->count(12)->ongoing()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]) as $exam) {
            $exam->classTags()->create(['class_name' => 'X']);
        }

        $count = 0;

        DB::listen(static function ($event) use (&$count): void {
            if (str_contains($event->sql, 'exam_classes')) {
                $count += 1;
            }
        });

        $this->actingAs(User::factory()->siswa('X')->create())
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Ulangan Harian');

        /*
         * Yang dihitung adalah query yang SQL-nya menyentuh `exam_classes`.
         *
         * Batasnya 1, bukan 0: query utama daftar siswa sudah memuat
         * `exam_classes` di dalam subquery EXISTS/NOT EXISTS hasil
         * `scopeForStudent()`, jadi teks SQL-nya mengandung string itu
         * meskipun tidak ada query tambahan yang dikirim ke database.
         *
         * Yang diuji sebenarnya adalah sifatnya TIDAK IKUT NAIK: kalau view
         * suatu saat memanggil `isForStudent()` per baris, angka ini jadi
         * 13 (satu per ujian) tanpa ada yang terlihat salah di layar.
         */
        $this->assertLessThanOrEqual(
            1,
            $count,
            'Penyaringan kelas di daftar siswa menjalankan query terpisah per baris.',
        );
    }

    public function test_pemilih_soal_menampilkan_kelas_dan_filter_kelas(): void
    {
        $soalId = $this->soal()[0];
        Question::query()->findOrFail($soalId)->classTags()->create(['class_name' => 'X-A']);

        User::factory()->siswa()->create(['class_name' => 'X-B']);

        $response = $this->actingAs($this->guru)->get(route('exams.create'));

        $response->assertOk()
            // Baris soal membawa label kelas untuk filter sisi klien.
            ->assertSee('data-classes="X-A"', false)
            // Select filter kelas muncul kalau ada label yang sudah dikenal.
            ->assertSee('data-question-class-filter', false)
            ->assertSee('value="X-B"', false);
    }

    public function test_kelas_otomatis_muncul_sebagai_checkbox_setelah_diguru_mengetik(): void
    {
        User::factory()->siswa()->create(['class_name' => 'X-B']);

        $exam = Exam::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $exam->classTags()->create(['class_name' => 'XI IPA 1']);

        // Tidak ada tabel master kelas: label yang sekali dipakai guru langsung
        // tersedia sebagai checkbox di form berikutnya.
        $this->actingAs($this->guru)
            ->get(route('exams.create'))
            ->assertOk()
            ->assertSee('value="X-B"', false)
            ->assertSee('value="XI IPA 1"', false);
    }

    public function test_validasi_menolak_label_kelas_terlalu_panjang(): void
    {
        $this->actingAs($this->guru)
            ->post(route('exams.store'), $this->payload($this->soal(), [
                'class_names' => [str_repeat('X', ClassLabel::MAX_LENGTH + 1)],
            ]))
            ->assertSessionHasErrors('class_names.0');
    }

    /* ---------------------------------------------------------------- */
    /* Penargetan kelas untuk siswa (perbaikan 2026-10-06) */
    /* */
    /* Semua test di bawah EXISTS karena penandaan kelas di 2D sengaja */
    /* hanya jadi metadata sisi guru: `scopeOpenForStudent()` menyaring */
    /* jadwal saja, jadi ujian bertag XI-A tetap tampil untuk kelas X. */
    /* ---------------------------------------------------------------- */

    public function test_ujian_kelas_lain_tidak_muncul_di_daftar_siswa(): void
    {
        $untukXiA = $this->ujianAktif(['title' => 'Ulangan XI-A']);
        $untukXiA->classTags()->create(['class_name' => 'XI-A']);

        $response = $this->actingAs(User::factory()->siswa('X')->create())
            ->get(route('student.exams'));

        $response->assertOk()->assertDontSee('Ulangan XI-A');
    }

    public function test_ujian_berlaku_untuk_kedua_kelas_tampil_di_keduanya(): void
    {
        $exam = $this->ujianAktif(['title' => 'Ulangan Gabungan']);
        $exam->classTags()->create(['class_name' => 'X']);
        $exam->classTags()->create(['class_name' => 'XI-A']);

        $this->actingAs(User::factory()->siswa('X')->create())
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Ulangan Gabungan');

        $this->actingAs(User::factory()->siswa('XI-A')->create())
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Ulangan Gabungan');
    }

    public function test_ujian_tanpa_penandaan_kelas_tetap_muncul_untuk_semua_kelas(): void
    {
        // Keputusan 2D № 4: nol tag = berlaku untuk semua kelas. Uji ini
        // menjaga keputusan itu tetap hidup setelah penyaringan kelas masuk.
        $exam = $this->ujianAktif(['title' => 'Ulangan Umum']);

        $this->assertSame([], $this->labelUjian($exam));

        $this->actingAs(User::factory()->siswa('X')->create())
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Ulangan Umum');
    }

    public function test_siswa_tanpa_kelas_tidak_pernah_dikunci_dari_ujian_bertag(): void
    {
        // Pengaman hanya boleh terasa satu arah: menyaring terlalu banyak.
        // Siswa tanpa kelas yang tercatat tetap melihat semuanya.
        $exam = $this->ujianAktif(['title' => 'Ulangan XI-A']);
        $exam->classTags()->create(['class_name' => 'XI-A']);

        $tanpaKelas = User::factory()->siswa()->create(['class_name' => null]);

        $this->actingAs($tanpaKelas)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Ulangan XI-A');
    }

    public function test_token_ujian_kelas_lain_ditolak_dan_tidak_membuat_sesi(): void
    {
        $exam = $this->ujianAktif(['token' => 'DEMO01']);
        $exam->classTags()->create(['class_name' => 'XI-A']);

        // Balasannya sama persis dengan "token tidak ada". Kalau dibedakan,
        // token yang bisa dipindai terlihat dari perbedaan balasannya —
        // dan siswa kelas lain bisa memeriksa satu per satu.
        $this->actingAs(User::factory()->siswa('X')->create())
            ->from(route('student.exams'))
            ->post(route('student.exams.start'), ['token' => 'DEMO01'])
            ->assertRedirect(route('student.exams'))
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('exam_sessions', 0);
    }

    public function test_token_ujian_kelas_siswa_diterima(): void
    {
        // Pasangan wajib dari test di atas. Tanpa ini, perbaikan bisa
        // "berhasil" dengan mematikan seluruh pintu masuk ujian.
        $exam = $this->ujianAktif(['token' => 'DEMO01']);
        $exam->classTags()->create(['class_name' => 'XI-A']);

        $siswa = User::factory()->siswa('XI-A')->create();

        $this->actingAs($siswa)
            ->post(route('student.exams.start'), ['token' => 'DEMO01']);

        $this->assertDatabaseHas('exam_sessions', [
            'exam_id' => $exam->id,
            'user_id' => $siswa->id,
        ]);
    }

    public function test_daftar_dan_gerbang_token_pakai_aturan_kelas_yang_sama(): void
    {
        /*
         * Kontrak yang harus selalu berlaku: apa pun yang TIDAK tampil di
         * daftar siswa, tokennya juga harus ditolak. Kalau tidak, daftar
         * bukan lagi jujur soal apa yang bisa dibuka — dan perbaikan ini
         * hanya bersifat kosmetik.
         *
         * Dibaca langsung dari policy, bukan lewat HTTP, supaya test ini
         * menguji aturan yang sama persis dengan yang dipakai produksi.
         */
        $exam = $this->ujianAktif(['title' => 'Ulangan XI-A']);
        $exam->classTags()->create(['class_name' => 'XI-A']);

        $siswaX = User::factory()->siswa('X')->create();
        $terlihat = Exam::query()
            ->openForStudent()
            ->forStudent($siswaX)
            ->pluck('id')
            ->all();

        $this->assertNotContains($exam->id, $terlihat, 'Ujian kelas lain masih tampil di daftar.');
        $this->assertFalse(
            Gate::forUser($siswaX)->allows('join', $exam),
            'Token ujian kelas lain harus ditolak di gerbang masuk.',
        );
    }

    public function test_kartu_ujian_tersedia_di_dasbor_sudah_difilter_kelas(): void
    {
        /*
         * Dasbor tidak menampilkan judul ujian — hanya ANGKA "Ujian
         * Tersedia". Jadi yang diuji adalah angkanya, bukan isi daftarnya.
         *
         * Dua ujian terbuka: satu untuk XI-A, satu tanpa penandaan (= semua
         * kelas). Siswa kelas X berhak melihat tepat satu.
         */
        $untukXiA = $this->ujianAktif(['title' => 'Ulangan XI-A']);
        $untukXiA->classTags()->create(['class_name' => 'XI-A']);
        $umum = $this->ujianAktif(['title' => 'Ulangan Umum']);

        $this->assertSame([], $this->labelUjian($umum), 'Ujian kedua seharusnya tanpa penandaan kelas.');

        $siswa = User::factory()->siswa('X')->create();

        $response = $this->actingAs($siswa)->get(route('student.dashboard'));

        $response->assertOk()->assertSee('data-stat-label="Ujian Tersedia"', false);

        $this->assertMatchesRegularExpression(
            '/data-stat-label="Ujian Tersedia".*?data-stat-value>\s*1\s*</s',
            (string) $response->getContent(),
            'Kartu "Ujian Tersedia" masih menghitung ujian kelas lain.',
        );

        // Angka dasbor harus sama dengan yang benar-benar bisa dibuka. Kalau
        // tidak, siswa melihat "2 Ujian Tersedia" lalu hanya menemukan 1.
        $this->assertSame(
            1,
            Exam::query()->openForStudent()->forStudent($siswa)->count(),
        );
    }

    /**
     * Satu ujian yang jadwalnya sedang terbuka, dengan token, judul, dan mapel
     * yang bisa dikendalikan per test.
     *
     * Sengaja `count(1)`: test ini menyetel `title`/`token` sendiri, dan
     * membuat lebih dari satu baris akan melanggar unique `exams.token` serta
     * menyisakan satu ujian liar yang ikut terhitung di daftar.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function ujianAktif(array $overrides = []): Exam
    {
        return Exam::factory()
            ->ongoing()
            ->create(array_merge([
                'created_by' => $this->guru->id,
                'subject_id' => $this->subject->id,
            ], $overrides));
    }
}
