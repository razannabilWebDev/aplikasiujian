<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ViolationType;
use App\Models\ExamSession;
use App\Models\User;
use App\Models\Violation;
use App\Services\ExamSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_dasbor_siswa_tidak_menampilkan_jumlah_pelanggaran(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertDontSee('Total Pelanggaran')
            // Angka mentah ikut dikunci: menghapus label saja tidak cukup.
            ->assertDontSee((string) self::JUMLAH);
    }

    public function test_riwayat_ujian_siswa_tidak_menampilkan_jumlah_pelanggaran(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertDontSee('pelanggaran')
            ->assertDontSee((string) self::JUMLAH);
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
