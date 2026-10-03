<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * `ExamSession::scoreVisibleToStudent()` -- satu-satunya tempat yang
 * memutuskan boleh atau tidaknya angka nilai sampai ke siswa (PRD § 2F).
 *
 * Aturannya kecil, tapi tempatnya berbahaya: kalau tiap view memanggil
 * `$exam->show_score` sendiri-sendiri, dua halaman bisa diam-diam memakai
 * versi berbeda dari aturan yang sama. Test ini mengunci method-nya secara
 * langsung, supaya "aturannya benar" tidak hanya berarti "halaman yang
 * sekarang kebetulan memanggilnya".
 *
 * Yang diuji di sini adalah perilaku method-nya. Hasil yang benar-benar
 * sampai ke HTML diuji di
 * `tests/Feature/Exam/StudentScoreVisibilityTest.php`.
 */
class ExamSessionScoreVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_nilai_terlihat_saat_ujian_menampilkan_nilai(): void
    {
        $sesi = $this->sesi(['show_score' => true]);

        $this->assertTrue($sesi->scoreVisibleToStudent());
    }

    public function test_nilai_tidak_terlihat_saat_ujian_menahan_nilai(): void
    {
        $sesi = $this->sesi(['show_score' => false]);

        $this->assertFalse($sesi->scoreVisibleToStudent());
    }

    /**
     * Sesi tanpa relasi ujian harus aman dipanggil.
     *
     * Kolom `exam_id` di database tidak nullable, tapi instance model tetap
     * bisa dibangun dengan relasi yang sengaja dikosongkan -- dan method ini
     * wajib mengembalikan jawaban, bukan meledak dengan "call to a member on
     * null".
     *
     * Dipakai `setRelation('exam', null)`, bukan `unsetRelation()`:
     * `unsetRelation()` hanya menghapus cache, sehingga akses berikutnya
     * melakukan lazy load dan relasinya kembali terisi.
     */
    public function test_sesi_tanpa_ujian_aman_dipanggil(): void
    {
        $sesi = ExamSession::factory()->create();
        $sesi->setRelation('exam', null);

        $this->assertFalse($sesi->scoreVisibleToStudent());
    }

    /**
     * Select list yang lupa `show_score` tidak meledak -- dia justru
     * disembunyikan. Ini tepi yang paling berbahaya dari method ini, dan
     * bentuknya persis seperti bug nyata yang pernah terjadi di
     * `DashboardController::student()`.
     *
     * `with('exam:id')` tetap dianggap berhasil pemanggilannya, tapi
     * `show_score` tidak ada di hasil query, jadi atributnya `null` dan nilai
     * ikut hilang untuk semua siswa tanpa satu pun pesan error.
     *
     * Test ini mengunci tepi itu sebagai perilaku yang DIKETAHUI, sekaligus
     * mencatat aturan yang mengatasinya: setiap query yang memanggil
     * `scoreVisibleToStudent()` harus menyertakan `show_score` di select list
     * relasi `exam` -- dan `exam_id` di select list sesi.
     */
    public function test_select_terbatas_yang_lupa_show_score_tidak_melodak(): void
    {
        $sesi = $this->sesi(['show_score' => false]);

        $terbatas = ExamSession::query()
            ->with('exam:id')
            ->findOrFail($sesi->id);

        $this->assertFalse(
            $terbatas->scoreVisibleToStudent(),
            'Select list yang lupa show_score tidak boleh membuat method ini error.',
        );
    }

    /**
     * Method ini harus murni membaca atribut yang sudah di-eager-load.
     *
     * Kalau suatu saat berubah menyentuh relasi yang belum di-load, halaman
     * siswa berubah jadi N+1: satu query per sesi yang dirender.
     */
    public function test_tidak_memicu_query_tambahan(): void
    {
        $sesi = $this->sesi(['show_score' => true]);

        // Select terbatas + relasi terpasang, persis seperti yang dilakukan
        // EntryController dan DashboardController.
        $sesi = ExamSession::query()
            ->with('exam:id,show_score')
            ->findOrFail($sesi->id);

        DB::enableQueryLog();

        $sesi->scoreVisibleToStudent();

        $query = DB::getQueryLog();

        DB::disableQueryLog();

        $this->assertCount(0, $query, 'scoreVisibleToStudent() memicu query tambahan.');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function sesi(array $attributes): ExamSession
    {
        return ExamSession::factory()->create([
            'exam_id' => Exam::factory()->create($attributes)->id,
        ]);
    }
}
