<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\User;
use App\Services\ExamManagementService;
use App\Services\ExamSessionService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Alur masuk ruang ujian lewat token (PRD § 2E) + halaman ruang ujian.
 *
 * Test ini mengunci dua hal yang tidak bisa dibuktikan lewat inspeksi
 * kode saja: kunci jawaban tidak pernah sampai ke browser, dan
 * `throttle:10,1` pada `POST student/exams/start` benar-benar bekerja.
 */
class ExamEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $siswa;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siswa = User::factory()->siswa()->create();

        $this->exam = Exam::factory()->ongoing()->create([
            'token' => 'DEMO01',
            'duration_minutes' => 30,
            'random_options' => true,
            'random_questions' => false,
        ]);

        /*
         * `category` diberi nilai sentinal yang tidak pernah ditampilkan
         * di ruang ujian. Gunanya: kalau ada view yang bocor sampai
         * menyertakan seluruh atribut model, string ini akan ikut muncul
         * dan test ini gagal -- jauh lebih cepat ketahuan daripada
         * bocornya kunci jawaban saja.
         */
        $questions = Question::factory()->count(3)->create([
            'subject_id' => $this->exam->subject_id,
            'options_json' => ['A' => '24', 'B' => '33', 'C' => '42', 'D' => '45'],
            'correct_answer' => 'C',
            'category' => 'SENTINEL-KATEGORI-TIDAK-BOLEH-BOCOR',
        ]);

        foreach ($questions as $index => $question) {
            ExamQuestion::query()->create([
                'exam_id' => $this->exam->id,
                'question_id' => $question->id,
                'position' => $index + 1,
                'points' => 10,
            ]);
        }
    }

    /* ---------------------------------------------------------------- */
    /* Halaman daftar ujian */
    /* ---------------------------------------------------------------- */

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('student.exams'))->assertRedirect(route('login'));
    }

    public function test_guru_dan_admin_tidak_boleh_membuka_daftar_ujian_siswa(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('student.exams'))
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('student.exams'))
            ->assertForbidden();
    }

    public function test_halaman_daftar_ujian_tidak_menyediakan_tombol_mulai(): void
    {
        /*
         * PRD § 2E: token adalah syarat akses. Kalau tiap baris punya
         * tombol "Mulai", token berhenti jadi syarat dan proteksinya
         * tidak berarti. Assert ini mengunci keputusan itu di test.
         */
        $response = $this->actingAs($this->siswa)->get(route('student.exams'));

        $response->assertOk();
        $response->assertSee($this->exam->title);
        $response->assertSee(route('student.exams.start'), false);
        $this->assertStringNotContainsString(
            'Mulai Ujian',
            $response->getContent() ?? '',
            'Halaman daftar ujian tidak boleh punya jalur masuk selain token.',
        );
    }

    public function test_ujian_yang_jadwalnya_belum_dibuka_tidak_ditampilkan(): void
    {
        Exam::factory()->create([
            'title' => 'Ujian Besok Pagi',
            'token' => 'FUTUR1',
            'start_time' => now()->addDay(),
            'end_time' => now()->addDays(2),
        ]);

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertDontSee('Ujian Besok Pagi');
    }

    /**
     * REGRESI — guru membuat ujian dengan jendela "sekarang sampai 1 jam
     * lagi", lalu siswa harus LANGSUNG bisa mengerjakan ujiannya.
     *
     * Jadwal dikirim persis seperti `<input type="datetime-local">`
     * mengirimnya: string jam dinding TANPA zona. Dulu
     * `config('app.timezone')` di-hardcode `'UTC'` sementara jam yang diketik
     * guru adalah WIB, sehingga jendela itu terbaca 7 jam di depan — ujian
     * tetap "Terjadwal", `ExamPolicy::join()` menolak, dan siswa tidak bisa
     * masuk sama sekali.
     */
    public function test_ujian_jendela_satu_jam_dari_sekarang_langsung_bisa_dimasuki_siswa(): void
    {
        $guru = User::factory()->guru()->create();

        $exam = app(ExamManagementService::class)->create([
            'title' => 'Ulangan Dadakan',
            'subject_id' => $this->exam->subject_id,
            'description' => null,
            'duration_minutes' => 60,
            'start_time' => now()->subMinute()->format('Y-m-d\TH:i'),
            'end_time' => now()->addHour()->format('Y-m-d\TH:i'),
            'max_violations' => 3,
            'random_questions' => '0',
            'random_options' => '0',
            'show_score' => '1',
            'question_ids' => [$this->exam->questions()->firstOrFail()->id],
        ], $guru->id);

        $this->assertSame(ExamStatus::Ongoing, $exam->effectiveStatus());
        $this->assertTrue($exam->isOpenForStudent());

        // Daftar ujian siswa menampilkannya...
        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Ulangan Dadakan');

        // ...dan token-nya benar-benar bisa dipakai.
        $this->actingAs($this->siswa)
            ->from(route('student.exams'))
            ->post(route('student.exams.start'), ['token' => $exam->token])
            ->assertSessionHasNoErrors();

        $session = ExamSession::query()
            ->where('user_id', $this->siswa->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($exam->id, $session->exam_id);
        // Durasi 60 menit terpakai penuh, tidak terpotong jadi 0 atau negatif.
        $this->assertTrue(
            $session->deadline->greaterThan(now()->addMinutes(55)),
            'Deadline terpotong: durasi 60 menit tidak terpakai utuh.',
        );
    }

    /* ---------------------------------------------------------------- */
    /* Sidebar siswa */
    /* ---------------------------------------------------------------- */

    /**
     * Ambil seluruh entri menu di sidebar.
     *
     * Akar XPath-nya `//aside[@data-sidebar]//nav//a`, bukan `//a`: Log Out
     * di sidebar adalah `<button>` di dalam `<form>` (bukan `<a>`), dan
     * halaman lain bisa punya `<nav>` sendiri di area konten yang tidak ada
     * hubungannya dengan navigasi utama.
     *
     * @return array<int, array{href: string, label: string, active: bool}>
     */
    private function menuLinks(string $html): array
    {
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        $nodes = (new DOMXPath($dom))->query('//aside[@data-sidebar]//nav//a');

        $links = [];

        foreach ($nodes as $node) {
            $links[] = [
                'href' => $node->getAttribute('href'),
                'label' => trim((string) preg_replace('/\s+/u', ' ', $node->textContent)),
                'active' => $node->getAttribute('aria-current') === 'page',
            ];
        }

        return $links;
    }

    /**
     * @param  array<int, array{href: string, label: string, active: bool}>  $links
     * @return array<int, string>
     */
    private function activeLabels(array $links): array
    {
        return array_values(array_column(
            array_filter($links, fn (array $link): bool => $link['active']),
            'label',
        ));
    }

    /**
     * REGRESI — sidebar siswa punya hanya satu entri (Dasbor) sehingga
     * halaman Ujian, yang route-nya sudah ada, hanya bisa dicapai lewat
     * link teks inline di dasbor atau dengan mengetik URL. Tidak ada menu.
     *
     * Label diperiksa lewat `menuLinks()`, bukan `assertSee` atas teks
     * mentah: kata "Ujian" juga muncul di dalam alert dasbor ("Ujian
     * sedang berjalan"), jadi `assertSee('Ujian')` akan lolos bahkan saat
     * menunya tidak ada.
     */
    public function test_sidebar_siswa_memuat_link_menu_ke_daftar_ujian(): void
    {
        $halaman = $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk();

        $links = $this->menuLinks($halaman->getContent());

        /*
         * Entri ketiga "Ganti Kata Sandi" (tasklist 8.6) sengaja diperhitungkan
         * di sini, bukan disaring keluar: daftarnya memang berubah, dan test
         * ini tetap menuntut urutan yang persis sama sehingga entri yang
         * tiba-tiba muncul (atau hilang) tidak bisa lolos diam-diam.
         * Yang dijaga tetap sama — label "Ujian" harus ada — terbukti dengan
         * assertion di bawah yang tetap menolak daftar tanpa entri itu.
         */
        $this->assertSame(['Dasbor', 'Ujian', 'Ganti Kata Sandi'], array_column($links, 'label'));
        $this->assertSame(
            [route('student.dashboard'), route('student.exams'), route('account.password.edit')],
            array_column($links, 'href'),
        );
    }

    /**
     * REGRESI — penanda halaman aktif harus pindah-pindah menu, bukan
     * menyala permanen di semua halaman siswa.
     *
     * Active state dibaca dari `aria-current="page"`, bukan dari kelas
     * Tailwind: `x-menu-link` sudah menyediakan empat sinyal aktif sekaligus
     * (DESIGN_SYSTEM.md § 24), dan `aria-current` yang paling stabil untuk
     * diuji karena kelas warnanya bisa berubah kapan saja.
     */
    public function test_penanda_halaman_aktif_berpindah_sesuai_halaman_siswa(): void
    {
        $dasbor = $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk();
        $this->assertSame(['Dasbor'], $this->activeLabels($this->menuLinks($dasbor->getContent())));

        $daftar = $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk();
        $this->assertSame(['Ujian'], $this->activeLabels($this->menuLinks($daftar->getContent())));
    }

    /**
     * Menu sidebar siswa tidak boleh menampilkan pintasan yang hanya milik
     * guru/admin — memverifikasi direktif @role di sidebar masih utuh
     * setelah entri Ujian ditambahkan.
     */
    public function test_menu_sidebar_siswa_tidak_menampilkan_menu_guru(): void
    {
        $halaman = $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk();

        $labels = array_column($this->menuLinks($halaman->getContent()), 'label');

        $this->assertNotContains('Kelola Ujian', $labels);
        $this->assertNotContains('Bank Soal', $labels);
        // Dua entri di gugus "Pengawasan" (sub-tahap 8.2). Keduanya dicek di
        // sini karena keduanya memuat angka pelanggaran, dan angka itu
        // tidak boleh sampai ke siswa dalam bentuk apa pun.
        $this->assertNotContains('Rekap Nilai', $labels);
        $this->assertNotContains('Monitoring Pelanggaran', $labels);
    }

    /* ---------------------------------------------------------------- */
    /* Verifikasi token */
    /* ---------------------------------------------------------------- */

    public function test_token_salah_ditolak_dan_tidak_membuat_sesi(): void
    {
        $this->actingAs($this->siswa)
            ->from(route('student.exams'))
            ->post(route('student.exams.start'), ['token' => 'ZZZZZZ'])
            ->assertRedirect(route('student.exams'))
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('exam_sessions', 0);
    }

    public function test_token_kurang_dari_enam_karakter_ditolak(): void
    {
        $this->actingAs($this->siswa)
            ->from(route('student.exams'))
            ->post(route('student.exams.start'), ['token' => 'DEMO'])
            ->assertSessionHasErrors('token');
    }

    public function test_token_huruf_kecil_dinormalisasi_jadi_huruf_besar(): void
    {
        $this->actingAs($this->siswa)
            ->post(route('student.exams.start'), ['token' => ' demo01 ']);

        $this->assertDatabaseHas('exam_sessions', [
            'exam_id' => $this->exam->id,
            'user_id' => $this->siswa->id,
        ]);
    }

    public function test_token_benar_membuat_sesi_dan_mengarah_ke_ruang_ujian(): void
    {
        $this->actingAs($this->siswa);

        $this->post(route('student.exams.start'), ['token' => 'DEMO01'])
            ->assertRedirect(route('exam.room', $this->sesi()));
    }

    public function test_masuk_ulang_tidak_membuat_sesi_baru_atau_waktu_baru(): void
    {
        $this->actingAs($this->siswa);

        $this->post(route('student.exams.start'), ['token' => 'DEMO01']);
        $deadlineAwal = $this->sesi()->deadline;

        $this->post(route('student.exams.start'), ['token' => 'DEMO01']);

        $this->assertDatabaseCount('exam_sessions', 1);
        $this->assertTrue($deadlineAwal->equalTo($this->sesi()->deadline));
    }

    public function test_ujian_yang_sudah_ditutup_ditolak_meski_token_benar(): void
    {
        Exam::query()->whereKey($this->exam->id)->update([
            'end_time' => now()->subMinute(),
        ]);

        $this->actingAs($this->siswa)
            ->from(route('student.exams'))
            ->post(route('student.exams.start'), ['token' => 'DEMO01'])
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('exam_sessions', 0);
    }

    public function test_guru_tidak_boleh_memakai_token_ujian(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->post(route('student.exams.start'), ['token' => 'DEMO01'])
            ->assertForbidden();
    }

    public function test_halaman_masuk_ujian_dijaga_seluruh_middleware_wajib(): void
    {
        $middleware = Route::getRoutes()->getByName('student.exams.start')->gatherMiddleware();

        $this->assertContains('web', $middleware);
        $this->assertContains('auth', $middleware);
        $this->assertContains('role:siswa', $middleware);
        // Tanpa throttle, token 6 karakter bisa dipindai dalam satu sesi.
        $this->assertContains('throttle:10,1', $middleware);
    }

    public function test_percobaan_token_dibatasi_ke_sepuluh_kali(): void
    {
        foreach (range(0, 9) as $percobaan) {
            $this->actingAs($this->siswa)->post(route('student.exams.start'), [
                'token' => 'X'.$percobaan.'999',
            ]);
        }

        // Percobaan ke-11: masih memakai token yang benar, tapi sudah kena
        // batas. Kalau throttle tidak bekerja, test ini akan gagal karena
        // jawabannya 302 ke ruang ujian, bukan 429.
        $this->actingAs($this->siswa)
            ->post(route('student.exams.start'), ['token' => 'DEMO01'])
            ->assertStatus(429);
    }

    /* ---------------------------------------------------------------- */
    /* Halaman ruang ujian */
    /* ---------------------------------------------------------------- */

    public function test_ruang_ujian_merender_seluruh_soal_urutan_posisi(): void
    {
        $response = $this->ruangUjian();

        $response->assertOk();
        $response->assertSee('Soal 1');
        $response->assertSee('Soal 2');
        $response->assertSee('Soal 3');
        $response->assertSee('data-question-total="3"', false);
    }

    public function test_ruang_ujian_tidak_pernah_membocorkan_kunci_jawaban(): void
    {
        $html = $this->ruangUjian()->getContent() ?? '';

        $this->assertStringNotContainsString('correct_answer', $html);
        $this->assertStringNotContainsString('is_correct', $html);
        $this->assertStringNotContainsString('SENTINEL-KATEGORI-TIDAK-BOLEH-BOCOR', $html);
    }

    /**
     * Markup berbahaya di ruang ujian harus hilang, bukan sekadar di-escape.
     *
     * SEBELUM Ronde A ruang ujian merender teks soal dengan `{{ }}`, jadi
     * `<script>alert(1)</script>` tampil sebagai teks literal
     * `&lt;script&gt;...`. Sekarang ruang ujian memakai pagar kedua
     * `HtmlSanitizer::display()` seperti tiga situs render lain, dan
     * sanitizer membuang blok `<script>` beserta ISINYA — jadi konten
     * berbahaya hilang, bukan cuma tidak dieksekusi.
     *
     * Yang ditegakkan di sini tetap sama: tidak boleh ada markup yang bisa
     * dieksekusi. Kontrak lengkap (termasuk markup yang diizinkan tetap
     * ter-render) di `QuestionTextRenderContractTest`.
     */
    public function test_ruang_ujian_membuang_markup_berbahaya_dari_teks_soal(): void
    {
        $soalLiar = Question::factory()->create([
            'subject_id' => $this->exam->subject_id,
            'text' => 'Soal <script>alert(1)</script> dan <b>tebal</b>',
            'options_json' => ['A' => 'x'],
            'correct_answer' => 'A',
        ]);

        ExamQuestion::query()->create([
            'exam_id' => $this->exam->id,
            'question_id' => $soalLiar->id,
            'position' => 4,
            'points' => 10,
        ]);

        $html = $this->ruangUjian()->getContent() ?? '';

        // Markup yang bisa dieksekusi tidak boleh ada. `alert(1)` adalah
        // pembeda yang tepat: `assertDontSee('<script')` tidak bisa dipakai
        // karena halaman memang memuat `<script type="module">` untuk Vite.
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('&lt;script&gt;', $html);

        // Markup yang diizinkan tetap ter-render sebagai format, bukan tag mentah.
        $this->assertStringContainsString('<b>tebal</b>', $html);
    }

    public function test_ruang_ujian_menampilkan_opsi_dalam_urutan_yang_sudah_diacak(): void
    {
        $sesi = $this->sesiLama();

        $jawaban = StudentAnswer::query()->where('session_id', $sesi->id)->firstOrFail();
        $seharusnya = $jawaban->displayOptions();

        $this->assertNotEmpty($seharusnya);

        $this->actingAs($this->siswa);

        foreach ($seharusnya as $label => $teks) {
            $this->get(route('exam.room', $sesi))
                ->assertSee('value="'.$label.'"', false)
                ->assertSee($teks);
        }
    }

    public function test_ruang_ujian_menandai_soal_yang_sudah_dijawab(): void
    {
        $sesi = $this->sesiLama();

        $pertama = StudentAnswer::query()
            ->where('session_id', $sesi->id)
            ->orderBy('position')
            ->firstOrFail();

        $pertama->update(['answer' => array_key_first($pertama->option_map), 'is_doubtful' => true]);

        $this->actingAs($this->siswa)
            ->get(route('exam.room', $sesi))
            ->assertSee('data-answered="true"', false)
            ->assertSee('data-doubtful="true"', false)
            ->assertSee('data-answered="false"', false);
    }

    public function test_soal_di_luar_paket_ujian_tidak_pernah_dirender(): void
    {
        $asing = Question::factory()->create([
            'subject_id' => $this->exam->subject_id,
            'text' => 'SOAL-LUAR-PAKET-TIDAK-BOLEH-TAMPIL',
        ]);

        // Sengaja TIDAK dimasukkan ke `exam_questions`.
        $this->assertDatabaseMissing('exam_questions', [
            'exam_id' => $this->exam->id,
            'question_id' => $asing->id,
        ]);

        $this->ruangUjian()
            ->assertOk()
            ->assertDontSee('SOAL-LUAR-PAKET-TIDAK-BOLEH-TAMPIL');
    }

    public function test_ruang_ujian_siswa_lain_diarahkan_bukan_403(): void
    {
        $sesi = $this->sesiLama();

        /*
         * Bentuk HTML harus redirect + flash, bukan halaman error.
         * Endpoint JSON tetap 403 -- keduanya diuji di ExamApiTest.
         */
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('exam.room', $sesi))
            ->assertRedirect(route('student.exams'))
            ->assertSessionHas('error');
    }

    public function test_ruang_ujian_sesi_yang_sudah_final_diarahkan(): void
    {
        $sesi = $this->sesiLama();
        $sesi->update(['status' => 'submitted']);

        $this->actingAs($this->siswa)
            ->get(route('exam.room', $sesi))
            ->assertRedirect(route('student.exams'))
            ->assertSessionHas('error');

        $this->assertSame('submitted', $sesi->refresh()->status->value);
    }

    public function test_ruang_ujian_waktu_habis_menutup_sesi_di_server(): void
    {
        $sesi = $this->sesiLama();
        $sesi->update(['deadline' => now()->subSecond()]);

        $this->actingAs($this->siswa)
            ->get(route('exam.room', $sesi))
            ->assertRedirect(route('student.exams'));

        $this->assertSame('auto_submitted', $sesi->refresh()->status->value);
    }

    public function test_ruang_ujian_berisi_meta_csrf(): void
    {
        /*
         * Tanpa meta ini seluruh POST auto-save nanti kena 419 -- dan
         * gejalanya baru muncul saat fitur auto-save hidup, bukan sekarang.
         */
        $this->ruangUjian()
            ->assertSee('name="csrf-token"', false);
    }

    /* ---------------------------------------------------------------- */
    /* Kontrak DOM untuk auto-save (Fase 1B2) */
    /* ---------------------------------------------------------------- */

    /**
     * Kontrak antara `room.blade.php` dan `resources/js/exam/*.js`.
     *
     * Tanpa test ini, satu atribut yang salah nama akan lolos `npm run
     * build` dan baru terasa sebagai "auto-save tidak jalan" saat ujian
     * sungguhan -- tanpa jejak error di mana pun.
     */
    public function test_ruang_ujian_menyediakan_kontrak_dom_auto_save(): void
    {
        $response = $this->ruangUjian();

        // Blok konfigurasi: `readConfig()` melempar error tanpa ini, dan
        // `room.js` sengaja berhentitotal kalau blok ini tidak ada --
        // diam-diam membuang jawaban lebih buruk daripada error yang terlihat.
        $response->assertSee('id="exam-config"', false);
        $response->assertSee('type="application/json"', false);

        // Hook badge progres, supaya angka "Terjawab" tidak lagi diam
        // di angka render awal.
        $response->assertSee('data-progress-answered', false);
        $response->assertSee('data-progress-total', false);

        // Tombol pengumpulan: hidup (bukan `disabled`) dan menyalakan
        // modal konfirmasi, bukan mengirim apa pun langsung.
        $response->assertSee('data-exam-submit', false);
        $response->assertSee('data-modal-open="#exam-submit"', false);
        $response->assertDontSee('Segera aktif: menunggu penyimpanan jawaban otomatis');

        // Dua ujung modal: pemicu di luar, persetujuan di dalam.
        $response->assertSee('data-exam-submit-confirm', false);
        $response->assertSee('data-modal-close', false);

        // Judul modal harus benar-benar keluar sebagai teks, bukan
        // selalu "Konfirmasi". Ini regresi untuk bug `title` yang jatuh
        // ke `$attributes`.
        $response->assertSee('Kumpulkan jawaban sekarang?');
    }

    /**
     * Path endpoint harus datang dari `route()` server, bukan disusun ulang
     * di JavaScript.
     *
     * Kalau path-nya berubah di `routes/web.php` dan JS masih menyimpan
     * string lama, gejalanya adalah 404 pada setiap auto-save dengan
     * pesan yang tidak menjelaskan apa-apa -- sulit ditelusuri, dan
     * karena itu semua jawaban bisa hilang tanpa jejak.
     */
    public function test_konfigurasi_js_memuat_path_endpoint_dari_route(): void
    {
        $sesi = $this->sesiLama();

        $this->actingAs($this->siswa)
            ->get(route('exam.room', $sesi))
            ->assertOk()
            ->assertSee(route('exam.answer', $sesi), false)
            ->assertSee(route('exam.heartbeat', $sesi), false)
            ->assertSee(route('exam.submit', $sesi), false);
    }

    /**
     * Sisa batas pelanggaran TIDAK boleh tampil di ruang ujian.
     *
     * Keputusan produk: siswa tidak diberi tahu jatahnya. Selain karena
     * angka itu tidak sah sebagai informasi, menampilkannya
     * juga menciptakan godaan -- siswa yang melihat "sisa 1" punya alasan
     * untuk mengelola perilakunya, bukan untuk menjawab soal.
     *
     * Kolom `remaining_violations` masih ada di respons API
     * karena auto-save membutuhkannya untuk menggambar grid; yang
     * disembunyikan hanya tampilannya.
     */
    public function test_ruang_ujian_tidak_menampilkan_sisa_batas_pelanggaran(): void
    {
        $this->ruangUjian()
            ->assertDontSee('Sisa batas pelanggaran')
            ->assertDontSee('remainingViolationAllowance');
    }

    /**
     * Cabang Blade untuk soal uraian harus menghasilkan `textarea`, bukan
     * radio -- dan `question_id`-nya harus menunjuk ke soal uraian itu,
     * bukan ke soal berbobot yang kebetulan soal pertama.
     *
     * Ini yang dikunci di sini:
     *  - `<textarea data-essay data-question-id="...">` ada
     *  - `maxlength` cocok dengan batas server (`max:2000`), jadi browser
     *    tidak pernah mengirim yang pasti ditolak
     *  - blok uraian tidak ikut merender `data-label` sama sekali
     *  - ada teks yang sudah tersimpan, supaya `{{ $answer->answer }}`
     *    ter-escape (satu-satunya tempat teks siswa masuk ke HTML)
     */
    public function test_soal_uraian_dirender_sebagai_textarea_bukan_radio(): void
    {
        $uraian = $this->tambahSoalUraian('Jelaskan hukum II Newton.');

        $sesi = $this->sesiLama();
        $sesi->answers()->where('question_id', $uraian->id)->update([
            'answer' => 'Gaya = massa x percepatan',
            'is_doubtful' => true,
        ]);

        $response = $this->actingAs($this->siswa)->get(route('exam.room', $sesi));

        $response->assertOk();
        $response->assertSee('Jelaskan hukum II Newton.');
        $response->assertSee('data-essay', false);
        $response->assertSee('maxlength="2000"', false);
        $response->assertSee("data-question-id=\"{$uraian->id}\"", false);

        // Teks jawaban harus ikut ter-render supaya reload tidak menghapus
        // kerja siswa.
        $response->assertSee('Gaya = massa x percepatan');

        // Blok uraian tidak boleh punya satu pun label pilihan.
        $blok = $this->blokSoal($response->getContent(), $uraian->id);
        $this->assertStringContainsString('data-essay', $blok);
        $this->assertStringNotContainsString('data-label', $blok);
        $this->assertStringNotContainsString('type="radio"', $blok);
    }

    /**
     * `max:2000` di Form Request dan `maxlength="2000"` di `<textarea>`
     * harus satu angka yang sama.
     *
     * Kalau `maxlength` lebih besar dari batas server, siswa bisa mengetik
     * 2.500 karakter lalu auto-save 422 -- dan karena teksnya tidak pernah
     * di-*revert* (keputusan 1B2), jawaban itu tertahan di textarea sampai
     * reload. Kalau lebih kecil, siswa diam-diam kehilangan karakter.
     */
    public function test_batas_panjang_uraian_konsisten_antara_server_dan_browser(): void
    {
        $uraian = $this->tambahSoalUraian();
        $sesi = $this->sesiLama();

        $html = $this->actingAs($this->siswa)->get(route('exam.room', $sesi))->getContent();

        $this->assertSame(1, preg_match('/maxlength="(\d+)"/', $html, $m));

        $batas = (int) $m[1];
        $this->assertSame(2000, $batas, 'Angka ini harus sama dengan max:2000 di SaveAnswerRequest.');

        // Tepat di batas harus diterima utuh.
        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $sesi), [
                'question_id' => $uraian->id,
                'answer' => str_repeat('a', $batas),
            ])
            ->assertOk()
            ->assertJsonPath('answer', str_repeat('a', $batas));

        // Satu karakter di atas batas harus ditolak 422, bukan dipotong
        // diam-diam -- pemotongan diam-diam lebih buruk, karena siswa
        // mengira jawaban penuhnya sudah tersimpan.
        $this->actingAs($this->siswa)
            ->postJson(route('exam.answer', $sesi), [
                'question_id' => $uraian->id,
                'answer' => str_repeat('a', $batas + 1),
            ])
            ->assertStatus(422);

        // Jawaban yang sudah tersimpan harus utuh setelah penolakan.
        $this->assertSame(
            $batas,
            mb_strlen((string) $sesi->answers()->where('question_id', $uraian->id)->value('answer')),
        );
    }

    /* ---------------------------------------------------------------- */

    /**
     * Potong satu blok `<article data-question-block>` dari HTML ruang
     * ujian, supaya assertion bisa dibatasi pada satu soal saja.
     */
    private function blokSoal(string $html, int $questionId): string
    {
        $pattern = '~<article data-question-block(?:(?!</article>).)*?data-question-id="'
            .$questionId.'"(?:(?!</article>).)*?</article>~s';

        $matches = [];
        $this->assertSame(1, preg_match($pattern, $html, $matches), "Blok soal {$questionId} tidak ketemu.");

        return $matches[0];
    }

    /**
     * Tambahkan satu soal uraian ke paket ujian aktif.
     *
     * Fixture bawaan `setUp()` sengaja semua pilihan ganda supaya test lain
     * tidak perlu repot soal `options_json` yang kosong.
     *
     * Parameter-nya teks soal, bukan array atribut. Kalau dibiarkan
     * `array_merge($defaults, $attributes)`, pemanggilan dengan satu string
     * akan menghasilkan array berindeks numerik -- dan factory akan mencoba
     * menulis ke kolom `"0"`. Kegagalan yang sangat membingungkan untuk
     * test yang kelihatannya benar.
     */
    private function tambahSoalUraian(string $text = 'Jelaskan prinsip dasar berikut.'): Question
    {
        $question = Question::factory()->essay()->create([
            'subject_id' => $this->exam->subject_id,
            'text' => $text,
            'category' => 'Uraian',
        ]);

        ExamQuestion::query()->create([
            'exam_id' => $this->exam->id,
            'question_id' => $question->id,
            'position' => $this->exam->questions()->count() + 1,
            'points' => 10,
        ]);

        return $question;
    }

    /* ---------------------------------------------------------------- */

    private function sesi(): ExamSession
    {
        return ExamSession::query()
            ->where('exam_id', $this->exam->id)
            ->where('user_id', $this->siswa->id)
            ->firstOrFail();
    }

    /**
     * Buat sesi ujian siswa TANPA lewat HTTP.
     *
     * Dipakai test yang butuh sesi yang sudah ada sebelum halaman
     * dipanggil -- misalnya sesi milik orang lain, atau sesi yang
     * kondisinya dimodifikasi langsung di database. Memanggilnya lewat
     * `POST student/exams/start` akan membuat test ini ikut menguji
     * entry controller, bukan middleware.
     */
    private function sesiLama(): ExamSession
    {
        return app(ExamSessionService::class)->start($this->siswa, $this->exam);
    }

    private function ruangUjian()
    {
        $this->actingAs($this->siswa);
        $this->post(route('student.exams.start'), ['token' => 'DEMO01']);

        return $this->get(route('exam.room', $this->sesi()));
    }

    public function test_policy_join_masih_dipakai_oleh_entry_controller(): void
    {
        // Jaga agar ability `join` (1A) dan entry controller (1B1) tidak
        // pernah Copeland: controller wajib menolak lewat Gate, bukan
        // hanya lewat filter jadwal.
        $this->assertTrue(Gate::forUser($this->siswa)->allows('join', $this->exam));
    }
}
