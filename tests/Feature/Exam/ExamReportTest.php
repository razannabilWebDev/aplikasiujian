<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\ResultStatus;
use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamSessionService;
use App\Services\ManualGradingService;
use App\Services\ReportService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Rekap Nilai (Fase 3B, PRD § 2F, item 8.1).
 *
 * Yang dikunci di sini:
 *
 *  1. RBAC: halaman rekap tidak boleh bocor ke siswa maupun tamu.
 *  2. Kepemilikan: guru hanya boleh membuka rekap ujian miliknya sendiri --
 *     termasuk lewat ekspor CSV dan lewat drilldown per sesi, karena keduanya
 *     punya URL sendiri yang bisa diketik langsung.
 *  3. Angka rekap: benar/salah/kosong per siswa dan rata-rata kelas HANYA
 *     menghitung sesi yang sudah dinilai.
 *  4. Status: `AwaitingManual` kalau masih ada uraian yang belum dinilai,
 *     `NoKkm` kalau KKM belum ditetapkan, Lulus/Remidial terhadap `passing_score`.
 *  5. Ekspor CSV: baris = sesi, nama ikut, dan sel yang diawali `=`/`` ` ``/`@`
 *     diberi awalan kutip tunggal (CSV injection).
 *
 * Test memakai alur nyata (mulai sesi -> jawab -> submit) alih-alih
 * mengisi `exam_sessions.score` langsung, supaya angka yang diuji benar-benar
 * angka yang ditulis `ExamSessionService::grade()`.
 *
 * ⚠️ Perbedaan dari sebelum sub-tahap 3C: soal uraian yang DIJAWAB dan masih
 * menunggu penilaian harus benar-benar dijawab. Uraian yang tidak dijawab
 * otomatis bernilai 0 sejak 3C, jadi tidak lagi menyumbang jawaban yang
 * belum dinilai.
 */
class ExamReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guru;

    private User $guruLain;

    private Subject $subject;

    /** @var array<string, Question> */
    private array $questions = [];

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['name' => 'Admin Ujian']);
        $this->guru = User::factory()->guru()->create(['name' => 'Guru Kilas']);
        $this->guruLain = User::factory()->guru()->create(['name' => 'Guru Asing']);
        $this->subject = Subject::factory()->create();

        // 2 PG (kunci B dan C) + 1 uraian, masing-masing 10 poin.
        $this->questions = [
            'q1' => $this->soalPg('B'),
            'q2' => $this->soalPg('C'),
            'q3' => $this->soalUraian(),
        ];

        $this->exam = $this->buatUjian($this->guru, null);
    }

    // -----------------------------------------------------------------
    // 1. RBAC
    // -----------------------------------------------------------------

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));
        $this->get(route('reports.show', $this->exam))->assertRedirect(route('login'));
    }

    public function test_siswa_tidak_boleh_membuka_rekap_nilai(): void
    {
        $siswa = User::factory()->siswa()->create();

        $this->actingAs($siswa)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('reports.show', $this->exam))->assertForbidden();
        $this->actingAs($siswa)->get(route('reports.export', $this->exam))->assertForbidden();
    }

    // -----------------------------------------------------------------
    // 2. Kepemilikan ujian
    // -----------------------------------------------------------------

    public function test_guru_tidak_bisa_membuka_rekap_ujian_milik_guru_lain(): void
    {
        // Ujian milik `guruLain`; `$this->exam` sengaja milik `$this->guru`.
        $asing = $this->buatUjian($this->guruLain, 60);

        $this->actingAs($this->guru)->get(route('reports.show', $asing))->assertForbidden();
        $this->actingAs($this->guru)->get(route('reports.export', $asing))->assertForbidden();
    }

    public function test_guru_tidak_bisa_membuka_drilldown_sesi_ujian_milik_guru_lain(): void
    {
        $asing = $this->buatUjian($this->guruLain, 60);
        $sesi = $this->selesai([], ['q1' => 'B'], $asing);

        // URL drilldown punya bentuk sendiri (`/reports/sessions/{id}`), jadi
        // harus diuji terpisah dari `reports/{exam}`: izin pada URL pertama
        // tidak otomatis berlaku pada URL kedua.
        $this->actingAs($this->guru)->get(route('reports.session', $sesi))->assertForbidden();
    }

    public function test_admin_boleh_membuka_rekap_ujian_milik_guru_manapun(): void
    {
        $this->actingAs($this->admin)
            ->get(route('reports.show', $this->buatUjian($this->guruLain, 60)))
            ->assertOk();
    }

    // -----------------------------------------------------------------
    // 3. Angka rekap
    // -----------------------------------------------------------------

    public function test_rekap_menampilkan_nilai_benar_salah_kosong_per_siswa(): void
    {
        $sepi = User::factory()->siswa()->create(['name' => 'Budi Sepi']);
        $rajin = User::factory()->siswa()->create(['name' => 'Siti Rajin']);

        // Budi: 1 benar (q1 = B), 1 salah (q2 = A), q3 uraian dikosongkan.
        $sesiBudi = $this->selesai([$sepi], ['q1' => 'B', 'q2' => 'A']);

        // Siti: 2 benar, uraian dijawab (tetapi menunggu penilaian manual).
        $sesiSiti = $this->selesai([$rajin], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Jawaban uraian.']);

        $response = $this->actingAs($this->guru)->get(route('reports.show', $this->exam));

        $response->assertOk()
            ->assertSee('Budi Sepi')
            ->assertSee('Siti Rajin')
            // Pembagi adalah SELURUH paket (30 poin), bukan poin yang sudah
            // dinilai: Budi 10/30 dan Siti 20/30.
            ->assertSee('33,3%')
            ->assertSee('66,7%');

        $this->assertSame(10.0, (float) $sesiBudi->refresh()->score);
        $this->assertSame(20.0, (float) $sesiSiti->refresh()->score);
    }

    public function test_rata_rata_hanya_menghitung_sesi_yang_sudah_dinilai(): void
    {
        $dinilai = User::factory()->siswa()->create();
        $belum = User::factory()->siswa()->create();

        // 20 dari 30 poin = 66,7%
        $this->selesai([$dinilai], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        // Sesi ongoing: `score` masih null, TIDAK boleh menarik rata-rata turun.
        app(ExamSessionService::class)->start($belum, $this->exam);

        $statistik = $this->statistik();

        $this->assertSame(2, $statistik['participants']);
        $this->assertSame(1, $statistik['graded']);
        $this->assertSame(1, $statistik['pending']);
        $this->assertEqualsWithDelta(66.7, $statistik['average'], 0.05);
    }

    public function test_sesi_yang_masih_berjalan_tetap_muncul_dengan_status_belum_dinilai(): void
    {
        $siswa = User::factory()->siswa()->create(['name' => 'Budi Still']);
        app(ExamSessionService::class)->start($siswa, $this->exam);

        $this->actingAs($this->guru)
            ->get(route('reports.show', $this->exam))
            ->assertOk()
            ->assertSee('Budi Still')
            ->assertSee(ResultStatus::NotGraded->label());
    }

    /**
     * Poin 10/30 dan 20/30 wajib tampil utuh sebagai "10 / 30" dan "20 / 30".
     *
     * Regresi untuk `number_format($nilai, 0, ',', '')` + `rtrim(..., '0')`:
     * tanpa pemisah desimal, `rtrim` juga memakan nol di akhir bilangan
     * bulat sehingga skor 10 tampil "1 poin" dan 100 tampil "1 poin" —
     * angka yang menyesatkan justru untuk hitungan remidial.
     */
    public function test_poin_tidak_kehilangan_nol_di_akhir_bilangan(): void
    {
        $budhi = User::factory()->siswa()->create(['name' => 'Budi Sepi']);
        $siti = User::factory()->siswa()->create(['name' => 'Siti Rajin']);

        $sesiBudi = $this->selesai([$budhi], ['q1' => 'B', 'q2' => 'A', 'q3' => 'A']);
        $sesiSiti = $this->selesai([$siti], ['q1' => 'B', 'q2' => 'C', 'q3' => 'A']);

        $this->actingAs($this->guru)
            ->get(route('reports.show', $this->exam))
            ->assertOk()
            ->assertSee('10 / 30')
            ->assertSee('20 / 30');

        // Detail per soal: skor 10 harus tampil "10 poin".
        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesiBudi))
            ->assertOk()
            ->assertSee('10 poin')
            ->assertSee('10 / 30 poin');

        // Budi 10/30 (q1 benar, q2 salah, q3 uraian belum dinilai),
        // Siti 20/30 (q1 + q2 benar). Totalnya harus berbeda meski
        // skor per soal keduanya sama-sama 10.
        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesiSiti))
            ->assertOk()
            ->assertSee('20 / 30 poin')
            ->assertDontSee('20 poin');
    }

    public function test_poin_pada_drilldown_tidak_muncul_untuk_sesi_yang_belum_dinilai(): void
    {
        $sesi = $this->belumSelesai();

        $html = (string) $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            // "0 / 0 poin" akan terbaca sebagai nilai, bukan sebagai
            // "belum ada nilai" — jadi baris poinnya tidak dirender.
            ->assertDontSee('0 / 0 poin')
            ->getContent();

        /*
         * Nilai Akhir sesi yang belum dinilai harus berupa placeholder
         * em dash, bukan angka.
         *
         * Sebelumnya test ini memakai `assertSee('&mdash;')`. Karena
         * `assertSee()` men-escape argumennya, yang sebenarnya dicek
         * adalah kemunculan `&amp;mdash;` di HTML — yaitu TEKS LITERAL
         * "&mdash;" yang muncul karena subtitle header ter-escape dua
         * kali. Jadi test ini tidak pernah menguji placeholder-nya;
         * ia lulus karena bug header. Sekarang assertion-nya diarahkan
         * ke elemen "Nilai Akhir" supaya benar-benar menguji isi sel
         * itu, dan tidak lagi bergantung pada header.
         */
        $cocok = preg_match('/Nilai Akhir<\/p>\s*<p[^>]*>(.*?)<\/p>/s', $html, $m);

        $this->assertSame(1, $cocok, 'Blok "Nilai Akhir" tidak ditemukan di halaman drilldown.');
        $this->assertSame(
            "\u{2014}", // em dash
            trim($m[1]),
            'Nilai Akhir untuk sesi yang belum dinilai harus placeholder em dash, bukan angka.'
        );
    }

    // -----------------------------------------------------------------
    // 4. Status hasil
    // -----------------------------------------------------------------

    public function test_status_perlu_dinilai_manual_saat_uraian_masih_null(): void
    {
        // Semua PG dijawab BENAR dan uraian pun dijawab — tapi uraian tetap
        // belum dinilai, jadi statusnya tidak boleh Lulus meski 66,7% di atas
        // KKM 60. Aturan ini yang membuat manual grading (sub-tahap berikutnya)
        // tidak bisa dilewati.
        $this->exam->forceFill(['passing_score' => 60])->save();

        $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        $this->actingAs($this->guru)
            ->get(route('reports.show', $this->exam))
            ->assertOk()
            ->assertSee(ResultStatus::AwaitingManual->label())
            ->assertSee('data-result-status="awaiting_manual"', false)
            ->assertDontSee('data-result-status="lulus"', false);
    }

    public function test_status_tanpa_kkm_bukan_remidial(): void
    {
        // Paket HANYA pilihan ganda. Presence soal uraian selalu membuat
        // status "Perlu Dinilai Manual" (uraian tidak pernah dinilai otomatis),
        // jadi Lulus/Remidial/Tanpa KKM tidak akan pernah tampil untuk paket
        // yang memuat uraian — itu memang perilaku yang diinginkan.
        $exam = $this->buatUjian($this->guru, null, [], ['q1', 'q2']);

        $this->selesai([], ['q1' => 'A', 'q2' => 'A'], $exam); // 0 dari 20 poin

        $this->actingAs($this->guru)
            ->get(route('reports.show', $exam))
            ->assertOk()
            ->assertSee(ResultStatus::NoKkm->label())
            // Diperiksa lewat badge, bukan `assertDontSee('Remidial')`:
            // kata itu muncul di kalimat penjelasan KKM di halaman yang sama.
            ->assertSee('data-result-status="no_kkm"', false)
            ->assertDontSee('data-result-status="remidial"', false);
    }

    public function test_status_lulus_dan_remidial_dihitung_terhadap_kkm(): void
    {
        $exam = $this->buatUjian($this->guru, 40, [], ['q1', 'q2']);

        // 10 dari 20 = 50%
        $this->selesai([], ['q1' => 'B', 'q2' => 'A'], $exam);

        $this->actingAs($this->guru)
            ->get(route('reports.show', $exam))
            ->assertOk()
            ->assertSee(ResultStatus::Lulus->label())
            ->assertSee('data-result-status="lulus"', false)
            ->assertDontSee('data-result-status="remidial"', false);

        $exam->forceFill(['passing_score' => 60])->save();

        $this->actingAs($this->guru)
            ->get(route('reports.show', $exam))
            ->assertOk()
            ->assertSee(ResultStatus::Remidial->label())
            ->assertSee('data-result-status="remidial"', false)
            ->assertDontSee('data-result-status="lulus"', false);
    }

    // -----------------------------------------------------------------
    // 5. Ekspor CSV
    // -----------------------------------------------------------------

    public function test_csv_mengisi_satu_baris_per_sesi_lengkap_dengan_nama_siswa(): void
    {
        $this->exam->forceFill(['passing_score' => 60])->save();

        $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        $response = $this->actingAs($this->guru)->get(route('reports.export', $this->exam));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment;', (string) $response->headers->get('content-disposition'));

        [$header, $baris] = $this->csvBaris($response->streamedContent());

        $this->assertSame(
            ['No', 'Nama Siswa', 'NIS', 'Kelas', 'Benar', 'Salah', 'Kosong', 'Nilai',
                'Skor Maksimum', 'Persentase', 'KKM', 'Status', 'Jumlah Pelanggaran', 'Waktu Kumpul'],
            $header,
        );

        $this->assertCount(1, $baris);
        $this->assertSame('Budi Sepi', $baris[0][1]);
        $this->assertSame('2', $baris[0][4]);
        $this->assertSame('0', $baris[0][5]);
        $this->assertSame('20', $baris[0][7]);
        $this->assertSame('66.7', $baris[0][9]);
        $this->assertSame('60', $baris[0][10]);
        // Status di CSV WAJIB sama dengan badge di halaman rekap. Karena
        // paket ini punya soal uraian yang belum dinilai manual, statusnya
        // "Perlu Dinilai Manual" — bukan Lulus meski 66,7% > KKM 60.
        $this->assertSame(ResultStatus::AwaitingManual->label(), $baris[0][11]);
    }

    public function test_csv_menaggak_formula_pada_sel_teks_siswa(): void
    {
        $siswa = User::factory()->siswa()->create(['name' => '=HYPERLINK("http://x","klik")']);

        $this->selesai([$siswa], ['q1' => 'B']);

        [, $baris] = $this->csvBaris(
            $this->actingAs($this->guru)->get(route('reports.export', $this->exam))->streamedContent(),
        );

        // Kutip tunggal memaksa spreadsheet memperlakukan sel sebagai teks.
        $this->assertStringStartsWith("'=", $baris[0][1]);
    }

    public function test_csv_dan_tabel_menampilkan_angka_yang_sama(): void
    {
        $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        [, $baris] = $this->csvBaris(
            $this->actingAs($this->guru)->get(route('reports.export', $this->exam))->streamedContent(),
        );

        $this->actingAs($this->guru)
            ->get(route('reports.show', $this->exam))
            ->assertOk()
            ->assertSee('66,7%')      // format Indonesia di layar
            ->assertSee(str_replace('.', ',', $baris[0][9]).'%'); // diturunkan dari CSV
    }

    /**
     * Guardrail utama untuk laporan "seluruh baris masuk satu kolom".
     *
     * Kalau delimiter di `ReportService::csvFor()` berubah tanpa sengaja,
     * setiap baris akan mengurai menjadi SATU field dan test ini gagal.
     *
     * Yang diuji bentuk file-nya, bukan isi angkanya. Dan sengaja TIDAK
     * menyebut delimiter apa pun: cukup membandingkan jumlah kolom tiap
     * baris dengan header. Jadi test ini tetap berguna apa pun delimiter
     * yang dipakai di masa depan, dan tidak mungkin lolos hanya karena
     * test-nya menyalin asumsi penulisnya sendiri.
     */
    public function test_setiap_baris_csv_memiliki_jumlah_kolom_yang_sama_dengan_header(): void
    {
        $pisah = User::factory()->siswa()->create(['name' => 'Andi, Budi Pratama']);
        $kutip = User::factory()->siswa()->create(['name' => 'Siti "S" Rajin']);

        $this->selesai([$pisah], ['q1' => 'B']);
        $this->selesai([$kutip], ['q2' => 'C']);

        [$header, $baris] = $this->csvBaris(
            $this->actingAs($this->guru)->get(route('reports.export', $this->exam))->streamedContent(),
        );

        $this->assertCount(2, $baris);

        foreach ($baris as $index => $satuBaris) {
            $this->assertCount(
                count($header),
                $satuBaris,
                sprintf('Baris CSV nomor %d punya jumlah kolom berbeda dari header.', $index + 1),
            );
        }
    }

    /**
     * Koma di dalam nilai harus diapit tanda kutip, bukan dibaca sebagai
     * pemisah kolom.
     *
     * Nama siswa memang boleh memuat koma, dan inilah yang membuat baris
     * melebar jadi satu kolom tambahan. Bug seperti ini tidak akan terlihat
     * selama semua nama di fixture tidak punya koma.
     */
    public function test_csv_mengapit_nilai_yang_memuat_koma(): void
    {
        $siswa = User::factory()->siswa()->create(['name' => 'Andi, Budi Pratama']);

        $this->selesai([$siswa], ['q1' => 'B']);

        [$header, $baris] = $this->csvBaris(
            $this->actingAs($this->guru)->get(route('reports.export', $this->exam))->streamedContent(),
        );

        $this->assertCount(count($header), $baris[0], 'Nama ber-koma membuat baris melebar.');
        $this->assertSame('Andi, Budi Pratama', $baris[0][1]);
    }

    /**
     * Tanda kutip di dalam nilai DIGANDALAKAN (`""`), bukan di-escape dengan
     * backslash.
     *
     * Ini yang mengunci `escape: ''` pada `fputcsv`. Perilaku bawaannya sudah
     * berdeprecation di PHP 8.5 dan akan berubah ke RFC 4180; tanpa test ini
     * file bisa diam-diam berubah bentuk begitu PHP di server diperbarui.
     *
     * Byte mentah ikut diperiksa, karena yang diuji adalah aturan quoting di
     * dalam file — bukan hanya hasil parse-nya.
     */
    public function test_csv_menggandakan_tanda_kutip_di_dalam_nilai(): void
    {
        $siswa = User::factory()->siswa()->create(['name' => 'Siti "S" Rajin']);

        $this->selesai([$siswa], ['q1' => 'B']);

        $csv = $this->actingAs($this->guru)
            ->get(route('reports.export', $this->exam))
            ->streamedContent();

        $this->assertStringContainsString('"Siti ""S"" Rajin"', $csv);

        [, $baris] = $this->csvBaris($csv);

        $this->assertSame('Siti "S" Rajin', $baris[0][1]);
    }

    // -----------------------------------------------------------------
    // 6. Drilldown detail jawaban
    // -----------------------------------------------------------------

    public function test_drilldown_menampilkan_kunci_pada_label_yang_sama_dengan_siswa(): void
    {
        // `random_options` aktif: kunci asli "B" bisa tampil sebagai label lain.
        $exam = $this->buatUjian($this->guru, 60, ['random_options' => true]);

        // `q3` sengaja DIJAWAB: sejak sub-tahap 3C, uraian yang tidak dijawab
        // otomatis dihitung 0 saat auto-grading, jadi sesi tidak lagi tertahan
        // di "Perlu Dinilai Manual". Test ini butuh uraian yang benar-benar
        // menunggu penilaian, jadi uraiannya harus dijawab.
        $sesi = $this->selesai([], ['q1' => 'B', 'q3' => 'Uraian.'], $exam);
        $jawaban = $sesi->answers()->where('question_id', $this->questions['q1']->id)->firstOrFail();

        $peta = $jawaban->option_map;
        $this->assertNotSame([], $peta, 'Pengacakan opsi harus aktif pada sesi ini.');

        /*
         * Label TAMPIL dari kunci asli "B" = label yang PETANYA berisi "B".
         *
         * `option_map` berarah label-tampil -> label-asli, jadi yang dicari
         * nilai "B"-nya dan diambil KUNCINYA (label tampil). Memakai
         * `array_flip` di sini akan membalik arahnya dan menghasilkan
         * label yang menampilkan kunci soal yang salah.
         */
        $labelKunci = array_search('B', $peta, true);
        $this->assertSame($labelKunci, $jawaban->displayKey());

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            ->assertSee('Kunci')
            // Uraian masih ada yang belum dinilai, jadi status sesi bukan
            // Lulus/Remidial — dan itu tidak boleh bergantung pada hasil
            // undian opsi di test ini.
            ->assertSee(ResultStatus::AwaitingManual->label());
    }

    public function test_drilldown_menampilkan_uraian_yang_menunggu_penilaian(): void
    {
        $sesi = $this->selesai([], ['q3' => 'Jawaban essay saya.']);

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            ->assertSee('Jawaban essay saya.')
            ->assertSee('Belum Dinilai');
    }

    public function test_drilldown_masih_terbaca_setelah_soal_di_soft_delete(): void
    {
        // `q3` dijawab supaya sesi tetap tertahan di "Perlu Dinilai Manual" --
        // sejak 3C, uraian kosong otomatis bernilai 0 dan tidak lagi dihitung
        // sebagai yang menunggu penilaian.
        $sesi = $this->selesai([], ['q1' => 'B', 'q3' => 'Uraian.']);

        // Bank Soal boleh meng-soft-delete soalnya setelah ujian berjalan.
        // Tanpa `withTrashed()` di eager load, baris jawaban siswa untuk soal
        // ini akan kosong tanpa penjelasan sama sekali.
        $this->questions['q1']->delete();

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            ->assertSee('Pertanyaan pilihan ganda')
            ->assertSee('Kunci')
            ->assertSee(ResultStatus::AwaitingManual->label());
    }

    public function test_entitas_html_dan_tidak_muncul_sebagai_teks_literal(): void
    {
        /*
         * Regresi: `subtitle` pada `<x-layouts.app>` pernah ditulis
         *
         *     subtitle="{{ $nama }} &mdash; {{ $judul }}"
         *
         * Blade tidak menyentuh teks literal di antara interpolasi, lalu
         * `layouts/app.blade.php` merender `{{ $subtitle }}` yang
         * escape-nya sekali lagi. Hasilnya `&amp;mdash;`, dan browser
         * menampilkan TEKS LITERAL "&mdash;" di bawah header -- termasuk
         * di hasil cetak, karena keduanya memakai `<header>` yang sama.
         *
         * Yang dikunci di sini adalah KELAS bug-nya, bukan hanya dua
         * instance-nya: entitas HTML di dalam nilai atribut apa pun akan
         * lolos ke user sebagai teks. Karena itu periksanya dibuat untuk
         * dua halaman sekaligus, dan bentuk assertion-nya menolak
         * `&amp;` di depan tanda baca -- bukan hanya `&mdash;` yang
         * kebetulan dipakai saat ini.
         */
        $sesi = $this->selesai([], ['q1' => 'B', 'q3' => 'Uraian.']);
        $emdash = "\u{2014}";

        foreach ([route('reports.show', $this->exam), route('reports.session', $sesi)] as $url) {
            $html = (string) $this->actingAs($this->guru)->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('&amp;mdash;', $html, "Header di $url menampilkan &mdash; sebagai teks.");
            $this->assertStringNotContainsString('&amp;amp;', $html, "Header di $url ter-escape dua kali.");
            $this->assertStringContainsString(
                $emdash,
                $html,
                "Pemisah header di $url harus em dash, bukan entitas HTML."
            );
        }

        // Guard tambahan: pemisah header harus em dash yang SESUNGGUHNYA,
        // bukan karakter U+FFFD hasil encode yang rusak.
        $this->assertStringNotContainsString("\u{FFFD}", (string) $this->actingAs($this->guru)
            ->get(route('reports.show', $this->exam))->getContent());
    }

    // -----------------------------------------------------------------
    // 7. Penilaian manual uraian (sub-tahap 3C)
    // -----------------------------------------------------------------

    public function test_uraian_yang_menunggu_penilaian_menampilkan_form_dengan_skor_maksimum(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        $jawaban = $this->uraian($sesi);
        $this->assertFalse($jawaban->isGraded(), 'Uraian yang dijawab harus menunggu penilaian manual.');

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            ->assertSee('Simpan Nilai')
            // Skor maksimum dibaca dari pivot `exam_questions.points` (10),
            // dan harus tampil sebagai batas -- kalau form menampilkan angka
            // berbeda dari perhitungan, guru akan mengetik angka yang ditolak.
            ->assertSee('Dari 10 poin')
            ->assertSee('max="10"', false)
            ->assertSee('name="answers['.$jawaban->id.']"', false);
    }

    public function test_form_penilaian_tidak_muncul_untuk_soal_yang_sudah_dinilai(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q3' => 'Uraian.']);

        $jawaban = $this->uraian($sesi);

        app(ManualGradingService::class)->gradeEssay($jawaban, 7.0);

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi->refresh()))
            ->assertOk()
            ->assertDontSee('Simpan Nilai')
            ->assertSee('7 dari 10 poin');
    }

    public function test_uraian_kosong_otomatis_dinilai_nol_tanpa_buka_drilldown(): void
    {
        // `q3` TIDAK dijawab: sejak 3C ia harus bernilai 0 seketika, dan sesi
        // tidak boleh tertahan di "Perlu Dinilai Manual" -- kalau iya, satu
        // siswa yang leave 2 dari 3 uraian akan mengunci seluruh rekap kelas.
        $sesi = $this->selesai([], ['q1' => 'B']);

        $uraian = $this->uraian($sesi);

        $this->assertTrue($uraian->isGraded(), 'Uraian kosong harus otomatis dinilai.');
        $this->assertSame(0.0, (float) $uraian->score);

        $this->actingAs($this->guru)
            ->get(route('reports.show', $this->exam))
            ->assertOk()
            ->assertDontSee('data-result-status="awaiting_manual"', false);
    }

    public function test_uraian_kosong_tidak_perlu_dibuka_guru(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B']);

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            // Uraian kosong sudah dinilai 0 oleh auto-grading, jadi yang
            // tampil adalah angka 0 -- BUKAN form penilaian. Ini yang membuat
            // rekap kelas tidak terkunci: guru tidak perlu membuka drilldown
            // cuma untuk mengetik 0 di soal yang jelas kosong.
            ->assertDontSee('Simpan Nilai')
            ->assertSee('0 dari 10 poin')
            ->assertSee('Siswa tidak menjawab soal uraian ini.');
    }

    public function test_nilai_uraian_menaik_di_rekap_dan_csv(): void
    {
        $this->exam->forceFill(['passing_score' => 60])->save();

        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $jawaban = $this->uraian($sesi);

        $sesi = app(ManualGradingService::class)->gradeEssay($jawaban, 7.0);

        // 2 PG benar = 20 poin, uraian 7 dari 10 -> 27 dari 30 = 90%.
        $this->assertSame(27.0, (float) $sesi->refresh()->score);
        $this->assertSame(30.0, (float) $sesi->max_score);
        $this->assertSame(90.0, ResultStatus::percentage($sesi));

        $this->assertSame(ResultStatus::Lulus, ResultStatus::fromSession(
            $this->reports()->first(),
        ));

        [, $baris] = $this->csvBaris(
            $this->actingAs($this->guru)->get(route('reports.export', $this->exam))->streamedContent(),
        );

        // Kolom Nilai = 27, Persentase = 90, Status = Lulus (indeks 7, 9, 11).
        $this->assertSame('27', $baris[0][7]);
        $this->assertSame('90', $baris[0][9]);
        $this->assertSame(ResultStatus::Lulus->label(), $baris[0][11]);
    }

    public function test_uraian_parsial_ikut_menghitung_kolom_benar(): void
    {
        // Keputusan produk sub-tahap 3C: `is_correct = score > 0`, jadi uraian
        // 7 dari 10 menambah kolom BENAR. Angka presisnya ada di kolom Nilai
        // pada baris yang sama, jadi tidak ada nuansa yang hilang.
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $jawaban = $this->uraian($sesi);

        $sesi = app(ManualGradingService::class)->gradeEssay($jawaban, 8.0);

        $baris = app(ReportService::class)->rows(
            $this->reports(),
        )->first();

        $this->assertSame(3, $baris['correct'], 'Dua PG benar + satu uraian parsial.');
        $this->assertSame(0, $baris['wrong']);
        $this->assertSame(8.0, (float) $sesi->refresh()->answers()->where('question_id', $this->questions['q3']->id)->firstOrFail()->score);
    }

    public function test_nilai_uraian_nol_tidak_menghitung_kolom_benar(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $jawaban = $this->uraian($sesi);

        app(ManualGradingService::class)->gradeEssay($jawaban, 0.0);

        $baris = app(ReportService::class)->rows(
            $this->reports(),
        )->first();

        $this->assertSame(2, $baris['correct']);
        $this->assertSame(1, $baris['wrong']);
    }

    public function test_nilai_uraian_dapat_diperbaiki_guru(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $jawaban = $this->uraian($sesi);

        $service = app(ManualGradingService::class);
        $service->gradeEssay($jawaban, 7.0);
        $sesi = $service->gradeEssay($jawaban, 3.0);

        // Memperbaiki harus MENGGANTIKAN nilai, bukan menjumlahkannya --
        // kalau dijumlahkan, salah ketik guru akan menjadi nilai yang salah
        // permanen dan tidak ada jalan memperbaikinya.
        $this->assertSame(23.0, (float) $sesi->refresh()->score);
        $this->assertSame(3.0, (float) $jawaban->refresh()->score);
    }

    public function test_penilaian_ulang_grade_tidak_menggandakan_nilai(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $jawaban = $this->uraian($sesi);

        $service = app(ManualGradingService::class);
        $service->gradeEssay($jawaban, 7.0);

        // Auto-grading dipanggil lagi (mis. oleh command penjadwal) nilai
        // uraian harus utuh, tidak terisi 0 atau tergandakan.
        $sesi = $service->gradeEssay($jawaban, 7.0);

        $this->assertSame(27.0, (float) $sesi->refresh()->score);
    }

    public function test_pilihan_ganda_tidak_bisa_dinilai_manual(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $pg = $sesi->answers()->where('question_id', $this->questions['q1']->id)->firstOrFail();

        $this->expectException(DomainException::class);

        app(ManualGradingService::class)->gradeEssay($pg, 10.0);
    }

    public function test_endpoint_menolak_pilihan_ganda(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $pg = $sesi->answers()->where('question_id', $this->questions['q1']->id)->firstOrFail();

        $this->actingAs($this->guru)
            ->from(route('reports.session', $sesi))
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $pg]), [
                'answers' => [$pg->id => 10],
            ])
            ->assertRedirect(route('reports.session', $sesi))
            ->assertSessionHasErrors('answers.'.$pg->id);

        // Yang dijaga: auto-grading tidak bisa ditimpa lewat endpoint ini.
        $this->assertTrue((bool) $pg->refresh()->is_correct, 'Jawaban PG yang benar harus tetap benar.');
    }

    public function test_nilai_di_atas_skor_maksimum_ditolak(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        $this->actingAs($this->guru)
            ->from(route('reports.session', $sesi))
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 11],
            ])
            ->assertSessionHasErrors('answers.'.$uraian->id);

        // Ditolak, bukan dijepit menjadi 10: nilai terjepit terlihat seperti
        // nilai yang sah dan guru tidak pernah tahu angkanya salah ketik.
        $this->assertNull($uraian->refresh()->score, 'Nilai ditolak tidak boleh tersimpan.');
    }

    public function test_nilai_negatif_ditolak(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        $this->actingAs($this->guru)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => -5],
            ])
            ->assertSessionHasErrors('answers.'.$uraian->id);
    }

    public function test_sesi_yang_masih_berjalan_tidak_bisa_dinilai(): void
    {
        // Auto-save masih bisa mengubah jawaban kapan saja, jadi nilai yang
        // disimpan guru bisa kedaluwarsa sedetik setelah diketik.
        $sesi = $this->belumSelesai();
        $uraian = $this->uraian($sesi);

        $this->actingAs($this->guru)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 5],
            ])
            ->assertSessionHasErrors('answers.'.$uraian->id);
    }

    public function test_jawaban_dari_sesi_lain_ditolak(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        // Sesi kedua milik siswa lain, soal uraiannya juga belum dinilai.
        $sesiLain = $this->selesai(
            [User::factory()->siswa()->create(['name' => 'Budi Kedua'])],
            ['q1' => 'C', 'q3' => 'Uraian lain.'],
        );

        $uraianLain = $sesiLain->answers()->where('question_id', $this->questions['q3']->id)->firstOrFail();

        // Endpoint-nya sah (sesi yang diotorisasi milik guru), tapi jawaban
        // yang diteruskan bukan bagian dari sesi itu.
        $this->actingAs($this->guru)
            ->from(route('reports.session', $sesi))
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraianLain]), [
                'answers' => [$uraianLain->id => 9],
            ])
            ->assertSessionHasErrors('answers.'.$uraianLain->id);

        $this->assertNull($uraianLain->refresh()->score);
    }

    public function test_siswa_tidak_bisa_menilai_uraian(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);
        $siswa = User::factory()->siswa()->create();

        $this->actingAs($siswa)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 10],
            ])
            ->assertForbidden();
    }

    public function test_guru_asing_tidak_bisa_menilai_uraian_ujian_milik_orang_lain(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        $this->actingAs($this->guruLain)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 10],
            ])
            ->assertForbidden();

        $this->assertNull($uraian->refresh()->score);
    }

    public function test_admin_boleh_menilai_uraian_ujian_guru(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        $this->actingAs($this->admin)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 6],
            ])
            ->assertRedirect(route('reports.session', $sesi))
            ->assertSessionHasNoErrors();

        $this->assertSame(6.0, (float) $uraian->refresh()->score);
    }

    public function test_nilai_uraian_mengikuti_aturan_ekspos_yang_sama(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        app(ManualGradingService::class)->gradeEssay($this->uraian($sesi), 7.0);

        $pemilik = $sesi->user;

        // 2 PG benar = 20 poin, uraian 7 dari 10 -> 27 dari 30 = 90,0%.
        //
        // Yang diuji bukan "nilai manual tidak bocor" secara mutlak -- angka
        // manual BOLEH tampil, sama seperti hasil auto-grading. Yang diuji
        // adalah nilai manual tunduk pada aturan ekspos yang sama
        // (`ExamSession::scoreVisibleToStudent()`), bukan punya jalurnya sendiri.
        $this->exam->forceFill(['show_score' => false])->save();

        $tersembunyi = preg_replace('/\s+/', '', $this->actingAs($pemilik)
            ->get(route('student.exams'))
            ->assertOk()
            ->getContent()) ?? '';

        // Bentuk nilai, bukan angka polos -- halaman menyisipkan URL font dari
        // Vite yang hash-nya bisa memuat angka apa saja.
        $this->assertStringNotContainsString('Nilai27dari30poin', $tersembunyi);
        $this->assertStringNotContainsString('90,0%', $tersembunyi);

        /*
         * Arahnya DIBALIK juga, dan itu bukan tambahan yang bisa
         * dipangkas. Tanpa assert kedua, test pertama hanya membuktikan
         * halamannya kosong -- yang juga true kalau penilaian manual tidak
         * pernah menyentuh nilai. Dua arah ini yang membuktikan nilai manual
         * benar-benar dihitung dan tetap mengikuti aturan eksposisi yang sama.
         */
        $this->exam->forceFill(['show_score' => true])->save();

        $terlihat = preg_replace('/\s+/', '', $this->actingAs($pemilik)
            ->get(route('student.exams'))
            ->assertOk()
            ->getContent()) ?? '';

        $this->assertStringContainsString('Nilai27dari30poin', $terlihat);
        $this->assertStringContainsString('90,0%', $terlihat);
    }

    public function test_banyak_uraian_punya_formnya_masing_masing(): void
    {
        // Satu halaman bisa memuat lebih dari satu form. Kuncinya `answers[<id>]`
        // supaya pesan galat dan `old()` tidak salah menempel antar form.
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $satu = $this->uraian($sesi);

        $exam2 = $this->buatUjian($this->guru, 60);
        $sesi2 = $this->selesai([User::factory()->siswa()->create()], ['q1' => 'B', 'q3' => 'Uraian dua.'], $exam2);
        $dua = $sesi2->answers()->where('question_id', $this->questions['q3']->id)->firstOrFail();

        $this->assertNotSame($satu->id, $dua->id);

        $html = $this->actingAs($this->guru)->get(route('reports.session', $sesi))->getContent();

        $this->assertStringContainsString('name="answers['.$satu->id.']"', $html);
        $this->assertStringNotContainsString('name="answers['.$dua->id.']"', $html);
    }

    public function test_pesan_galat_dikirim_dengan_kunci_yang_benar(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        $this->actingAs($this->guru)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 99],
            ])
            // Bentuk asosiatif, bukan daftar: sekaligus mengunci teks pesannya.
            ->assertSessionHasErrors([
                'answers.'.$uraian->id => 'Nilai tidak boleh lebih dari 10 poin.',
            ]);

        // Penolakan harus benar-benar tidak menyentuh nilai.
        $this->assertNull($uraian->refresh()->score);
    }

    public function test_pesan_galat_tempel_pada_form_yang_salah(): void
    {
        $sesi = $this->selesai([], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        /*
         * View-nya dirender langsung, lewat `view()` + `with('errors', ...)`,
         * bukan lewat flash dari request sebelumnya. Alasannya harus dicatat,
         * karena tanpa catatan test ini akan terlihat lolos tanpa benar-benar
         * menguji apa pun:
         *
         * Di harness PHPUnit dengan SESSION_DRIVER=array, tas `errors` tidak
         * terbawa ke request berikutnya, jadi pesan hasil validasi tidak pernah
         * sampai ke halaman. Gejalanya sudah dibuktikan terjadi pada endpoint
         * lama (login, exams.store), jadi ini bukan efek samping fitur 3C.
         *
         * Bentuk tas pun bukan bebas: `Store::marshalErrorBag()` mengiterasi
         * nilai `errors` dengan foreach. ViewErrorBag sudah menjadi objek dan
         * tidak mengimplementasikan Traversable, jadi iterasinya nol kali dan
         * tasnya sampai ke view dalam keadaan kosong.
         *
         * Yang diuji di sini murni sisi Blade: pesan harus muncul DI DALAM
         * form milik jawaban itu, bukan asal muncul di halaman. Jalur HTTP-nya
         * diuji terpisah lewat assertSessionHasErrors pada test sebelumnya,
         * dan perilaku sungguhan di peramban sudah diverifikasi lewat HTTP
         * nyata memakai php artisan serve plus cookie jar: flash error muncul
         * di halaman tujuan.
         */
        $tas = new ViewErrorBag;
        $tas->put('default', new MessageBag([
            'answers.'.$uraian->id => ['Nilai tidak boleh lebih dari 10 poin.'],
        ]));

        $this->actingAs($this->guru);

        $html = $this->renderDrilldown($sesi, $tas);

        $this->assertStringContainsString('Nilai tidak boleh lebih dari 10 poin.', $html);

        // Alert harus berada DI DALAM blok form milik jawaban itu. Kalau ia
        // keluar dari form, guru tidak akan melihatnya saat menggulir ke soal
        // yang bermasalah -- alert tertinggal jauh di atas.
        $posInput = strpos($html, 'name="answers['.$uraian->id.']"');

        $this->assertNotFalse($posInput, 'Field penilaian untuk jawaban ini harus ada di halaman.');

        $sebelumInput = substr($html, 0, $posInput);
        $awalForm = strrpos($sebelumInput, '<form method="POST"');
        $posPesan = strrpos($sebelumInput, 'Nilai tidak boleh lebih dari 10 poin.');

        $this->assertNotFalse($awalForm, 'Input harus berada di dalam sebuah blok form.');
        $this->assertNotFalse($posPesan, 'Pesan harus dirender sebelum field input.');
        $this->assertGreaterThan(
            $awalForm,
            $posPesan,
            'Pesan galat harus berada di dalam form penilaian yang sama, bukan di luar form.'
        );

        // Jumlah alert harus PERSIS satu. Kalau kunci galatnya tidak dipakai
        // per jawaban, pesan ini akan bocor ke form lain di halaman yang sama,
        // atau ke seluruh halaman begitu satu nilai gagal.
        $this->assertSame(1, substr_count($html, 'Nilai tidak boleh lebih dari 10 poin.'));
    }

    /**
     * Render `reports.session` dengan error bag yang ditentukan pemanggil.
     *
     * ⚠️ Konteks di sini sengaja MIRROR `ReportController::showSession()`,
     * termasuk seluruh `loadCount` agregat `answers_ungraded` dan
     * `violations_*`, plus daftar `violations`. Kalau controller-nya berubah,
     * helper ini harus ikut berubah juga -- kalau tidak, test bisa lulus
     * padahal halamannya sudah rusak.
     */
    private function renderDrilldown(ExamSession $sesi, ViewErrorBag $tas): string
    {
        $sesi->load([
            'answers.question' => fn (BelongsTo $question) => $question->withTrashed(),
        ]);

        $sesi->loadCount([
            'answers as answers_total',
            'answers as answers_ungraded' => fn (Builder $query) => $query->whereNull('is_correct'),
            'violations as violations_logged',
            'violations as violations_counted' => fn (Builder $query) => $query->whereIn('violation_type', ViolationType::countedValues()),
        ]);

        return (string) view('reports.session', [
            'session' => $sesi,
            'exam' => $sesi->exam,
            'answers' => $sesi->answers->sortBy('position')->values(),
            'violations' => $sesi->violations()->orderByDesc('occurred_at')->orderByDesc('id')->get(),
            'petaPoin' => app(ManualGradingService::class)->pointsMap($sesi),
        ])->with('errors', $tas)->render();
    }

    public function test_frak_soal_terhapus_tidak_bisa_dinilai_lewat_form(): void
    {
        // Soal yang di-soft-delete tetap TAMPIL di drilldown supaya guru
        // masih bisa membaca isinya, tapi TIDAK bisa dinilai manual.
        //
        // Alasannya bukan sekadar kebijakan: `Exam::questions()` tidak memakai
        // `withTrashed()`, jadi `max_score` sesi tidak menghitung soal ini dan
        // `ExamSessionService::grade()` melewatinya. Kalau nilai manual tetap
        // diterima di sini, nilainya masuk ke pembilang tanpa pernah masuk ke
        // penyebut, dan persentase rekap jadi angka yang tidak bisa dijelaskan.
        $sesi = $this->selesai([], ['q1' => 'B', 'q3' => 'Uraian.']);
        $uraian = $this->uraian($sesi);

        $this->questions['q3']->delete();

        $this->actingAs($this->guru)
            ->get(route('reports.session', $sesi))
            ->assertOk()
            // Isi soal masih terbaca...
            ->assertSee('Uraian.')
            // ...tapi tidak ada form penilaian untuknya.
            ->assertDontSee('Simpan Nilai')
            ->assertSee('lagi masuk hitungan nilai dan tidak bisa dinilai.');

        // Formnya hilang, jadi endpoint-nya harus menolak -- dan alasannya
        // harus menyebut Bank Soal, bukan "dihapus permanen" yang menyesatkan.
        $this->actingAs($this->guru)
            ->post(route('reports.answer.grade', ['session' => $sesi, 'answer' => $uraian]), [
                'answers' => [$uraian->id => 5],
            ])
            ->assertSessionHasErrors([
                'answers.'.$uraian->id => 'Soal ini sudah dihapus dari Bank Soal, jadi tidak lagi dihitung dalam nilai.',
            ]);

        $this->assertNull($uraian->refresh()->score);
    }

    // -----------------------------------------------------------------
    // 8. Halaman daftar
    // -----------------------------------------------------------------

    public function test_daftar_rekap_hanya_ujian_yang_punya_sesi(): void
    {
        $this->selesai([], ['q1' => 'B']);
        $tanpaSesi = $this->buatUjian($this->guru, null);

        $this->actingAs($this->guru)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee($this->exam->title)
            ->assertDontSee($tanpaSesi->title);
    }

    public function test_daftar_rekap_menampilkan_rata_rata_kelas(): void
    {
        // DUA nilai berbeda (10/30 dan 20/30 -> rata-rata 50%) supaya test
        // ini menangkap dua kegagalan sekaligus: pembagian bulat (rata-rata
        // keluar 0) dan rata-rata yang hanya menghitung satu baris.
        $this->selesai([], ['q1' => 'B', 'q2' => 'A']);
        $kedua = User::factory()->siswa()->create(['name' => 'Siti Rajin']);
        $this->selesai([$kedua], ['q1' => 'B', 'q2' => 'C', 'q3' => 'Uraian.']);

        $this->actingAs($this->guru)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('50,0%');
    }

    public function test_daftar_rekap_guru_tidak_membocorkan_ujian_guru_lain(): void
    {
        $ujianAsing = $this->buatUjian($this->guruLain, null);

        $this->actingAs($this->guru)
            ->get(route('reports.index'))
            ->assertOk()
            ->assertDontSee($ujianAsing->title);
    }

    // -----------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------

    /**
     * Parse CSV dengan delimiter LITERAL, bukan dengan konstanta atau
     * precondition yang ikut berubah bersama penulisnya.
     *
     * Helper ini dulu memakai `';'` — delimiter yang sama persis dengan
     * `ReportService::csvFor()`. Akibatnya test CSV membuktikan bahwa file
     * konsisten dengan `;`, tidak pernah membuktikan bahwa aplikasi
     * spreadsheet bisa memecah kolomnya. Bug "seluruh baris masuk satu
     * kolom" lolos karena test-nya mengulang asumsi penulisnya sendiri.
     *
     * Pemisah koma ditulis langsung di sini. Kalau delimiter di service
     * diubah lagi, test ini harus GAGAL — itulah tujuannya.
     *
     * @return array<int, array<int, string>>
     */
    private function csvBaris(string $csv): array
    {
        // Buang BOM UTF-8 supaya perbandingan header tidak pernah gagal
        // karena urutan byte, bukan karena isi. `trim()` saja tidak cukup:
        // BOM adalah byte \xEF yang di luar rentang karakter whitespace.
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;

        $baris = array_map(
            static fn (string $row): array => str_getcsv($row, ','),
            array_filter(explode("\n", trim($csv))),
        );

        return [$baris[0], array_slice($baris, 1)];
    }

    /**
     * @return array{participants: int, graded: int, pending: int, average: ?float, highest: ?float, lowest: ?float}
     */
    private function statistik(): array
    {
        $service = app(ReportService::class);

        return $service->statistics($service->summaryFor($this->exam->refresh()));
    }

    /**
     * Sesi-sesi rekap untuk ujian default, dengan agregat `answers_ungraded`
     * yang dibutuhkan `ResultStatus::fromSession()`.
     *
     * @return Collection<int, ExamSession>
     */
    private function reports(?Exam $exam = null)
    {
        return app(ReportService::class)->summaryFor($exam ?? $this->exam->refresh());
    }

    /**
     * Jawaban uraian pada satu sesi — shortcut untuk test 3C yang semuanya
     * butuh satu baris jawaban dengan `is_correct` masih null.
     */
    private function uraian(ExamSession $sesi): StudentAnswer
    {
        return $sesi->answers()->where('question_id', $this->questions['q3']->id)->firstOrFail();
    }

    /**
     * Jalankan satu siklus nyata: mulai sesi -> jawab -> kumpulkan (yang
     * otomatis menjalankan auto-grading).
     *
     * @param  array<int, User>  $siswa
     * @param  array<string, string>  $jawaban  id butir => label/teks jawaban
     */
    private function selesai(array $siswa, array $jawaban, ?Exam $exam = null): ExamSession
    {
        $exam ??= $this->exam;
        $service = app(ExamSessionService::class);
        $peserta = $siswa === [] ? [User::factory()->siswa()->create(['name' => 'Budi Sepi'])] : $siswa;

        $sesi = $service->start($peserta[0], $exam);

        foreach ($jawaban as $id => $nilai) {
            $service->saveAnswer(
                $sesi,
                $this->questions[$id]->id,
                $nilai,
                false,
            );
        }

        return $service->submit($sesi);
    }

    /**
     * Sesi yang sengaja dibiarkan berjalan: `score` masih null.
     */
    private function belumSelesai(?Exam $exam = null): ExamSession
    {
        return app(ExamSessionService::class)->start(
            User::factory()->siswa()->create(['name' => 'Budi Berjalan']),
            $exam ?? $this->exam,
        );
    }

    private function soalPg(string $kunci): Question
    {
        return Question::factory()->create([
            'subject_id' => $this->subject->id,
            'text' => 'Pertanyaan pilihan ganda',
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
            'text' => 'Pertanyaan uraian',
            'default_points' => 10,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<int, string>|null  $soal  kunci soal yang dipakai; null = semua
     */
    private function buatUjian(User $pemilik, ?float $kkm, array $extra = [], ?array $soal = null): Exam
    {
        $exam = Exam::factory()->ongoing()->create([
            'subject_id' => $this->subject->id,
            'created_by' => $pemilik->id,
            'title' => 'Ulangan '.$pemilik->name.' '.fake()->unique()->numberBetween(1, 99999),
            'passing_score' => $kkm,
            ...$extra,
        ]);

        $paket = $soal === null
            ? array_values($this->questions)
            // `array_values` wajib: `$this->questions` memakai kunci string
            // ('q1', 'q2', ...) untuk alamat jawaban di `selesai()`, dan
            // `$index + 1` pada kunci string akan melempar TypeError.
            : array_map(fn (string $key): Question => $this->questions[$key], $soal);

        foreach ($paket as $index => $question) {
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
