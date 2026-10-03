<?php

declare(strict_types=1);

namespace Tests\Feature\Exam;

use App\Enums\SessionStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Visibilitas nilai ke siswa (PRD § 2F butir "Visibilitas Nilai").
 *
 * `exams.show_score` sudah ada sejak Fase 1 -- ada kolom, ada checkbox di
 * form, ada validasinya -- tapi tidak ada kode yang membacanya. Janji untuk
 * melengkapinya tercatat di empat tempat (`SessionController::submit()`,
 * `ExamGradingTest`, dan dua catatan di `tasklist.md`); test ini yang
 * menepatinya.
 *
 * Aturan yang dikunci di sini:
 *
 *  1. Angka nilai (`score`, `max_score`, persentase) tidak boleh sampai ke
 *     HTML siswa saat guru mematikan `show_score`.
 *  2. STATUS hasil tetap tampil -- Lulus/Remidial tidak ikut disembunyikan.
 *  3. Guru tetap melihat segalanya di rekap. `show_score` adalah saklar
 *     tampilan siswa, bukan hak akses.
 *  4. Yang disembunyikan hanya TAMPILANNYA. `score` di database harus utuh,
 *     karena angka itu yang dipakai guru untuk menentukan remedial.
 *  5. Sesi yang belum dinilai belum punya angka sama sekali, jadi tidak
 *     boleh menampilkan "Nilai belum dipublikasikan guru" -- kalimat itu
 *     akan berboh soal tidak adanya data.
 *
 * Yang dikunci adalah HASIL yang sampai ke HTML, bukan cara view
 * mencapainya. Kalau view ditulis ulang lewat jalur baru tapi angka tetap
 * bocor, test di sini tetap gagal.
 */
class StudentScoreVisibilityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Sentinel: skor 37 dari 100.
     *
     * Dipilih supaya ada dua bentuk yang harus absen dari HTML -- "37" sebagai
     * nilai berdiri sendiri, dan "37,0" sebagai persentase -- dan supaya
     * keduanya tidak mungkin muncul sebagai kebetulan.
     *
     * Pencocokan memakai `>37<` persis seperti `StudentVisibilityTest`,
     * karena bentuk bebas ikut cocok dengan token CSRF acak dan id sesi.
     */
    private const SKOR = 37;

    private const MAKS = 100;

    private User $siswa;

    private User $guru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->siswa = User::factory()->siswa()->create();
        $this->guru = User::factory()->guru()->create();
    }

    // -----------------------------------------------------------------
    // 1. Angka tidak bocor saat guru menahan publikasi
    // -----------------------------------------------------------------

    public function test_nilai_tidak_bocor_di_riwayat_saat_guru_menahan_publikasi(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => false]));

        $this->tanpaAngkaNilai(
            $this->actingAs($this->siswa)->get(route('student.exams')),
        );
    }

    public function test_rata_rata_tidak_bocor_di_dasbor_saat_guru_menahan_publikasi(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => false]));

        $this->tanpaAngkaNilai(
            $this->actingAs($this->siswa)->get(route('student.dashboard')),
        );
    }

    public function test_penjelasan_tampil_di_kedua_halaman_saat_nilai_disembunyikan(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => false]));

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Nilai belum dipublikasikan guru');

        $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Nilai belum dipublikasikan guru');
    }

    /**
     * Aturan semua-atau-tidak-satu pada kartu rata-rata.
     *
     * Kalau rata-rata tetap dihitung dari sesi yang nilainya dipublikasikan,
     * angkanya sendiri tidak bocor -- tapi siswa bisa menghitung selisihnya
     * karena tahu nilai ujian yang ditahan. Rata-rata karena itu ikut
     * disembunyikan begitu ada satu nilai yang ditahan.
     *
     * Kedua sesi bernilai 37/100, jadi "37,0%" yang muncul di dasbor hanya
     * bisa berasal dari nilai yang seharusnya ditahan.
     */
    public function test_satu_nilai_yang_ditahan_menahan_rata_rata_seluruhnya(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => false]));
        $this->sesiDinilai($this->ujian(['show_score' => true]));

        $response = $this->actingAs($this->siswa)->get(route('student.dashboard'));

        $response->assertOk()
            ->assertSee('Nilai belum dipublikasikan guru');

        $this->tanpaAngkaNilai($response);
    }

    // -----------------------------------------------------------------
    // 2. Angka tampil saat guru mempublikasikan
    // -----------------------------------------------------------------

    public function test_nilai_dan_persen_tampil_di_riwayat(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => true]));

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Nilai 37 dari 100 poin')
            ->assertSee('37,0%')
            ->assertDontSee('Nilai belum dipublikasikan guru');
    }

    public function test_rata_rata_tampil_di_dasbor(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => true]));

        $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('37,0%');
    }

    /**
     * Rata-rata harus dari PERSENTASE, bukan `score` mentah.
     *
     * Dua ujian dengan `max_score` berbeda jauh: 37/100 dan 74/200 sama-sama
     * 37,0%. Rata-rata `score` mentah akan menghasilkan 55,5 -- angka yang
     * tidak merepresentasikan apa pun karena poin paketnya tidak sama.
     */
    public function test_rata_rata_tidak_mencampur_ujian_berbeda_ukuran(): void
    {
        $this->sesiDinilai($this->ujian(['show_score' => true]));

        $sesiBesar = $this->sesiDinilai(
            $this->ujian(['show_score' => true]),
            poin: self::SKOR * 2,
            maks: self::MAKS * 2,
        );

        $this->actingAs($this->siswa)
            ->get(route('student.dashboard'))
            ->assertOk()
            // Rata-rata yang benar tetap 37,0%, bukan 55,5%.
            ->assertSee('37,0%')
            ->assertDontSee('55,5%');
    }

    // -----------------------------------------------------------------
    // 3. Status hasil tetap tampil walau angka disembunyikan
    // -----------------------------------------------------------------

    public function test_status_lulus_tetap_tampil_walau_angka_disembunyikan(): void
    {
        $this->sesiDinilai($this->ujian([
            'show_score' => false,
            'passing_score' => 30,
        ]));

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('data-result-status="lulus"', false)
            ->assertSee('Lulus');
    }

    public function test_status_remidial_tetap_tampil_walau_angka_disembunyikan(): void
    {
        $this->sesiDinilai($this->ujian([
            'show_score' => false,
            'passing_score' => 80,
        ]));

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('data-result-status="remidial"', false)
            ->assertSee('Remidial');
    }

    /**
     * `answers_ungraded` harus ikut ter-select di halaman siswa.
     *
     * Tanpa agregat itu `ResultStatus::fromSession()` salah baca dan sesi
     * beruraian yang belum dinilai tampil "Lulus" -- padahal penilaiannya
     * belum selesai. Badge dilated dengan atribut `data-result-status`
     * supaya test ini menguji badge, bukan kalimat lain di halaman yang
     * kebetulan memuat kata "Lulus".
     */
    public function test_uraian_yang_belum_dinilai_tidak_terbaca_lulus(): void
    {
        $this->sesiDinilai(
            $this->ujian(['show_score' => true, 'passing_score' => 30]),
            jawabanBelumDinilai: 1,
        );

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('data-result-status="awaiting_manual"', false)
            ->assertSee('Perlu Dinilai Manual')
            ->assertDontSee('data-result-status="lulus"', false);
    }

    // -----------------------------------------------------------------
    // 4. Sesi yang belum dinilai
    // -----------------------------------------------------------------

    public function test_sesi_berjalan_tidak_menampilkan_pesan_nilai_disembunyikan(): void
    {
        $this->sesi(['show_score' => false], SessionStatus::Ongoing);

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Sedang Berjalan')
            ->assertDontSee('Nilai belum dipublikasikan guru');
    }

    public function test_sesi_berjalan_tidak_menampilkan_angka_nilai(): void
    {
        $this->sesi(['show_score' => true], SessionStatus::Ongoing);

        $this->tanpaAngkaNilai(
            $this->actingAs($this->siswa)->get(route('student.exams')),
        );
    }

    // -----------------------------------------------------------------
    // 5. Guardrail: yang disembunyikan hanya tampilan, bukan data
    // -----------------------------------------------------------------

    public function test_nilai_tetap_utuh_di_database_walau_tidak_ditampilkan(): void
    {
        $sesi = $this->sesiDinilai($this->ujian(['show_score' => false]));

        $this->assertSame(self::SKOR.'.00', $sesi->refresh()->score);
        $this->assertSame(self::MAKS.'.00', $sesi->max_score);
    }

    /**
     * `show_score` adalah saklar TAMPILAN, bukan hak akses.
     *
     * Guru harus tetap melihat angka lengkap di rekap -- kalau ikut
     * tersembunyi, guru tidak punya dasar untuk menentukan remedial dan
     * kolom `passing_score` jadi tidak berguna.
     */
    public function test_rekap_guru_tidak_terpengaruh_show_score(): void
    {
        $exam = $this->ujian(['show_score' => false]);
        $this->sesiDinilai($exam);

        $this->actingAs($this->guru)
            ->get(route('reports.show', $exam))
            ->assertOk()
            ->assertSee('37 / 100')
            ->assertDontSee('Nilai belum dipublikasikan guru');
    }

    /**
     * Nilai milik siswa lain tidak boleh bocor. `show_score` yang longgar
     * tidak boleh mengubah siapa saja yang boleh melihat nilai siapa.
     */
    public function test_nilai_siswa_lain_tidak_bocor(): void
    {
        $exam = $this->ujian(['show_score' => true]);
        $this->sesiDinilai($exam);

        ExamSession::factory()->create([
            'user_id' => User::factory()->siswa()->create()->id,
            'exam_id' => $exam->id,
            'status' => SessionStatus::Submitted,
            'score' => 99,
            'max_score' => self::MAKS,
        ]);

        $response = $this->actingAs($this->siswa)->get(route('student.exams'));

        $response->assertOk();

        /*
         * Bentuk di bawah, bukan angka polos "99".
         *
         * Assert angka polos di seluruh HTML ternyata rapuh: halaman menyisipkan
         * URL font dari Vite dev server, dan hash-nya sewaktu-waktu bisa memuat
         * "99" (`.../fonts/784399051a9c4159.woff`). Test ini pernah gagal karena
         * isi URL aset, bukan karena nilai benar-benar bocor -- persis kelas
         * rapuh yang sama dengan helper CSV yang dulu mem-parse dengan delimiter
         * miliknya sendiri.
         *
         * Yang dikunci justru bentuk yang HANYA muncul kalau nilai bocor:
         * kalimat "Nilai 99 dari 100 poin" dan persentase "99,0%".
         */
        $html = preg_replace('/\s+/', '', $response->getContent()) ?? '';

        $this->assertStringNotContainsString('Nilai99dari', $html);
        $this->assertStringNotContainsString('99,0%', $html);
    }

    /**
     * Halaman nilai siswa harus tetap bisa dibuka walau ujiannya sudah
     * ditutup atau dihapus dari daftar terbuka -- nilai adalah hasil, bukan
     * tawaran yang kedaluwarsa.
     */
    public function test_riwayat_tetap_menampilkan_nilai_walau_ujian_tidak_lagi_terbuka(): void
    {
        $exam = $this->ujian(['show_score' => true]);

        Exam::query()->whereKey($exam->id)->update([
            'start_time' => now()->subDays(10),
            'end_time' => now()->subDays(9),
        ]);

        $this->sesiDinilai($exam);

        $this->actingAs($this->siswa)
            ->get(route('student.exams'))
            ->assertOk()
            ->assertSee('Nilai 37 dari 100 poin')
            ->assertSee('37,0%');
    }

    // -----------------------------------------------------------------
    // Helper
    // -----------------------------------------------------------------

    /**
     * Assert angka nilai tidak ada sebagai nilai berdiri sendiri di HTML.
     */
    private function tanpaAngkaNilai(TestResponse $response): void
    {
        $response->assertOk();

        $html = preg_replace('/\s+/', '', $response->getContent()) ?? '';

        $this->assertStringNotContainsString(
            '>'.self::SKOR.'<',
            $html,
            'Nilai bocor ke halaman siswa sebagai nilai berdiri sendiri.',
        );

        // Persentase: bentuk "37" saja sudah menangkap poin, bentuk ini
        // menangkap versi yang sudah diformat dan sudah diratakan spasi.
        $this->assertStringNotContainsString(
            '37,0%',
            $html,
            'Persentase nilai bocor ke halaman siswa.',
        );

        // Poin yang sudah dirakit jadi kalimat ("Nilai 37 dari 100 poin")
        // adalah kebocoran yang paling mungkin, karena ia keluar sebagai teks
        // dan tidak pernah menjadi isi tag angka.
        $this->assertStringNotContainsString(
            'Nilai37dari',
            $html,
            'Baris nilai bocor ke halaman siswa.',
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function ujian(array $attributes = []): Exam
    {
        return Exam::factory()->create(array_merge([
            'created_by' => $this->guru->id,
            'title' => 'Ujian Visibilitas',
            'passing_score' => 70,
        ], $attributes));
    }

    /**
     * Sesi milik siswa yang sedang login.
     *
     * `last_heartbeat_at` diisi karena `EntryController::index()` memanggil
     * `closeIdleSessions()` sebagai jaring pengaman, dan sesi Ongoing tanpa
     * heartbeat dianggap mati langsung ditutup jadi `AutoSubmitted` -- lengkap
     * dengan auto-grading yang mengubah `score` dari null jadi angka.
     */
    private function sesi(array $attributes, SessionStatus $status): ExamSession
    {
        return ExamSession::factory()->create([
            'user_id' => $this->siswa->id,
            'exam_id' => $this->ujian($attributes)->id,
            'status' => $status,
            'last_heartbeat_at' => now(),
            'score' => null,
            'max_score' => self::MAKS,
        ]);
    }

    /**
     * Sesi final yang SUDAH dinilai.
     *
     * `jawabanBelumDinilai` menambah satu baris `student_answers` dengan
     * `is_correct` null, yaitu bentuk uraian yang menunggu penilaian guru.
     * Hitungan `answers_ungraded` yang dibaca `ResultStatus` berasal dari
     * baris seperti itu.
     */
    private function sesiDinilai(
        Exam $exam,
        float $poin = self::SKOR,
        float $maks = self::MAKS,
        int $jawabanBelumDinilai = 0,
    ): ExamSession {
        $sesi = ExamSession::factory()->create([
            'user_id' => $this->siswa->id,
            'exam_id' => $exam->id,
            'status' => SessionStatus::Submitted,
            'score' => $poin,
            'max_score' => $maks,
        ]);

        for ($i = 0; $i < $jawabanBelumDinilai; $i++) {
            StudentAnswer::factory()->create([
                'session_id' => $sesi->id,
                'is_correct' => null,
                'score' => null,
            ]);
        }

        return $sesi;
    }
}
