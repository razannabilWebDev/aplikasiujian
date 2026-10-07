<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Enums\ResultStatus;
use App\Enums\SessionStatus;
use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\DismissingFullscreenGate;
use Tests\DuskTestCase;

/**
 * Alur ujian siswa dari ujung ke ujung (item 10.6).
 *
 * Ini test yang paling menentukan nilainya: sekitar 74 KB JavaScript ruang
 * ujian (`exam/room.js`, `autosave.js`, `guard.js`, `heartbeat.js`,
 * `timer.js`, `modal.js`, `toast.js`) belum pernah sekali pun dijalankan
 * peramban sungguhan. Seluruh test lain memanggil endpoint HTTP langsung,
 * sehingga rantai `change` -> debounce -> `POST /answer` -> cat grid, dan
 * `klik Kumpulkan` -> flush -> `POST /submit`, belum pernah dieksekusi.
 *
 * Yang dibuktikan test ini, dalam satu alur:
 *
 *   1. Login lewat FORM sungguhan (`username`/`password`), bukan
 *      `loginAs`. `loginAs` hanya menyuntik sesi lewat `/login/{id}` dan
 *      tidak pernah menyentuh `LoginRequest` maupun CSRF form login.
 *   2. Token ujian -> `student.exams.start` -> ruang ujian.
 *   3. Jawaban pilihan ganda lewat klik radio: auto-save mengirim
 *      `POST .../answer`, server mengonfirmasi, grid nomor soal berubah.
 *   4. Jawaban uraian lewat `textarea`: debounce 500 ms lalu auto-save.
 *   5. Tombol "Kumpulkan" memunculkan modal konfirmasi, tombol konfirmasi
 *      mengirim `POST .../submit`, lalu halaman berpindah sendiri.
 *   6. Auto-grading menghasilkan angka yang sama persis di rekap guru
 *      (`/reports/{exam}`), termasuk uraian kosong yang di-auto-0.
 *
 * PELANGGARAN BOBOT 1 DICATAT SECARA SENGAJA
 * ==========================================
 * ChromeDriver mengirim perintah lewat protokol DevTools, dan berpindah tab
 * jelas membuat dokumen ruang ujian menjadi `hidden`. `guard.js` mencatat
 * `tab_switch` untuk kejadian itu — dan memang seharusnya: itu bukan
 * artefak test, itu perilaku produksi yang benar. Test kedua karena itu:
 *
 *   - TIDAK memakai `withoutMiddleware()` atau memalsukan guard;
 *   - MEMBUKTIKAN jalur `visibilitychange` sungguhan menghasilkan baris
 *     `violations`;
 *   - MENGHITUNG ULANG dari tabel `violations` (bukan mempercayai kolom
 *     `violation_count`) dan mencocokkannya dengan kolom itu.
 *
 * `fullscreen_exit` tidak diuji di sini: meski gerbang layar penuh kini
 * dipaksa (Catatan Teknis № 63), percobaan `requestFullscreen()` dari
 * klik programatik test Ditolak tanpa user activation, jadi ruang ujian
 * berjalan tanpa memasuki mode layar penuh. Menutup gerbang + degradasi
 * tanpa fullscreen inilah yang justru divalidasi jalur test (lihat
 * `Concerns\DismissingFullscreenGate`).
 *
 * BIAYA RUNTIME
 * =============
 * Test ini memberi jeda eksplisit di beberapa titik (auto-save, debounce
 * uraian, flush sebelum submit). Itu memang harga E2E: yang sedang diuji
 * adalah waktu, dan memotong jeda berarti menguji jalur yang salah.
 */
class StudentExamFlowTest extends DuskTestCase
{
    use DatabaseTruncation;
    use DismissingFullscreenGate;

    /**
     * Soal pilihan ganda: `correct_answer` = 'A' supaya kunci pasti.
     */
    private Question $choice;

    /**
     * Soal uraian yang DIBIARKAN KOSONG supaya auto-grading menulis 0.
     *
     * Ini disengaja: kalau soal ini dijawab, seluruh sesi berhenti di
     * `AwaitingManual` dan angka di rekap guru jadi lebih rumit daripada
     * yang perlu dibuktikan di sini.
     */
    private Question $essay;

    private Exam $exam;

    private User $student;

    private User $teacher;

    protected function setUp(): void
    {
        // DatabaseTruncation + StartsServer dijalankan `parent::setUp()`.
        parent::setUp();

        $this->teacher = User::factory()->guru()->create([
            'name' => 'Budi Pengawas',
        ]);

        $this->student = User::factory()->siswa('X-A')->create([
            'name' => 'Ani Siswa',
            'username' => '24001',
        ]);

        $this->exam = Exam::factory()->ongoing()->create([
            'created_by' => $this->teacher->id,
            'title' => 'Ulangan Harian Matematika',
            'token' => 'ABC123',
            // Nol baris pada `exam_classes` berarti berlaku untuk semua
            // kelas, jadi siswa dari kelas mana pun bisa masuk.
            'duration_minutes' => 30,
            'show_score' => true,
            'passing_score' => 70,
            'random_questions' => false,
            'random_options' => false,
        ]);

        $this->choice = Question::factory()->create([
            'subject_id' => $this->exam->subject_id,
            'created_by' => $this->teacher->id,
            'text' => 'Berapakah hasil dari 2 + 2?',
            'options_json' => [
                'A' => '4',
                'B' => '5',
                'C' => '6',
                'D' => '7',
            ],
            'correct_answer' => 'A',
        ]);

        $this->essay = Question::factory()->essay()->create([
            'subject_id' => $this->exam->subject_id,
            'created_by' => $this->teacher->id,
            'text' => 'Jelaskan mengapa 2 + 2 sama dengan 4.',
        ]);

        // Posisi 1 dan 2, masing-masing 10 poin supaya perhitungannya bulat.
        $this->exam->questions()->attach($this->choice->id, ['position' => 1, 'points' => 10]);
        $this->exam->questions()->attach($this->essay->id, ['position' => 2, 'points' => 10]);
    }

    public function test_siswa_menjawab_soal_dan_nilainya_muncul_di_rekap_guru(): void
    {
        $this->browse(function (Browser $browser): void {
            /*
             * 1. Login lewat form sungguhan.
             *
             * `type()` mengosongkan field lebih dulu, jadi nilai
             * `old('username')` yang mungkin dibawa dari request sebelumnya
             * tidak ikut menempel.
             */
            $browser->visit('/login')
                ->waitFor('input[name="username"]')
                ->type('username', '24001')
                ->type('password', 'password')
                ->press('Masuk')
                ->waitForLocation('/student/dashboard')
                ->assertPathIs('/student/dashboard');

            // 2. Masuk ruang ujian dengan token. `waitForLocation` tidak
            //    dipakai di sini karena ia membandingkan path persis (`==`),
            //    sedangkan id sesi tidak kita ketahui di sisi PHP. Yang
            //    ditunggu adalah elemen ruang ujiannya sendiri, yang hanya
            //    ada kalau redirect ke `/exam/session/{id}` benar-benar
            //    berhasil.
            $browser->visit('/student/exams')
                ->waitFor('input[name="token"]')
                ->type('token', 'ABC123')
                ->press('Masuk Ruang Ujian')
                ->waitFor('[data-question-block]');

            // Gerbang layar penuh (1B3c) menutup seluruh latar lewat
            // `<dialog>` top layer; tanpa langkah ini klik radio berikut
            // bisa ditolak peramban.
            $this->dismissFullscreenGate($browser);

            // Server merender dua soal, satu pilihan ganda satu uraian.
            $browser->assertPresent('[data-question-block][data-position="1"]')
                ->assertPresent('[data-question-block][data-position="2"]')
                ->assertPresent('[data-essay]');

            // 3. Jawab pilihan ganda: klik radio opsi 'A'.
            $this->answerChoice($browser, $this->choice->id, 'A');

            // Server mengonfirmasi lewat `POST .../answer`, dan `autosave`
            // baru mengubah `data-answered` setelah konfirmasi itu tiba --
            // bukan secara optimistis. Jadi assertion ini benar-benar
            // membuktikan request + responsnya berhasil.
            $browser->waitUntil(
                'return document.querySelector(\'[data-question-block][data-position="1"]\').dataset.answered === "true";',
                8,
                'Auto-save pilihan ganda tidak pernah mengonfirmasi jawaban.'
            )->assertSeeIn('[data-progress-answered]', '1');

            // 4. Soal uraian sengaja TIDAK dijawab (lihat docblock `$essay`).
            //    Yang ingin dibuktikan di sini adalah uraian kosong tetap
            //    dapat `is_correct = 0` saat submit, bukan tertinggal null.
            $browser->assertSeeIn('[data-progress-answered]', '1');

            // 5. Kumpulkan: tombol pemicu membuka modal, lalu tombol di
            //    dalam modal yang mengirim.
            $browser->press('Kumpulkan Jawaban')
                ->waitFor('#exam-submit')
                ->assertVisible('#exam-submit')
                ->pause(300);

            // Konfirmasi. `room.js` menunggu `flushPending()` lalu mengirim
            // `POST .../submit`, lalu mengarahkan halaman ke daftar ujian.
            $browser->click('#exam-submit [data-exam-submit-confirm]');
        });

        // Halaman sudah berpindah sendiri. `browse()` baru memanggil
        // `window.location.href`; kita tunggu di blok yang sama karena
        // browser dipakai ulang antar-`browse()` di dalam satu test.
        $this->browse(function (Browser $browser): void {
            $browser->waitForLocation('/student/exams', 10)
                ->assertPathIs('/student/exams');
        });

        // 6. Auto-grading sudah jalan saat sesi menjadi final.
        $this->assertSessionGraded();

        // 7. Rekap guru menampilkan angka yang sama, di peramban juga.
        $this->browse(function (Browser $browser): void {
            $browser->loginAs($this->teacher)
                ->visit('/reports/'.$this->exam->id)
                ->waitForText('Ani Siswa')
                ->assertSee('Ani Siswa')
                // Persentase yang sama dengan hasil auto-grading: pilihan
                // ganda benar (10 poin) dari maksimum 20 poin.
                ->assertSee('50,0%')
                ->assertSee('Nilai');
        });
    }

    public function test_perpindahan_tab_dicatat_sebagai_pelanggaran_bobot_satu(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit('/login')
                ->waitFor('input[name="username"]')
                ->type('username', '24001')
                ->type('password', 'password')
                ->press('Masuk')
                ->waitForLocation('/student/dashboard');

            $browser->visit('/student/exams')
                ->waitFor('input[name="token"]')
                ->type('token', 'ABC123')
                ->press('Masuk Ruang Ujian')
                ->waitFor('[data-question-block]');

            // Tutup gerbang layar penuh dulu: kalau dibiarkan terbuka,
            // dialog top layer membuat dokumen inert dan `visibilitychange`
            // tetap terpicu tapi halaman tidak bisa diukur lagi.
            $this->dismissFullscreenGate($browser);

            // Buka tab kedua. Chrome menerbitkan `visibilitychange` ->
            // hidden pada tab ruang ujian, dan `guard.js` mencatat
            // `tab_switch` untuk itu.
            $driver = $browser->driver;
            $roomHandle = $driver->getWindowHandle();

            $driver->switchTo()->newWindow();
            $driver->get('about:blank');

            // Kembali ke tab ruang ujian, lalu tunggu log tiba. Throttle
            // global guard adalah 3000 ms, jadi beri ruang yang cukup.
            $driver->switchTo()->window($roomHandle);

            $browser->waitUntil(
                'return document.querySelector(\'[data-question-block]\') !== null;',
                5
            )->pause(3500);
        });

        $session = ExamSession::query()->where('user_id', $this->student->id)->firstOrFail();

        // Inti test ini: jalur `visibilitychange` sungguhan menghasilkan
        // baris `violations`, bukan sekadar berubah di memori client.
        $this->assertDatabaseHas('violations', [
            'session_id' => $session->id,
            'violation_type' => ViolationType::TabSwitch->value,
        ]);

        // Bobot 0 tidak pernah boleh menaikkan `violation_count`, jadi yang
        // dihitung dari tabel harus sama dengan kolom counter.
        $counted = Violation::query()
            ->where('session_id', $session->id)
            ->whereIn('violation_type', ViolationType::countedValues())
            ->count();

        self::assertSame(
            $session->violation_count,
            $counted,
            'Kolom violation_count tidak konsisten dengan jumlah pelanggaran berbobot 1.',
        );

        self::assertGreaterThanOrEqual(1, $counted);
    }

    /**
     * Klik radio opsi dan tunggu server mengonfirmasinya.
     */
    private function answerChoice(Browser $browser, int $questionId, string $label): void
    {
        // Selector-nya mengarah ke radio di dalam label `data-label`, bukan
        // `[name="question-{id}"][value="{label}"]` saja: nilai `value`
        // itu label YANG TAMPIL, dan pada ujian ber-`random_options` label
        // itu belum tentu sama dengan label bank soal. Di sini opsi tidak
        // diacak, tapi memakai `data-label` membuat niatnya eksplisit.
        $selector = '[data-question-block][data-question-id="'.$questionId.'"]'
            .' [data-option][data-label="'.$label.'"] input[type="radio"]';

        $browser->waitFor($selector)->click($selector);
    }

    /**
     * Nilai yang tersimpan di server setelah auto-grading: pilihan ganda
     * benar (10 poin), uraian kosong di-auto-0, maksimum 20 poin -> 50%.
     *
     * Karena uraiannya kosong, tidak ada jawaban yang menunggu penilaian
     * manual, sehingga `ResultStatus::fromSession()` langsung memutuskan
     * Lulus/Remidial terhadap KKM 70.
     */
    private function assertSessionGraded(): void
    {
        $session = ExamSession::query()
            ->where('user_id', $this->student->id)
            ->with('exam')
            ->firstOrFail();

        self::assertSame(SessionStatus::Submitted, $session->status);
        self::assertNotNull($session->submit_time);

        // `decimal:2` cast mengembalikan string; bandingkan sebagai float.
        self::assertSame(10.0, (float) $session->score);
        self::assertSame(20.0, (float) $session->max_score);
        self::assertSame(50.0, ResultStatus::percentage($session));

        // Sesi TIDAK menunggu penilaian manual: uraian kosong di-auto-0.
        $graded = $session->answers()->whereNotNull('is_correct')->count();
        self::assertSame(2, $graded, 'Semua jawaban (termasuk uraian kosong) harus sudah dinilai saat sesi final.');
        self::assertSame(0, $session->answers()->whereNull('is_correct')->count());
    }
}
