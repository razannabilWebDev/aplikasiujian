<?php

declare(strict_types=1);

namespace Tests\Browser;

use App\Enums\ExamStatus;
use App\Enums\SessionStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\Browser\Concerns\DismissingFullscreenGate;
use Tests\Browser\Concerns\InteractsWithViewport;
use Tests\DuskTestCase;

/**
 * Responsivitas halaman yang paling sering dipakai siswa (item 10.7).
 *
 * Ronde ini sengaja sempit: TIGA halaman siswa -- dasbor, daftar ujian,
 * dan ruang ujian. Itu halaman yang benar-benar dibuka di ponsel, dan
 * ruang ujian adalah halaman yang paling tidak boleh gagal (siswa yang
 * tidak bisa menekan "Kumpulkan" berarti ujiannya hilang).
 *
 * Semua pengukuran memakai `Concerns\InteractsWithViewport`; test ini
 * hanya menyatakan RUANG UJI dan APA yang harus benar.
 *
 * DATA YANG DISIAPKAN
 * ===================
 * `"Judul Ujian Panjang Sekali ..."` sengaja jauh lebih panjang dari
 * judul biasa. Ini bukan hiasan: overflow horizontal pada dasbor siswa
 * hampir selalu berasal dari teks yang TIDAK punya `min-w-0` atau
 * `truncate` di dalam flex, dan judul pendek tidak akan pernah
 * memunculkannya. Uji dengan judul realistis-butuh-dipotong akan selalu
 * hijau dan tidak membuktikan apa pun.
 *
 * Tiga ukuran yang diuji:
 *   - 375 x 812  (mobile)  -- batas bawah yang masih masuk akal
 *   - 768 x 1024 (tablet)  -- TEPAT di breakpoint `md` Tailwind, jadi
 *                              aturan `md:` benar-benar teruji
 *   - 1440 x 900 (desktop) -- pembanding: overflow di sini berarti
 *                              masalahnya bukan responsivitas
 */
class StudentPagesResponsiveTest extends DuskTestCase
{
    use DatabaseTruncation;
    use DismissingFullscreenGate;
    use InteractsWithViewport;

    private const STUDENT_USERNAME = '24001';

    private User $student;

    private User $teacher;

    private Exam $exam;

    private Question $choice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teacher = User::factory()->guru()->create([
            'name' => 'Guru Ujian',
        ]);

        $this->student = User::factory()->siswa('X-A')->create([
            'name' => 'Ani Siswa',
            'username' => self::STUDENT_USERNAME,
        ]);

        /*
         * Judul panjang + mata pelajaran ada, supaya tiga jalur teks yang
         * paling rawan meluber (judul, `subject.name`, dan jadwal) benar
         *-benar dirender. Tanpa mata pelajaran, `?->name` jadi null dan
         * teks yang melebar tidak pernah ikut terukur.
         */
        $this->exam = Exam::factory()->ongoing()->create([
            'created_by' => $this->teacher->id,
            'title' => 'Ulangan Harian Matematika Semester Ganjil Kelas X-A',
            'token' => 'ABC123',
            'duration_minutes' => 90,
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

        $this->exam->questions()->attach($this->choice->id, ['position' => 1, 'points' => 10]);

        /*
         * Soal kedua sengaja uraian DENGAN teks panjang, bukan sekadar
         * memanjang angka posisi.
         *
         * Test timer hanya berarti kalau halamannya benar-benar bisa
         * digulir: dengan satu soalPendek total halaman muat di layar
         * 375 x 812, `window.scrollTo` tidak mengubah apa pun, dan
         * assertion-nya hijau tanpa pernah menguji apa pun. Teks uraian
         * sepanjang ini membuat halaman pasti lebih tinggi dari layar
         * 375 x 812, jadi "timer tetap terlihat" benar-benar diuji.
         */
        $essay = Question::factory()->essay()->create([
            'subject_id' => $this->exam->subject_id,
            'created_by' => $this->teacher->id,
            'text' => "Jelaskan langkah-langkah penyelesaian berikut secara lengkap.\n\n"
                ."1. Tuliskan ulang soal dalam bentuk kalimat yang lebih sederhana.\n"
                ."2. Sebutkan rumus atau konsep yang dipakai.\n"
                ."3. Kerjakan setiap langkah dan tuliskan hasil akhirnya.\n"
                ."4. Periksa kembali hasilnya, lalu tuliskan kesimpulan.\n\n"
                .'Jawaban Anda akan dinilai oleh guru, jadi sertakan alasan '
                .'di setiap langkah, bukan hanya hasil akhir.',
        ]);

        $this->exam->questions()->attach($essay->id, ['position' => 2, 'points' => 10]);

        /*
         * Sesi yang sudah dinilai, sengaja pada ujian LAIN.
         *
         * Dua alasan, keduanya konkret:
         *
         *  1. Supaya blok "Riwayat Ujian Saya" benar-benar dirender.
         *     Kalau blok itu kosong, halaman `/student/exams` yang diukur
         *     hanya setengah dari isinya.
         *  2. `ExamSessionService::start()` memakai `firstOrCreate` pada
         *     pasangan (exam, siswa). Sesi yang sudah final di ujian yang
         *     sama akan ditemukan lagi, tidak ada sesi baru yang dibuat,
         *     dan middleware `exam.active` akan menolak ruang ujian karena
         *     sesinya final -- test ruang ujian tidak akan pernah sampai ke
         *     soal. Satu blok ini karena itu tidak boleh memakai `$exam`.
         */
        $finishedExam = Exam::factory()->create([
            'created_by' => $this->teacher->id,
            'title' => 'Ulangan Harian Fisika Semester Ganjil Kelas X-A',
            'token' => 'DEF456',
            'start_time' => now()->subDays(2),
            'end_time' => now()->subDays(2)->addHours(2),
            'status' => ExamStatus::Finished,
            'show_score' => true,
            'passing_score' => 70,
        ]);

        ExamSession::factory()->create([
            'exam_id' => $finishedExam->id,
            'user_id' => $this->student->id,
            'status' => SessionStatus::Submitted,
            'start_time' => now()->subDays(2),
            'deadline' => now()->subDays(2)->addHours(2),
            'submit_time' => now()->subDays(2)->addMinutes(45),
            'score' => 75,
            'max_score' => 100,
        ]);
    }

    /**
     * Login lewat form sungguhan, bukan `loginAs`.
     *
     * `loginAs` menyuntik sesi lewat endpoint internal sehingga
     * `LoginRequest` tidak pernah tersentuh. Untuk pengukuran layout itu
     * memang tidak berpengaruh, tapi memakai form yang sama dengan
     * `StudentExamFlowTest` membuat keduanya saling melengkapi.
     */
    private function loginAsStudent(Browser $browser): void
    {
        $browser->visit('/login')
            ->waitFor('input[name="username"]')
            ->type('username', self::STUDENT_USERNAME)
            ->type('password', 'password')
            ->press('Masuk')
            ->waitForLocation('/student/dashboard');
    }

    public function test_dasbor_siswa_tidak_meluber_di_hp(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $this->atMobileViewport($browser);

            $this->assertNoHorizontalOverflow($browser, 'Dasbor Siswa 375px');
        });
    }

    public function test_daftar_ujian_tidak_meluber_di_hp(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $browser->visit('/student/exams')->waitFor('input[name="token"]');

            $this->atMobileViewport($browser);

            $this->assertNoHorizontalOverflow($browser, 'Ujian Tersedia 375px');
        });
    }

    /**
     * Masuk ruang ujian lewat token, lalu tunggu soalnya benar-benar ada.
     *
     * Dipisah karena dipakai tiga test: ruang ujian tidak boleh punya
     * "tombol Mulai" (token adalah satu-satunya jalan masuk, PRD § 2E), jadi
     * satu-satunya cara menyampaiinya memang lewat form token ini.
     */
    private function enterExamRoom(Browser $browser): void
    {
        $browser->visit('/student/exams')
            ->waitFor('input[name="token"]')
            ->type('token', 'ABC123')
            ->press('Masuk Ruang Ujian')
            // Ditunggu lewat elemen soal, bukan `waitForLocation`: path
            // `/exam/session/{id}` tidak diketahui di sisi PHP.
            ->waitFor('[data-question-block]');

        // Gerbang layar penuh harus ditutup sebelum pengukuran: dialog
        // top layer tidak menambah overflow, tapi tombol/timer di balik
        // latarnya tidak boleh ikut terukur dalam keadaan inert.
        $this->dismissFullscreenGate($browser);
    }

    public function test_ruang_ujian_tidak_meluber_di_hp(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $this->enterExamRoom($browser);

            $this->atMobileViewport($browser);

            $this->assertNoHorizontalOverflow($browser, 'Ruang Ujian 375px');
        });
    }

    /**
     * Tablet 768px -- diuji pada breakpoint `md` TEPAT, bukan 800 atau 1024.
     *
     * Ukuran chosen bukan sembarangan: `md:` di Tailwind mulai aktif di
     * 768px, jadi pengukuran di angka yang sama itulah satu-satunya cara
     * memastikan aturan `md:` benar-benar berlaku, bukan belum.
     */
    public function test_semua_halaman_siswa_tidak_meluber_di_tablet(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            foreach (['/student/dashboard' => 'Dasbor Siswa', '/student/exams' => 'Ujian Tersedia'] as $path => $context) {
                $browser->visit($path)->waitFor('main');

                $this->atTabletViewport($browser);

                $this->assertNoHorizontalOverflow($browser, "{$context} 768px");
            }

            $this->enterExamRoom($browser);

            $this->atTabletViewport($browser);

            $this->assertNoHorizontalOverflow($browser, 'Ruang Ujian 768px');
        });
    }

    /**
     * Kontrol desktop.
     *
     * Tanpa test ini, Assertion 10.7 bisa dibuat hijau hanya dengan
     * memotong halaman di semua ukuran. Overflow di 1440px adalah bug
     * layout yang sama sekali tidak bisa dijelaskan dengan kata
     * "responsif".
     */
    public function test_halaman_tidak_meluber_di_desktop(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            foreach (['/student/dashboard' => 'Dasbor Siswa', '/student/exams' => 'Ujian Tersedia'] as $path => $context) {
                $browser->visit($path)->waitFor('main');

                $this->atDesktopViewport($browser);

                $this->assertNoHorizontalOverflow($browser, "{$context} 1440px");
            }

            $this->enterExamRoom($browser);

            $this->atDesktopViewport($browser);

            $this->assertNoHorizontalOverflow($browser, 'Ruang Ujian 1440px');
        });
    }

    /**
     * Kolom "Daftar Nomor Soal" tidak boleh tersembunyi di belakang header.
     *
     * Efek samping dari header ruang ujian yang `sticky` (lihat
     * `layouts/exam.blade.php`): di layar besar navigasi nomor soal ikut
     * `sticky`, dan kalau offset-nya lebih kecil daripada tinggi header,
     * panel itu akan tersembunyi tepat di balik NAVY yang opaque. Assertion
     * ini mengunci jarak minimum antara keduanya, jadi mengubah `lg:top-*`
     * lagi tidak bisa diam-diam merusak navigasi.
     */
    public function test_daftar_nomor_soal_tidak_tertutup_header_di_layar_besar(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $this->enterExamRoom($browser);

            $this->atDesktopViewport($browser);

            /*
             * Yang diperiksa adalah NILAI RESOLVED `top` dari `aside`,
             * bukan posisi visualnya setelah digulir.
             *
             * Alasannya nyata: ruang ujian hanya menampilkan satu soal pada
             * satu waktu (`room.js` menyembunyikan blok soal lain), jadi pada
             * paket kecil halaman muat satu layar dan `aside` tidak pernah
             * benar-benar menempel. Posisi visualnya tetap sama dengan
             * posisi aslinya -- assertion visual akan hijau meski aturannya
             * salah. Nilai `top` yang sudah dihitung browser berlaku
             * terlepas dari posisi scroll, jadi inilah yang menguji aturan
             * sticky-nya.
             */
            $data = $browser->script(
                'const aside = document.querySelector("aside");'
                .' const header = document.querySelector("header");'
                .' if (! aside || ! header) { return null; }'
                .' return {'
                .' position: getComputedStyle(aside).position,'
                .' stickyTop: parseFloat(getComputedStyle(aside).top),'
                .' headerHeight: Math.round(header.getBoundingClientRect().height),'
                .' };',
            );

            $data = $data === [] ? null : array_values($data)[0];

            $this->assertNotNull($data, 'Header atau Daftar Nomor Soal tidak ada di ruang ujian.');

            $this->assertSame(
                'sticky',
                $data['position'],
                'Daftar Nomor Soal tidak lagi sticky di layar besar -- posisinya '
                ."{$data['position']}, sehingga navigasi nomor soal ikut ter-scroll "
                .'keluar layar bersama soal.',
            );

            $this->assertGreaterThanOrEqual(
                $data['headerHeight'],
                $data['stickyTop'],
                "Offset sticky Daftar Nomor Soal ({$data['stickyTop']}px) lebih kecil "
                ."dari tinggi header ruang ujian ({$data['headerHeight']}px): panel "
                .'nomor soal akan tersembunyi di balik header NAVY yang opaque.',
            );
        });
    }

    /**
     * Tombol utama siswa harus tetap bisa ditekuk di layar kecil.
     *
     * DESIGN_SYSTEM.md § 23: "Buttons remain large enough to tap."
     * Yang diperiksa adalah tinggi sebenarnya di DOM, bukan kelas
     * Tailwind-nya: kelas bisa tetap ada sementara `py` ditimpa aturan
     * lain, dan yang dirasakan jari siswa adalah tinggi hasil hitung.
     */
    public function test_tombol_utama_tetap_tinggi_di_hp(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $browser->visit('/student/exams')->waitFor('input[name="token"]');

            $this->atMobileViewport($browser);

            $this->assertTapTargetHeight($browser, 'form[action$="student/exams/start"] button', 40, 'Ujian Tersedia 375px');
        });
    }

    /**
     * Sidebar jadi drawer di layar kecil (DESIGN_SYSTEM.md § 23, Mobile).
     *
     * Perilaku ini sudah ada sejak sidebar pertama dibuat
     * (`resources/js/sidebar.js`), tapi belum pernah diuji lewat peramban:
     * yang ada di test suite PKP semuanya memanggil endpoint HTTP langsung,
     * sehingga klik hamburger dan backdrop tidak pernah dieksekusi.
     *
     * Yang diuji bukan hanya "sidebar muncul", tapi bahwa sidebar benar-benar
     * MENUTUP dari layar saat tertutup. Drawer yang hanya pudar tapi tetap
     * bisa diklik adalah bug yang paling sering lolos dari pemeriksaan
     * visual, dan probe overflow di `InteractsWithViewport` sengaja
     * melewati elemen `position: fixed` -- jadi tanpa test ini regresi itu
     * tidak akan tertangkap.
     */
    public function test_sidebar_jadi_drawer_di_hp(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $this->atMobileViewport($browser);

            // Tertutup: seluruh sidebar berada di luar viewport ke kiri.
            $this->assertElementOutsideViewport($browser, '[data-sidebar]', 'Dasbor Siswa 375px (tertutup)');

            $browser->click('[data-sidebar-toggle]')->pause(300);

            $this->assertElementInsideViewport($browser, '[data-sidebar]', 'Dasbor Siswa 375px (terbuka)');

            // Menu siswa hanya dua entri; keduanya harus benar-benar terlihat
            // tanpa perlu menggulir, bukan sekadar ada di DOM.
            $browser->assertSeeIn('aside', 'Dasbor')
                ->assertSeeIn('aside', 'Ujian');

            // Backdrop menutup drawer lagi.
            //
            // Titik tengah overlay TIDAK bisa dipakai: sidebar `w-64`
            // (256px) menutupi 0..256px dari viewport 375px, jadi titik
            // tengah (187px) justru berada DI ATAS sidebar dan kliknya
            // dicegat (`ElementClickInterceptedException`). Yang mengenai
            // backdrop hanyalah sisa jalur di kanannya, jadi titik klik
            // dihitung dari tepi kanan sidebar -- bukan angka tetap yang
            // cepat atau lambat akan salah saat lebar drawer berubah.
            $point = $browser->script(
                "const box = document.querySelector('[data-sidebar]').getBoundingClientRect();"
                .' return {'
                .' x: Math.round((box.right + window.innerWidth) / 2),'
                .' y: Math.round(window.innerHeight / 2),'
                .' };',
            );

            $point = $point === [] ? null : array_values($point)[0];

            $browser->clickAtPoint($point['x'], $point['y'])->pause(300);

            $this->assertElementOutsideViewport($browser, '[data-sidebar]', 'Dasbor Siswa 375px (setelah backdrop)');
        });
    }

    /**
     * Timer ruang ujian tidak boleh ikut ter-scroll keluar layar.
     *
     * Ini requirement eksplisit DESIGN_SYSTEM.md § 23 (Mobile): "Timer
     * must remain visible." Di ruang ujian satu soal saja bisa lebih
     * panjang dari tinggi layar ponsel, jadi header yang menempel di
     * atas halaman adalah pembeda antara siswa yang tahu sisa waktunya
     * dan siswa yang menebak.
     */
    public function test_timer_ruang_ujian_tetap_terlihat_saat_soal_panjang(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->loginAsStudent($browser);

            $this->enterExamRoom($browser);

            $this->atMobileViewport($browser);

            $this->assertStaysInViewportWhileScrolled($browser, '[data-timer]', 'Ruang Ujian 375px');
        });
    }
}
