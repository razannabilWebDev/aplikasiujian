<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Models\Violation;
use App\Services\ExamSessionService;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Laporan Pelanggaran (Fase 3, item 8.2 -- PRD § 2G).
 *
 * Yang dikunci di sini:
 *
 *  1. RBAC: halaman laporan tidak boleh bocor ke siswa maupun tamu.
 *  2. Kepemilikan: guru hanya melihat catatan ujian miliknya sendiri --
 *     termasuk saat `exam` disisipkan langsung ke URL, karena filter adalah
 *     query string yang bisa diketik sendiri.
 *  3. Dua kelompok bobot tidak boleh tercampur: `dihitung` (bobot 1) dan
 *     `diblokir` (bobot 0). Ini pembedaan yang paling mudah hilang diam-diam.
 *  4. Ambang `max_violations` dibaca per-ujian, bukan sebagai angka global.
 *  5. Filter `type` menyaring log historis saja; kartu ringkasan dan daftar
 *     indisipliner harus tetap menampilkan gambaran keseluruhan.
 *  6. Log historis menampilkan waktu dari jam server dan urut terbaru dulu.
 *  7. Filter yang tidak dikenali dibuang dengan peringatan, bukan diam-diam
 *     diganti jadi "semua".
 *  8. Tidak ada N+1: jumlah query halaman tidak ikut bertambah dengan
 *     bertambahnya sesi yang bermasalah.
 *
 * Test memakai `ExamSessionService::logViolation()` untuk membuat catatan,
 * bukan mengisi tabel `violations` langsung, supaya bobot dan counter yang
 * diuji adalah yang benar-benar ditulis backend.
 */
class ViolationReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guru;

    private User $guruLain;

    private Subject $subject;

    /** @var array<int, Question> */
    private array $questions = [];

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Ujian']);
        $this->guru = User::factory()->guru()->create(['name' => 'Guru Kilas']);
        $this->guruLain = User::factory()->guru()->create(['name' => 'Guru Asing']);
        $this->subject = Subject::factory()->create();

        $this->questions = [
            Question::factory()->create([
                'subject_id' => $this->subject->id,
                'text' => 'Soal pilihan ganda',
                'options_json' => ['A' => 'Satu', 'B' => 'Dua', 'C' => 'Tiga', 'D' => 'Empat'],
                'correct_answer' => 'B',
                'default_points' => 10,
            ]),
        ];

        $this->exam = $this->buatUjian($this->guru, ['max_violations' => 3]);
    }

    // -----------------------------------------------------------------
    // 1. RBAC
    // -----------------------------------------------------------------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('reports.violations'))->assertRedirect(route('login'));
    }

    public function test_siswa_tidak_boleh_membuka_laporan_pelanggaran(): void
    {
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('reports.violations'))
            ->assertForbidden();
    }

    /**
     * Menu sidebar siswa tidak boleh memuat entri pengawas (sub-tahap 8.2).
     * Diperiksa di dua halaman karena entri sidebar ikut di-render di
     * keduanya, dan halaman siswa tidak boleh pernah menampilkan angka
     * pelanggaran dalam bentuk apa pun.
     */
    public function test_entri_pengawasan_tidak_muncul_di_halaman_siswa(): void
    {
        $siswa = User::factory()->siswa()->create();
        $halaman = $this->actingAs($siswa)->get(route('student.dashboard'))->assertOk();
        $labels = array_column($this->menuLinks($halaman->getContent()), 'label');

        $this->assertNotContains('Rekap Nilai', $labels);
        $this->assertNotContains('Monitoring Pelanggaran', $labels);
        $this->assertStringNotContainsString('Laporan Pelanggaran', $halaman->getContent());
    }

    public function test_guru_mendapat_dua_entri_pengawasan_dan_siswa_tidak(): void
    {
        $guru = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk();
        $labels = array_column($this->menuLinks($guru->getContent()), 'label');

        $this->assertContains('Rekap Nilai', $labels);
        $this->assertContains('Monitoring Pelanggaran', $labels);
    }

    /**
     * REGRESI — active state sidebar harus PAS per entri.
     *
     * Polandanya dulu `reports.*` untuk satu-satunya entri "Rekap &
     * Pelanggaran". Begitu laporan ini jadi entri kedua, wildcard itu akan
     * menyalakan KEDUA menu di semua halaman laporan.
     */
    public function test_hanya_satu_entri_sidebar_yang_menyala(): void
    {
        $violations = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk();
        $this->assertSame(
            ['Monitoring Pelanggaran'],
            $this->activeLabels($this->menuLinks($violations->getContent())),
        );

        $rekap = $this->actingAs($this->guru)->get(route('reports.index'))->assertOk();
        $this->assertSame(
            ['Rekap Nilai'],
            $this->activeLabels($this->menuLinks($rekap->getContent())),
        );
    }

    // -----------------------------------------------------------------
    // 2. Kepemilikan
    // -----------------------------------------------------------------

    public function test_guru_hanya_melihat_pelanggaran_ujian_miliknya(): void
    {
        $this->buatSesi($this->exam, 'Budi Milik', [
            ViolationType::TabSwitch,
        ]);

        $ujianAsing = $this->buatUjian($this->guruLain);
        $this->buatSesi($ujianAsing, 'Sari Asing', [
            ViolationType::Copy,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertStringContainsString('Budi Milik', $html);
        $this->assertStringNotContainsString('Sari Asing', $html);
    }

    /**
     * Filter `exam` tidak boleh jadi jalan bypass: ujian orang lain yang
     * disisipkan ke URL harus menghasilkan halaman kosong, bukan 403 dan
     * tentu bukan datanya.
     */
    public function test_filter_ujian_milik_guru_lain_tidak_membocorkan_data(): void
    {
        $ujianAsing = $this->buatUjian($this->guruLain);
        $this->buatSesi($ujianAsing, 'Sari Asing', [ViolationType::Copy]);

        $response = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['exam' => $ujianAsing->id]));

        $response->assertOk();
        $this->assertStringNotContainsString('Sari Asing', $response->getContent());
        // Ujian itu juga tidak boleh muncul sebagai pilihan filter.
        $this->assertStringNotContainsString('>'.$ujianAsing->title.'<', $response->getContent());
    }

    public function test_admin_melihat_pelanggaran_seluruh_guru(): void
    {
        $this->buatSesi($this->exam, 'Budi Milik', [ViolationType::TabSwitch]);
        $ujianAsing = $this->buatUjian($this->guruLain);
        $this->buatSesi($ujianAsing, 'Sari Asing', [ViolationType::Copy]);

        $html = $this->actingAs($this->admin)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertStringContainsString('Budi Milik', $html);
        $this->assertStringContainsString('Sari Asing', $html);
    }

    // -----------------------------------------------------------------
    // 3. Daftar indisipliner
    // -----------------------------------------------------------------

    public function test_hanya_sesi_yang_punya_catatan_yang_muncul(): void
    {
        $bersih = $this->buatSesi($this->exam, 'Andi Bersih');
        $bermasalah = $this->buatSesi($this->exam, 'Budi Bermasalah', [ViolationType::TabSwitch]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertStringNotContainsString('Andi Bersih', $html);
        $this->assertStringContainsString('Budi Bermasalah', $html);
        $this->assertStringContainsString('data-violation-row="'.$bermasalah->id.'"', $html);
        $this->assertStringNotContainsString('data-violation-row="'.$bersih->id.'"', $html);
    }

    /**
     * Kontrak inti sub-tahap 8.2: `dihitung` dan `diblokir` tidak boleh
     * dijumlahkan jadi satu angka.
     *
     * Empat klik kanan + satu pindah tab = 1 dihitung, 4 diblokir. Kalau
     * halaman ini memakai `violation_count` mentah atau menjumlahkan semua,
     * dua angka ini jadi salah dan pengawas menyimpulkan lima pelanggaran.
     */
    public function test_pelanggaran_berbobot_nol_dipisahkan_dari_yang_dihitung(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Kombinasi', [
            ViolationType::RightClick,
            ViolationType::RightClick,
            ViolationType::RightClick,
            ViolationType::RightClick,
            ViolationType::TabSwitch,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        // Kolom Pelanggaran pada baris sesi tersebut: dua angka harus terpisah
        // dan masing-masing harus benar. Kalau halaman ini memakai
        // `violation_count` mentah atau menjumlahkan semua, keduanya salah.
        $baris = $this->baris($html, $sesi->id);

        $this->assertStringContainsString('1 dihitung', $baris);
        $this->assertStringContainsString('+ 4 diblokir', $baris);

        // Kartu "Total Pelanggaran" menghitung SEMUA kejadian, termasuk yang
        // diblokir, supaya tidak ada tabel yang punya baris tetapi kartunya 0.
        $this->assertSame(5, $this->kartuAngka($html, 'Total Pelanggaran'));
        $this->assertSame(1, $this->kartuAngka($html, 'Sesi Bermasalah'));
        $this->assertSame(0, $this->kartuAngka($html, 'Di Ambang Batas'));
    }

    /**
     * `exam_sessions.violation_count` sengaja TIDAK jadi sumber angka di
     * halaman ini. Test ini menulis counter yang bertentangan dengan log dan
     * mengunci bahwa yang tampil tetap hasil hitung ulang dari log.
     */
    public function test_angka_laporan_dihitung_dari_log_bukan_dari_counter(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Meleset', [ViolationType::TabSwitch]);
        // Counter sengaja disMAKE up: dua request bersamaan bisa menulis
        // angka yang sama sementara log sudah punya dua baris.
        $sesi->forceFill(['violation_count' => 0])->save();

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertSame(1, $this->kartuAngka($html, 'Total Pelanggaran'));
        $this->assertSame(1, $this->kartuAngka($html, 'Sesi Bermasalah'));
    }

    /**
     * Ambang `max_violations` dibaca dari ujian masing-masing baris.
     *
     * Satu ujian berbatas 1 dan satu lagi berbatas 5, masing-masing dengan
     * dua pelanggaran yang sama. Baris pertama harus merah, yang kedua tidak.
     */
    public function test_ambang_batas_dibaca_per_ujian(): void
    {
        $ketat = $this->buatUjian($this->guru, ['max_violations' => 1]);
        $longgar = $this->buatUjian($this->guru, ['max_violations' => 5]);

        $sesiKetat = $this->buatSesi($ketat, 'Budi Ketat', [
            ViolationType::TabSwitch,
            ViolationType::WindowBlur,
        ]);
        $sesiLonggar = $this->buatSesi($longgar, 'Budi Longgar', [
            ViolationType::TabSwitch,
            ViolationType::WindowBlur,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertSame(1, $this->kartuAngka($html, 'Di Ambang Batas'));

        $barisKetat = $this->baris($html, $sesiKetat->id);
        $barisLonggar = $this->baris($html, $sesiLonggar->id);

        $this->assertStringContainsString('Di ambang batas', $barisKetat);
        $this->assertStringContainsString('Perlu perhatian', $barisLonggar);
    }

    /**
     * Pelanggaran berbobot 0 tidak pernah menyentuh ambang batas. Kalau
     * ambangnya dihitung dari semua baris log, lima klik kanan akan membuat
     * siswa terlihat "di ambang batas" padahal tidak ada yang dihitung.
     */
    public function test_pelanggaran_diblokir_tidak_memicu_ambang_batas(): void
    {
        $this->buatUjian($this->guru, ['max_violations' => 1]);
        $sesi = $this->buatSesi($this->exam, 'Budi Ringan', [
            ViolationType::RightClick,
            ViolationType::Copy,
            ViolationType::Paste,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertSame(0, $this->kartuAngka($html, 'Di Ambang Batas'));
        $this->assertStringContainsString('Perlu perhatian', $this->baris($html, $sesi->id));
    }

    // -----------------------------------------------------------------
    // 4. Rincian per jenis ("visualisasi")
    // -----------------------------------------------------------------

    public function test_rincian_per_jenis_menghitung_dan_mengurutkan(): void
    {
        $this->buatSesi($this->exam, 'Budi Rincian', [
            ViolationType::TabSwitch,
            ViolationType::TabSwitch,
            ViolationType::TabSwitch,
            ViolationType::WindowBlur,
            ViolationType::Copy,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();
        $rincian = $this->rincian($html);

        // 3 dari 5 = 60,0 % dan 1 dari 5 = 20,0 %.
        //
        // Dua jenis terakhir sama-sama bernilai 1. Urutannya tetap
        // `ViolationType::cases()` -- pengurutan di service ini stabil, jadi
        // halaman tidak akan menukar-nukar baris tiap kali di-refresh.
        $this->assertSame(
            ['Pindah Tab', 'Copy', 'Jendela Kehilangan Fokus'],
            array_keys($rincian),
            'Rincian harus diurutkan dari yang paling sering, dan seri ikut urutan enum.',
        );
        $this->assertSame(3, $rincian['Pindah Tab']['total']);
        $this->assertSame('60,0%', $rincian['Pindah Tab']['share']);
        $this->assertSame(1, $rincian['Jendela Kehilangan Fokus']['total']);
        $this->assertSame('20,0%', $rincian['Jendela Kehilangan Fokus']['share']);

        // Jenis yang tidak pernah terjadi tidak boleh muncul sebagai baris
        // berisi nol: sembilan baris dengan enam baris nol sulit dibaca.
        $this->assertArrayNotHasKey('Alat Pengembang', $rincian);
    }

    public function test_porsi_bukan_nol_kecil(): void
    {
        // 1 dari 3 = 33,333...%. Kalau pembagiannya bulat, hasilnya 33% atau
        // -- lebih buruk -- 0% kalau `total / grand` tanpa desimal.
        $this->buatSesi($this->exam, 'Budi Pecahan', [
            ViolationType::TabSwitch,
            ViolationType::WindowBlur,
            ViolationType::Devtools,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertSame('33,3%', $this->rincian($html)['Pindah Tab']['share']);
    }

    // -----------------------------------------------------------------
    // 5. Log historis
    // -----------------------------------------------------------------

    public function test_log_historis_menampilkan_waktu_server_dan_jenisnya(): void
    {
        $this->buatSesi($this->exam, 'Budi Riwayat', [
            ViolationType::TabSwitch,
            ViolationType::RightClick,
        ]);

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'data-violation-log-row'));

        // Penanda tipe dipakai test agar tidak tergantung pada teks label.
        $this->assertStringContainsString('data-violation-type="tab_switch"', $html);
        $this->assertStringContainsString('data-violation-type="right_click"', $html);

        // Waktu harus berformat jam-detik, bukan tanggal saja.
        $this->assertMatchesRegularExpression('/data-violation-log-row[^>]*>.*?\d{2}:\d{2}:\d{2}/s', $html);
    }

    /**
     * Urutan log terbaru dulu, dengan `id` sebagai pengurutan kedua.
     *
     * Tanpa `id`, baris dengan `occurred_at` yang sama bisa bertukar tempat
     * antar request dan baris yang sama muncul di dua halaman berbeda.
     */
    public function test_log_historis_terurut_terbaru_dulu_dan_stabil(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Urut');

        $lama = Violation::factory()->create([
            'session_id' => $sesi->id,
            'violation_type' => ViolationType::TabSwitch,
            'occurred_at' => now()->subMinutes(30),
            'description' => 'KEJADIAN_LAMA',
        ]);
        $baru = Violation::factory()->create([
            'session_id' => $sesi->id,
            'violation_type' => ViolationType::TabSwitch,
            'occurred_at' => now()->subMinute(),
            'description' => 'KEJADIAN_BARU',
        ]);
        // Dua kejadian dalam satu detik yang sama, dibuat berurutan.
        $se1 = Violation::factory()->create([
            'session_id' => $sesi->id,
            'violation_type' => ViolationType::TabSwitch,
            'occurred_at' => now()->subMinutes(10),
            'description' => 'SE1',
        ]);
        $se2 = Violation::factory()->create([
            'session_id' => $sesi->id,
            'violation_type' => ViolationType::TabSwitch,
            'occurred_at' => now()->subMinutes(10),
            'description' => 'SE2',
        ]);

        $pertama = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();
        $kedua = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        $urutan = static function (string $html): array {
            preg_match_all('/data-violation-log-row.*?>(.*?)<\/tr>/s', $html, $c);

            return array_map(
                static fn (string $baris): string => trim(strip_tags($baris)),
                $c[1] ?? [],
            );
        };

        $a = $urutan($pertama);
        $b = $urutan($kedua);

        $this->assertSame($a, $b, 'Urutan log harus sama antar request.');
        $this->assertStringContainsString('KEJADIAN_BARU', $a[0]);
        $this->assertStringContainsString('KEJADIAN_LAMA', $a[3]);

        // Untuk satu detik yang sama, yang di-create belakangan tampil lebih dulu.
        $posSe1 = array_search(1, array_map(static fn (string $x): int => str_contains($x, 'SE1') ? 1 : 0, $a), true);
        $posSe2 = array_search(1, array_map(static fn (string $x): int => str_contains($x, 'SE2') ? 1 : 0, $a), true);
        $this->assertIsInt($posSe1);
        $this->assertIsInt($posSe2);
        $this->assertLessThan($posSe1, $posSe2);

        $this->assertNotNull($baru->id);
        $this->assertNotNull($lama->id);
        $this->assertNotNull($se1->id);
        $this->assertNotNull($se2->id);
    }

    public function test_log_dipaginasi(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Banyak');

        foreach (range(1, 60) as $index) {
            Violation::factory()->create([
                'session_id' => $sesi->id,
                'violation_type' => ViolationType::TabSwitch,
                'occurred_at' => now()->subMinutes(60 - $index),
                'description' => 'Kejadian '.$index,
            ]);
        }

        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        // 60 kejadian: halaman pertama 50, sisanya di halaman dua.
        $this->assertSame(50, substr_count($html, 'data-violation-log-row'));
        $this->assertMatchesRegularExpression('/page=2/', $html);
    }

    // -----------------------------------------------------------------
    // 6. Filter
    // -----------------------------------------------------------------

    public function test_filter_jenis_hanya_menyaring_log_historis(): void
    {
        $this->buatSesi($this->exam, 'Budi Filter', [
            ViolationType::TabSwitch,
            ViolationType::RightClick,
        ]);

        $html = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['type' => ViolationType::TabSwitch->value]))
            ->assertOk()
            ->getContent();

        // Riwayat menyaring...
        $this->assertStringContainsString('data-violation-type="tab_switch"', $html);
        $this->assertStringNotContainsString('data-violation-type="right_click"', $html);

        // ...tapi kartu dan rincian per jenis tetap menampilkan semuanya,
        // supaya halaman ini tetap berfungsi sebagai gambaran keseluruhan:
        // jenis yang justru tidak dipilih harus masih terlihat di rincian.
        $this->assertSame(2, $this->kartuAngka($html, 'Total Pelanggaran'));

        $rincian = $this->rincian($html);
        $this->assertArrayHasKey('Pindah Tab', $rincian);
        $this->assertArrayHasKey('Klik Kanan', $rincian);
        $this->assertSame(1, $rincian['Klik Kanan']['total']);
    }

    public function test_filter_ujian_menyaring_kartu_rincian_dan_log(): void
    {
        $kedua = $this->buatUjian($this->guru, ['max_violations' => 2]);

        $this->buatSesi($this->exam, 'Budi Satu', [ViolationType::TabSwitch]);
        $this->buatSesi($kedua, 'Budi Dua', [ViolationType::WindowBlur, ViolationType::WindowBlur]);

        $html = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['exam' => $kedua->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Budi Dua', $html);
        $this->assertStringNotContainsString('Budi Satu', $html);
        $this->assertSame(2, $this->kartuAngka($html, 'Total Pelanggaran'));
        $this->assertSame(1, $this->kartuAngka($html, 'Di Ambang Batas'));
    }

    public function test_pencarian_menyaring_nama_dan_nis(): void
    {
        $this->buatSesi($this->exam, 'Budi Santoso', [ViolationType::TabSwitch], ['username' => '24001']);
        $this->buatSesi($this->exam, 'Budi Wibowo', [ViolationType::TabSwitch], ['username' => '24002']);

        $byName = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['q' => 'Santoso']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Budi Santoso', $byName);
        $this->assertStringNotContainsString('Budi Wibowo', $byName);

        $byNis = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['q' => '24002']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Budi Wibowo', $byNis);
        $this->assertStringNotContainsString('Budi Santoso', $byNis);
    }

    /**
     * Wildcard LIKE dari pengguna harus dicari sebagai teks biasa.
     *
     * Tanpa escape, `q=%` adalah pola yang cocok dengan SELURUH isi tabel,
     * jadi guru mengira sedang mencari satu nama dan sebenarnya sedang
     * melihat semua. Test ini memakai nama yang benar-benar memuat `%`
     * supaya hasil yang benar ("cocok satu orang") bisa dibedakan dari
     * hasil salah ("cocok semua orang").
     */
    public function test_pencarian_mengescape_wildcard_like(): void
    {
        $this->buatSesi($this->exam, 'Budi 100 persen', [ViolationType::TabSwitch]);
        $this->buatSesi($this->exam, 'Budi Biasa', [ViolationType::TabSwitch]);

        $html = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['q' => '%']))
            ->assertOk()
            ->getContent();

        // Tidak ada nama yang memuat tanda persen, jadi hasil kosong --
        // bukan seluruh daftar.
        $this->assertStringNotContainsString('Budi 100 persen', $html);
        $this->assertStringNotContainsString('Budi Biasa', $html);
        $this->assertSame(0, $this->kartuAngka($html, 'Sesi Bermasalah'));

        // Garis bawah punya arti yang sama dan harus disaring juga.
        $htmlUnderscore = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['q' => '_']))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Budi 100 persen', $htmlUnderscore);
        $this->assertSame(0, $this->kartuAngka($htmlUnderscore, 'Sesi Bermasalah'));

        // Pencarian biasa tetap berfungsi setelah escaping diaktifkan.
        $htmlNama = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['q' => '100 persen']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Budi 100 persen', $htmlNama);
        $this->assertStringNotContainsString('Budi Biasa', $htmlNama);
        $this->assertSame(1, $this->kartuAngka($htmlNama, 'Sesi Bermasalah'));
    }

    public function test_filter_dikembalikan_ke_form_setelah_submit(): void
    {
        $html = $this->actingAs($this->guru)
            ->get(route('reports.violations', [
                'q' => 'Budi',
                'type' => ViolationType::TabSwitch->value,
            ]))
            ->assertOk()
            ->getContent();

        // Isian form harus bertahan. Kalau tidak, guru mengetik filter lalu
        // menimpanya dengan "semua" tanpa disadari -- dan karena form ini
        // tidak pernah me-redirect, tidak ada `old()` yang bisa menolong.
        $this->assertSame('Budi', $this->nilaiInput($html, 'q'));
        $this->assertSame(ViolationType::TabSwitch->value, $this->opsiTerpilih($html, 'type'));
        $this->assertSame('', $this->opsiTerpilih($html, 'exam'), 'Tanpa filter ujian, "Semua ujian" yang aktif.');
    }

    public function test_filter_ujian_terpilih_ditandai_di_form(): void
    {
        // Ujian tanpa sesi sengaja TIDAK masuk daftar filter, jadi test ini
        // butuh sesi nyata dulu -- kalau tidak, pilihan yang seharusnya
        // terpilih memang tidak ada di dropdown dan test jadi tidak
        // menguji apa pun.
        $this->buatSesi($this->exam, 'Budi Form', [ViolationType::TabSwitch]);

        $html = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['exam' => $this->exam->id]))
            ->assertOk()
            ->getContent();

        $this->assertSame((string) $this->exam->id, $this->opsiTerpilih($html, 'exam'));
        $this->assertSame('', $this->opsiTerpilih($html, 'type'));
    }

    // -----------------------------------------------------------------
    // 7. Filter tidak dikenal
    // -----------------------------------------------------------------

    public function test_filter_tidak_dikenal_dibuang_dengan_peringatan(): void
    {
        $response = $this->actingAs($this->guru)
            ->get(route('reports.violations', [
                'exam' => 'abc',
                'type' => 'nilai_pal_range',
            ]))
            ->assertOk();

        $html = $response->getContent();

        // Peringatan wajib muncul: mengganti filter dengan "semua" tanpa
        // memberitahu berarti menampilkan lebih banyak data dari yang diminta.
        $this->assertStringContainsString('Sebagian filter diabaikan', $html);
        $this->assertStringContainsString('Ujian', $html);
        $this->assertStringContainsString('Jenis pelanggaran', $html);
    }

    public function test_filter_yang_sah_tidak_memunculkan_peringatan(): void
    {
        $this->buatSesi($this->exam, 'Budi Bersih', [ViolationType::TabSwitch]);

        $html = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['type' => ViolationType::TabSwitch->value]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Sebagian filter diabaikan', $html);
    }

    public function test_kata_kunci_yang_panjang_dipangkas_bukan_ditolak(): void
    {
        $this->buatSesi($this->exam, 'Budi Panjang', [ViolationType::TabSwitch]);

        $response = $this->actingAs($this->guru)
            ->get(route('reports.violations', ['q' => str_repeat('a', 500)]));

        $response->assertOk();
        // Dipangkas jadi 60 karakter "a", jadi tidak ada yang cocok -- dan
        // tidak boleh 500 karakter ikut tersimpan di markup.
        $this->assertStringNotContainsString(str_repeat('a', 500), $response->getContent());
    }

    // -----------------------------------------------------------------
    // 8. Halaman kosong
    // -----------------------------------------------------------------

    public function test_halaman_kosong_tetap_menampilkan_empat_kartu(): void
    {
        $html = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        foreach (['Total Pelanggaran', 'Sesi Bermasalah', 'Di Ambang Batas', 'Jenis Paling Sering'] as $label) {
            $this->assertStringContainsString($label, $html);
        }

        // Angka nol harus tetap terlihat sebagai 0, bukan "—": nol di sini
        // adalah kabar baik, bukan "belum ada data".
        $this->assertSame(0, $this->kartuAngka($html, 'Total Pelanggaran'));
        $this->assertStringContainsString('Belum ada kejadian', $html);
        $this->assertStringContainsString('Tidak ada pelanggaran tercatat', $html);
        $this->assertStringContainsString('Tidak ada siswa yang terdeteksi', $html);
    }

    // -----------------------------------------------------------------
    // 9. N+1
    // -----------------------------------------------------------------

    /**
     * Jumlah query halaman tidak boleh ikut bertambah dengan bertambahnya
     * sesi yang bermasalah.
     *
     * Bandingkan jumlah query saat 1 sesi bermasalah dengan 7 sesi. Kalau benar,
     * selisihnya harus nol.
     */
    public function test_tidak_ada_n_plus_one_pada_halaman_laporan(): void
    {
        $satu = $this->buatSesi($this->exam, 'Budi Satu', [ViolationType::TabSwitch]);
        $satu->violations()->create([
            'violation_type' => ViolationType::RightClick,
            'occurred_at' => now(),
        ]);

        $withOne = $this->countQueriesFor(fn () => $this->actingAs($this->guru)->get(route('reports.violations')));

        for ($i = 1; $i <= 6; $i++) {
            $sesi = $this->buatSesi($this->exam, 'Budi '.($i + 1), [
                ViolationType::TabSwitch,
                ViolationType::WindowBlur,
            ]);
            $sesi->violations()->create([
                'violation_type' => ViolationType::RightClick,
                'occurred_at' => now(),
            ]);
        }

        $withSeven = $this->countQueriesFor(fn () => $this->actingAs($this->guru)->get(route('reports.violations')));

        $this->assertSame(
            $withOne,
            $withSeven,
            "Jumlah query bertambah saat sesi bertambah: {$withOne} -> {$withSeven}. Kemungkinan N+1.",
        );
    }

    // -----------------------------------------------------------------
    // 10. Drilldown per sesi
    // -----------------------------------------------------------------

    public function test_drilldown_sesi_menampilkan_log_pelanggaran(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Drill', [
            ViolationType::TabSwitch,
            ViolationType::RightClick,
        ]);

        $html = $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Riwayat Pelanggaran', $html);
        $this->assertSame(2, substr_count($html, 'data-session-violation'));
        $this->assertStringContainsString('Pindah Tab', $html);
        $this->assertStringContainsString('Klik Kanan', $html);

        // Pemisahan bobot harus terbaca juga di drilldown.
        $this->assertStringContainsString('Dihitung', $html);
        $this->assertStringContainsString('Diblokir saja', $html);
    }

    public function test_drilldown_sesi_bersih_menyatakan_bersih(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Andi Bersih');

        $html = $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Sesi ini bersih', $html);
        $this->assertStringNotContainsString('data-session-violation', $html);
    }

    /**
     * Angka di drilldown harus sama persis dengan angka di laporan --
     * keduanya dihitung dari log, bukan dari kolom counter.
     */
    public function test_angka_drilldown_sama_dengan_laporan(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Konsisten', [
            ViolationType::TabSwitch,
            ViolationType::RightClick,
            ViolationType::RightClick,
        ]);
        $sesi->forceFill(['violation_count' => 99])->save();

        $drilldown = $this->actingAs($this->guru)->get(route('reports.session', $sesi))->assertOk()->getContent();
        $laporan = $this->actingAs($this->guru)->get(route('reports.violations'))->assertOk()->getContent();

        // 1 dihitung + 2 diblokir di kedua halaman, bukan 99.
        $this->assertMatchesRegularExpression(
            '/>\s*1\s*<\/span>\s*dihitung.*?\+\s*2\s*diblokir saja/s',
            $drilldown,
            'Drilldown harus menampilkan 1 dihitung dan 2 diblokir saja.',
        );

        $this->assertSame(3, $this->kartuAngka($laporan, 'Total Pelanggaran'));

        // Angka 99 harus benar-benar hilang dari kedua halaman. Dicek lewat
        // kartu statistik -- bukan `assertStringNotContainsString('99')`,
        // karena "99" muncul tanpa sengaja di beribu tempat lain (nomor
        // acak pada nama ujian, hash aset Vite) dan memeriksa itu tidak
        // membuktikan apa pun.
        $this->assertStringNotContainsString('99 dihitung', $drilldown);
        $this->assertSame(1, $this->kartuAngka($laporan, 'Sesi Bermasalah'));
    }

    public function test_drilldown_tidak_bisa_ditutup_guru_asing(): void
    {
        $sesi = $this->buatSesi($this->exam, 'Budi Milik', [ViolationType::TabSwitch]);

        $this->actingAs($this->guruLain)
            ->get(route('reports.session', $sesi))
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------

    /**
     * @param  array<string, Question>  $extra
     * @param  array<int, ViolationType>  $pelanggaran
     */
    private function buatSesi(
        Exam $exam,
        string $nama,
        array $pelanggaran = [],
        array $extra = [],
    ): ExamSession {
        $service = app(ExamSessionService::class);
        $siswa = User::factory()->siswa()->create(['name' => $nama] + $extra);
        $sesi = $service->start($siswa, $exam);

        foreach ($pelanggaran as $type) {
            $service->logViolation($sesi, $type);
        }

        return $sesi->refresh();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function buatUjian(User $pemilik, array $extra = []): Exam
    {
        $exam = Exam::factory()->ongoing()->create([
            'subject_id' => $this->subject->id,
            'created_by' => $pemilik->id,
            'title' => 'Ulangan Pelanggaran '.$pemilik->name.' '.fake()->unique()->numberBetween(1, 99999),
            ...$extra,
        ]);

        ExamQuestion::query()->create([
            'exam_id' => $exam->id,
            'question_id' => $this->questions[0]->id,
            'position' => 1,
            'points' => 10,
        ]);

        return $exam->refresh();
    }

    /**
     * Nilai besar pada satu kartu statistik.
     *
     * Dicari lewat `data-stat-label` lalu naik ke pembungkus kartu PERTAMA
     * yang punya `data-stat-value` di dalamnya. `ancestor::div[1]` saja tidak
     * cukup: di dalam kartu ada `<div>` baris label yang tidak memuat angka,
     * jadi XPath harus menyaring pembungkus itu dulu sebelum memilih yang
     * terdekat.
     */
    private function kartuAngka(string $html, string $label): int
    {
        $node = $this->xpath($html)->query(
            '//p[@data-stat-label="'.$label.'"]/ancestor::div[.//p[@data-stat-value]][1]//p[@data-stat-value]'
        )->item(0);

        $this->assertNotNull($node, "Kartu \"{$label}\" tidak ditemukan.");

        return (int) preg_replace('/[^0-9\-]/', '', (string) $node->textContent);
    }

    /**
     * Rincian per jenis pada tabel, dibaca sebagai map label ke jumlah kejadian.
     *
     * Dibaca lewat DOM, bukan regex atas HTML mentah: whitespace Blade di
     * dalam sel membuat pola seperti `3</td>` tidak pernah cocok, dan test
     * yang rapuh terhadap spasi akan gagal tanpa alasan yang sebenarnya.
     *
     * @return array<string, array{total: int, share: string, labelBobot: string}>
     */
    private function rincian(string $html): array
    {
        $hasil = [];

        foreach ($this->xpath($html)->query('//table[@data-rincian]/tbody/tr') as $tr) {
            $sel = $tr->getElementsByTagName('td');
            if ($sel->length < 4) {
                continue;
            }

            $hasil[trim((string) $sel->item(0)?->textContent)] = [
                'total' => (int) preg_replace('/[^0-9]/', '', (string) $sel->item(2)?->textContent),
                'share' => trim((string) $sel->item(3)?->textContent),
                'labelBobot' => trim((string) $sel->item(1)?->textContent),
            ];
        }

        return $hasil;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new DOMXPath($dom);
    }

    /**
     * Nilai `value` dari `<option selected>` di sebuah `<select>`.
     */
    private function opsiTerpilih(string $html, string $name): ?string
    {
        $select = $this->xpath($html)->query('//select[@name="'.$name.'"]')->item(0);
        if (! $select instanceof DOMElement) {
            return null;
        }

        foreach ($select->getElementsByTagName('option') as $option) {
            if ($option->hasAttribute('selected')) {
                return $option->getAttribute('value');
            }
        }

        return null;
    }

    /**
     * Nilai `value` dari sebuah `<input>`.
     */
    private function nilaiInput(string $html, string $name): ?string
    {
        $input = $this->xpath($html)->query('//input[@name="'.$name.'"]')->item(0);

        return $input instanceof DOMElement ? $input->getAttribute('value') : null;
    }

    /**
     * Satu `<tr>` baris daftar indisipliner untuk satu sesi, sebagai teks
     * dengan whitespace diratakan.
     *
     * Teks yang sudah diratakan, bukan HTML mentah: Blade menyisipkan baris
     * baru di dalam sel dan pola regex seperti `1</span> dihitung` praktis
     * tidak pernah cocok pada markup asli.
     */
    private function baris(string $html, int $sessionId): string
    {
        $node = $this->xpath($html)
            ->query('//tr[@data-violation-row="'.$sessionId.'"]')
            ->item(0);

        $this->assertNotNull($node, "Baris untuk sesi {$sessionId} tidak ditemukan.");

        return trim((string) preg_replace('/\s+/u', ' ', (string) $node->textContent));
    }

    private function countQueriesFor(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();

            return count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    /**
     * @return array<int, array{href: string, label: string, active: bool}>
     */
    private function menuLinks(string $html): array
    {
        $dom = new DOMDocument;
        $dom->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

        $links = [];

        foreach ((new DOMXPath($dom))->query('//aside[@data-sidebar]//nav//a') as $node) {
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
}
