<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\DismissingFullscreenGate;
use Tests\DuskTestCase;

/**
 * Verifikasi browser sungguhan untuk tombol Back (navigation.js + back-guard.js).
 *
 * Yang diuji di sini hanya perilaku yang tidak bisa dibuktikan unit test DOM:
 *
 *   1. Halaman biasa dimuat ulang saat kembali (state DOM lama tidak dipakai).
 *   2. Ruang ujian menahan Back, memuat ulang halaman, tetap di soal yang
 *      sama, dan jawaban yang sudah tersimpan masih terpilih.
 *   3. Setelah sesi final (submit), penjaga dilepas sehingga Back tidak
 *      membawa siswa kembali ke ruang ujian aktif.
 *
 * bfcache spesifik tidak bisa dipaksa secara portabel lewat WebDriver. Test
 * ini memakai penanda DOM: kalau halaman tidak di-reload, penanda masih ada
 * setelah Back. Di browser yang tidak memakai bfcache, penanda juga hilang
 * karena memang ada navigasi baru -- hasil produknya tetap benar.
 */
class BackNavigationTest extends DuskTestCase
{
    use DatabaseTruncation;
    use DismissingFullscreenGate;

    private User $student;

    private Exam $exam;

    private Question $firstQuestion;

    private Question $secondQuestion;

    protected function setUp(): void
    {
        parent::setUp();

        $teacher = User::factory()->guru()->create([
            'name' => 'Guru Verifikasi Back',
        ]);

        $this->student = User::factory()->siswa('X-A')->create([
            'name' => 'Siswa Verifikasi Back',
            'username' => '25001',
        ]);

        $this->exam = Exam::factory()->ongoing()->create([
            'created_by' => $teacher->id,
            'title' => 'Ujian Verifikasi Back',
            'token' => 'BACK01',
            'duration_minutes' => 30,
            'random_questions' => false,
            'random_options' => false,
        ]);

        $this->firstQuestion = Question::factory()->create([
            'subject_id' => $this->exam->subject_id,
            'created_by' => $teacher->id,
            'text' => 'Soal pertama untuk verifikasi tombol Back.',
            'options_json' => [
                'A' => 'Satu',
                'B' => 'Dua',
                'C' => 'Tiga',
                'D' => 'Empat',
            ],
            'correct_answer' => 'A',
        ]);

        $this->secondQuestion = Question::factory()->create([
            'subject_id' => $this->exam->subject_id,
            'created_by' => $teacher->id,
            'text' => 'Soal kedua untuk verifikasi tombol Back.',
            'options_json' => [
                'A' => 'Satu',
                'B' => 'Dua',
                'C' => 'Tiga',
                'D' => 'Empat',
            ],
            'correct_answer' => 'B',
        ]);

        $this->exam->questions()->attach($this->firstQuestion->id, [
            'position' => 1,
            'points' => 10,
        ]);
        $this->exam->questions()->attach($this->secondQuestion->id, [
            'position' => 2,
            'points' => 10,
        ]);
    }

    public function test_halaman_biasa_direload_saat_kembali(): void
    {
        $this->browse(function (Browser $browser): void {
            $examsUrl = route('student.exams');

            $browser->loginAs($this->student)
                ->visit('/student/dashboard')
                ->waitFor('a[href="'.$examsUrl.'"]')
                // State DOM yang hanya ada di dokumen lama. Kalau Back
                // memakai bfcache tanpa reload, penanda ini masih ada.
                ->script('document.body.dataset.backMarker = "ada";');

            $browser->click('a[href="'.$examsUrl.'"]')
                ->waitForLocation('/student/exams')
                ->assertPathIs('/student/exams');

            $browser->back()
                ->waitForLocation('/student/dashboard')
                ->waitUntil(
                    'return document.body.dataset.backMarker === undefined;',
                    8,
                    'Halaman dashboard tidak dimuat ulang setelah tombol Back.'
                )
                ->assertPathIs('/student/dashboard')
                ->assertSee('Dasbor');
        });
    }

    public function test_back_di_ruang_ujian_menahan_siswa_dan_mempertahankan_soal_jawaban(): void
    {
        $sessionId = null;

        $this->browse(function (Browser $browser) use (&$sessionId): void {
            $this->enterExam($browser);

            $sessionId = ExamSession::query()
                ->where('user_id', $this->student->id)
                ->value('id');

            $this->assertNotNull($sessionId);

            $this->answerChoice($browser, $this->firstQuestion->id, 'A');

            $browser->waitUntil(
                'return document.querySelector(\'[data-question-block][data-position="1"]\').dataset.answered === "true";',
                8,
                'Auto-save pilihan ganda tidak pernah mengonfirmasi jawaban.'
            );

            // Pindah ke soal 2. Hash diperbarui lewat replaceState, jadi
            // tidak menambah entry history.
            $browser->click('[data-exam-nav][data-position="2"]')
                ->waitUntil('return window.location.hash === "#q2";', 5);

            // Penanda yang hanya hilang kalau dokumen benar-benar di-reload.
            $browser->script('document.body.dataset.backMarker = "ada";');

            $browser->back();

            $browser->waitUntil(
                'return document.body.dataset.backMarker === undefined;',
                10,
                'Ruang ujian tidak dimuat ulang setelah tombol Back.'
            );

            // Tunggu soal 2, bukan `[data-question-block]` generik: blok
            // pertama (soal 1) sengaja berkelas `hidden` setelah reload,
            // sehingga `waitFor` akan menunggu elemen yang tidak tampil.
            $browser->waitFor('[data-question-block][data-position="2"]')
                ->assertPathBeginsWith('/exam/session/')
                ->assertFragmentIs('q2')
                ->assertScript(
                    'return !document.querySelector(\'[data-question-block][data-position="2"]\').classList.contains("hidden");'
                )
                ->assertScript(
                    'return document.querySelector(\'[data-question-block][data-position="1"]\').classList.contains("hidden");'
                );

            $choiceSelector = $this->choiceSelector($this->firstQuestion->id, 'A');

            $browser->assertScript(
                'return document.querySelector('.json_encode($choiceSelector).').checked === true;'
            );
        });

        $this->assertNotNull($sessionId);
        $this->assertDatabaseHas('exam_sessions', [
            'id' => $sessionId,
            'user_id' => $this->student->id,
        ]);
    }

    public function test_back_setelah_submit_tidak_kembali_ke_ruang_ujian_aktif(): void
    {
        $sessionId = null;

        $this->browse(function (Browser $browser) use (&$sessionId): void {
            $this->enterExam($browser);

            $sessionId = ExamSession::query()
                ->where('user_id', $this->student->id)
                ->value('id');

            $this->assertNotNull($sessionId);

            $this->answerChoice($browser, $this->firstQuestion->id, 'A');

            $browser->waitUntil(
                'return document.querySelector(\'[data-question-block][data-position="1"]\').dataset.answered === "true";',
                8,
                'Auto-save pilihan ganda tidak pernah mengonfirmasi jawaban.'
            );

            $browser->press('Kumpulkan Jawaban')
                ->waitFor('#exam-submit')
                ->assertVisible('#exam-submit')
                ->pause(300)
                ->click('#exam-submit [data-exam-submit-confirm]');

            $browser->waitForLocation('/student/exams', 10)
                ->assertPathIs('/student/exams');

            // Guard sudah dilepas setelah submit. Back boleh keluar, tetapi
            // server tidak boleh membiarkan siswa kembali ke room aktif.
            $browser->back()
                ->waitUntil(
                    "return window.location.pathname !== '/exam/session/{$sessionId}';",
                    10,
                    'Back setelah submit masih menampilkan ruang ujian aktif.'
                );

            $path = (string) parse_url($browser->driver->getCurrentURL(), PHP_URL_PATH);

            $this->assertNotSame(
                '/exam/session/'.$sessionId,
                $path,
                'Back setelah submit membawa siswa kembali ke ruang ujian.'
            );

            $this->assertTrue(
                $path === '/student/exams' || str_ends_with($path, '/locked'),
                'Back setelah submit harus berakhir di daftar ujian atau halaman kunci; path: '.$path
            );
        });

        $this->assertNotNull($sessionId);
    }

    /**
     * Login sebagai siswa, masuk ujian lewat token, dan tutup gerbang fullscreen.
     */
    private function enterExam(Browser $browser): void
    {
        $browser->loginAs($this->student)
            ->visit('/student/exams')
            ->waitFor('input[name="token"]')
            ->type('token', 'BACK01')
            ->press('Masuk Ruang Ujian')
            ->waitFor('[data-question-block]');

        $this->dismissFullscreenGate($browser);
    }

    /**
     * Klik radio opsi dan tunggu server mengonfirmasinya.
     */
    private function answerChoice(Browser $browser, int $questionId, string $label): void
    {
        $browser->waitFor($this->choiceSelector($questionId, $label))
            ->click($this->choiceSelector($questionId, $label));
    }

    private function choiceSelector(int $questionId, string $label): string
    {
        return '[data-question-block][data-question-id="'.$questionId.'"]'
            .' [data-option][data-label="'.$label.'"] input[type="radio"]';
    }
}
