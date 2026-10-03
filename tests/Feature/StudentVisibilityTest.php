<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ViolationType;
use App\Models\ExamSession;
use App\Models\User;
use App\Models\Violation;
use App\Services\ExamSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Keputusan "siswa tidak diberi tahu tentang pelanggaran" (PRD § 2B).
 *
 * Selama 1B2 angka sisa batas pelanggaran dihapus dari ruang ujian saja.
 * Test ini mengunci bahwa keputusan itu berlaku di SELURUH halaman siswa,
 * bukan cuma ruang ujian -- karena dua jalur lain ternyata masih
 * membocokkannya:
 *
 *  1. Dasbor siswa punya kartu "Total Pelanggaran" yang warnanya merah
 *     begitu jumlahnya naik.
 *  2. "Riwayat Ujian Saya" di halaman Ujian Tersedia menulis
 *     "N pelanggaran" per sesi -- termasuk sesi yang SEDANG BERJALAN,
 *     jadi siswa bisa memantau angka itu naik sendiri tanpa masuk ruang
 *     ujian sama sekali.
 *
 * Yang dikunci di sini adalah hasil yang sampai ke HTML, bukan cara
 * viewnya mencapainya. Kalau suatu saat view ditulis ulang dan angka itu
 * bocor lagi lewat jalur baru, test ini tetap gagal.
 *
 * Test yang sengaja TIDAK di sini: ruang ujian sendiri sudah punya
 * penguncinya di ExamEntryTest (sub-tahap 1B2).
 */
class StudentVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Angka yang dipilih jauh dari nilai wajar yang bisa muncul tidak
     * sengaja di HTML (jumlah soal, durasi, jam). Kalau view menulis
     * angka ini mentah, test gagal. Kalau hanya labelnya yang hilang tapi
     * angkanya bocor, test ini juga gagal -- itu titik sebenarnya.
     *
     * Batas kolom `violation_count` adalah `unsignedTinyInteger` (0-255),
     * jadi angka sentinel tidak bisa dibuat panjang seperti "373737" yang
     * hampir pasti tidak akan muncul sebagai kebetulan. Karena itu
     * pencocokannya dibuat ketat: lihat `tanpaAngkaPelanggaran()`.
     */
    private const JUMLAH = 37;

    private User $siswa;

    private ExamSession $sesi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siswa = User::factory()->siswa()->create();

        $this->sesi = ExamSession::factory()->create([
            'user_id' => $this->siswa->id,
            'violation_count' => self::JUMLAH,
        ]);
    }

    /**
     * Pastikan angka jumlah pelanggaran tidak bocor sebagai nilai berdiri
     * sendiri di halaman siswa.
     *
     * Dua penyesuaian supaya assertion ini benar-benar menguji aturan
     * "angka tidak bocor", bukan sekadar kebetulan:
     *
     *  1. Spasi diratakan. Blade menata angka di baris baru, jadi
     *     `<dd>\n  37\n</dd>` tidak pernah menghasilkan ">37<" apa adanya.
     *
     *  2. Dicocokkan sebagai ">37<", bukan sebagai potongan "37" bebas.
     *     Bentuk bebas ikut cocok dengan token CSRF acak, id sesi, dan
     *     jam seperti "07:37" — sehingga test bisa gagal tanpa ada
     *     kebocoran yang sebenarnya. Bentuk ">37<" tetap menangkap
     *     kebocoran nyata karena nilai yang dirender sebagai isi tag
     *     selalu dikapit tanda sudut, dan angka lain di halaman ini
     *     selalu diikuti satuan ("37 soal", "45 menit") atau tanggal.
     */
    private function tanpaAngkaPelanggaran(TestResponse $response): void
    {
        $response->assertOk();

        $html = preg_replace('/\s+/', '', $response->getContent()) ?? '';

        $this->assertStringNotContainsString(
            '>'.self::JUMLAH.'<',
            $html,
            'Jumlah pelanggaran bocor ke halaman siswa sebagai nilai berdiri sendiri.',
        );
    }

    public function test_dasbor_siswa_tidak_menampilkan_jumlah_pelanggaran(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('student.dashboard'));

        // Label dihapus dulu: menyembunyikan label saja tidak cukup.
        $response->assertDontSee('Total Pelanggaran');

        $this->tanpaAngkaPelanggaran($response);
    }

    public function test_riwayat_ujian_siswa_tidak_menampilkan_jumlah_pelanggaran(): void
    {
        $response = $this->actingAs($this->siswa)->get(route('student.exams'));

        $response->assertDontSee('pelanggaran');

        $this->tanpaAngkaPelanggaran($response);
    }

    /**
     * Guardrail: yang disembunyikan adalah TAMPILANNYA, bukan datanya.
     *
     * Kalau suatu saat ada yang "menyelesaikan" masalah ini dengan
     * menghapus baris `violations` atau me-nolkan `violation_count`,
     * laporan pengawas di Fase 3 jadi tidak punya apa-apa untuk
     * ditampilkan -- dan produk ini justru dibangun untuk Roundtable
     * pengawas. Data harus tetap lengkap di server.
     */
    public function test_data_pelanggaran_tetap_lengkap_di_server_walau_tidak_ditampilkan(): void
    {
        $service = app(ExamSessionService::class);

        // Pelanggaran berbobot 1 supaya counter-nya benar-benar bergerak.
        $service->logViolation($this->sesi, ViolationType::TabSwitch, 'Uji coba');

        $this->assertSame(self::JUMLAH + 1, $this->sesi->refresh()->violation_count);
        $this->assertSame(1, Violation::query()->count());

        // ...dan tetap tidak muncul di halaman siswa mana pun.
        $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertDontSee('Total Pelanggaran');

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertDontSee('pelanggaran');
    }

    /**
     * Kartu-kartu yang tersisa harus tetap utuh -- menghapus stat
     * "Total Pelanggaran" tidak boleh menyeret statistik lain ikut hilang.
     */
    public function test_statistik_lain_di_dasbor_siswa_tetap_utuh(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Ujian Tersedia')
            ->assertSee('Sedang Berlangsung')
            ->assertSee('Sudah Selesai')
            ->assertSee('Rata-rata Nilai')
            ->assertSee('Riwayat Terakhir');
    }
}
