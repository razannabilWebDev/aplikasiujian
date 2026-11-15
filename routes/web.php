<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Exam\EntryController as ExamEntryController;
use App\Http\Controllers\Exam\LockController as ExamLockController;
use App\Http\Controllers\Exam\RoomController as ExamRoomController;
use App\Http\Controllers\Exam\SessionController as ExamSessionController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\QuestionImportController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserImportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rute Aplikasi — Ujian Digital Aman
|--------------------------------------------------------------------------
| Pengatasan akses memakai Gate/Policy (app/Policies) + middleware `role:`.
| Lihat skills/laravel_rbac.md.
*/

Route::get('/', function (Request $request) {
    if (! $request->user()) {
        return redirect()->route('login');
    }

    /*
     * Akun yang masih memakai sandi orang lain diantar langsung ke form
     * ganti sandi (tasklist 8.6). Tanpa cabang ini pengunjung `/` akan
     * melompat ke beranda dulu lalu dipantulkan middleware — dua redirect
     * dan satu flash message yang terbuang percuma.
     */
    if ($request->user()->mustChangePassword()) {
        return redirect()
            ->route('account.password.edit')
            ->with('warning', 'Ganti kata sandi Anda terlebih dahulu sebelum memakai sistem.');
    }

    return $request->user()->isSiswa()
        ? redirect()->route('student.dashboard')
        : redirect()->route('dashboard');
})->name('home');

/*
|--------------------------------------------------------------------------
| Auth
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function (): void {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');

    /*
     * "Lupa kata sandi?" (tasklist 8.6) — satu halaman penjelasan, tanpa
     * form dan tanpa email. Alasannya ada di docblock
     * `ForgotPasswordController`; intinya: kolom email memang kosong untuk
     * mayoritas akun hasil impor dan `MAIL_MAILER=log`, sementara mencari
     * akun lewat input apa pun akan membocorkan siapa yang punya akun.
     */
    Route::get('forgot-password', [ForgotPasswordController::class, 'create'])
        ->name('password.request');
});

/*
|--------------------------------------------------------------------------
| Area ter-autentikasi
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function (): void {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    /*
    |----------------------------------------------------------------------
    | Ganti kata sandi mandiri (tasklist 8.6)
    |----------------------------------------------------------------------
    | Dua rute ini sengaja berada DI LUAR middleware `password.changed` di
    | bawah. Halaman inilah yang harus tetap terbuka ketika sistem sedang
    | menahan akun, dan ia tetap aman tanpa middleware itu karena selalu
    | bekerja pada `$request->user()` — tidak ada `users.id` yang bisa
    | dimasukkan lewat URL maupun formulir.
    |
    | `account/password` tidak perlu dideklarasikan dua kali untuk admin:
    | tidak ada rute `account/{...}` lain, jadi tidak ada pola yang bisa
    | berebut URL ini.
    */
    Route::get('account/password', [PasswordController::class, 'edit'])
        ->name('account.password.edit');
    Route::put('account/password', [PasswordController::class, 'update'])
        ->middleware('throttle:account-password')
        ->name('account.password.update');

    /*
    |----------------------------------------------------------------------
    | Seluruh halaman lain
    |----------------------------------------------------------------------
    | Dibungkus `password.changed` (tasklist 8.6): akun yang masih memakai
    | kata sandi orang lain (hasil impor massal, akun baru buatan admin, atau
    | hasil reset) hanya boleh melihat form ganti sandi dan tombol keluar.
    | Setiap rute baru di masa depan otomatis ikut terkunci karena kelompok
    | inilah yang memegang seluruh aplikasi — tanpa harus mengingat untuk
    | menambahkan pemeriksaan ke satu per satu.
    */
    Route::middleware('password.changed')->group(function (): void {
        // Admin & Guru
        Route::middleware('role:admin,guru')->group(function (): void {
            Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        });

        // Siswa
        Route::middleware('role:siswa')->group(function (): void {
            Route::get('student/dashboard', [DashboardController::class, 'student'])
                ->name('student.dashboard');

            /*
             * Daftar ujian + pintu masuk token (PRD § 2E).
             *
             * `throttle:10,1` pada POST start: token 6 karakter memang punya
             * ruang tebakan besar, jadi tanpa batas ini satu siswa bisa memindai
             * seluruh ruang token dalam satu sesi. Batasnya per pengguna
             * (bukan per IP) supaya satu ruang komputer yang dipakai banyak
             * siswa tidak saling menjatuhkan.
             */
            Route::get('student/exams', [ExamEntryController::class, 'index'])
                ->name('student.exams');

            Route::post('student/exams/start', [ExamEntryController::class, 'start'])
                ->middleware('throttle:10,1')
                ->name('student.exams.start');
        });

        /*
        |----------------------------------------------------------------------
        | Ruang Ujian — endpoint JSON untuk siswa (PRD Fase 1 § 2A/§ 2B)
        |----------------------------------------------------------------------
        | Sengaja ditaruh DI DALAM grup `web`, bukan di `routes/api.php`.
        |
        | Alasannya PRD § 4: "Semua endpoint API ujian (auto-save, log
        | pelanggaran) dilindungi CSRF dan Rate Limiting". Proteksi CSRF hanya
        | ada di middleware group `web`; kalau endpoint pindah ke grup `api`,
        | session auth DAN CSRF ikut hilang. Group `api` memang tanpa state,
        | sedangkan ruang ujian justru sangat stateful (sesi, deadline, counter
        | pelanggaran).
        |
        | Route dengan prefix `api/` tetap dibalas JSON otomatis karena
        | `shouldRenderJsonWhen()` di bootstrap/app.php sudah mengecek
        | `$request->is('api/*')`.
        |
        | `exam.active` menangani kepemilikan sesi, status, dan sisa waktu --
        | Policy `join` saja tidak cukup karena ketiganya berubah terus.
        */
        Route::middleware(['role:siswa', 'exam.active'])
            ->prefix('api/exam')
            ->group(function (): void {
                Route::get('session/{session}/heartbeat', [ExamSessionController::class, 'heartbeat'])
                    ->middleware('throttle:exam-poll')
                    ->name('exam.heartbeat');

                Route::post('session/{session}/answer', [ExamSessionController::class, 'answer'])
                    ->middleware('throttle:exam-autosave')
                    ->name('exam.answer');

                Route::post('session/{session}/violation', [ExamSessionController::class, 'violation'])
                    ->middleware('throttle:exam-poll')
                    ->name('exam.violation');

                Route::post('session/{session}/submit', [ExamSessionController::class, 'submit'])
                    ->middleware('throttle:exam-autosave')
                    ->name('exam.submit');

                /*
                 * Peristiwa keluar layar penuh / halaman tidak terlihat.
                 * Endpoint ini yang MEMUTUSKAN kunci, bukan `violation`:
                 * pelanggaran biasa (klik kanan, pindah tab) tetap hanya
                 * audit dan tidak pernah mengunci sesi.
                 */
                Route::post('session/{session}/exit', [ExamSessionController::class, 'exit'])
                    ->middleware('throttle:exam-lock-release')
                    ->name('exam.exit');
            });

        /*
         * Update durasi peristiwa visibility TIDAK memakai `exam.active`:
         * request ini dikirim setelah sesi mungkin sudah terkunci (423),
         * dan tujuannya justru melengkapi audit, bukan menjawab soal.
         * Kepemilikan sesi tetap diperiksa di controller.
         */
        Route::middleware('role:siswa')
            ->prefix('api/exam')
            ->group(function (): void {
                Route::patch('session/{session}/exit/{violation}', [ExamSessionController::class, 'exitDuration'])
                    ->middleware('throttle:exam-lock-release')
                    ->name('exam.exit.duration');
            });

        /*
        |----------------------------------------------------------------------
        | Ruang ujian — halaman HTML
        |----------------------------------------------------------------------
        | Pakai middleware `exam.active` yang SAMA dengan endpoint JSON di atas.
        | Satu gerbang untuk dua bentuk request: HTML maupun fetch(), supaya
        | tidak ada halaman ruang ujian yang bisa dibuka untuk sesi milik
        | orang lain, sudah final, atau sudah lewat waktunya.
        |
        | Middleware itu membalas JSON untuk `api/*` dan redirect + flash
        | message untuk HTML, jadi siswa yang telat masuk tidak terjebak di
        | halaman error Laravel.
        */
        Route::middleware(['role:siswa', 'exam.active'])
            ->prefix('exam/session')
            ->group(function (): void {
                Route::get('{session}', [ExamRoomController::class, 'show'])
                    ->name('exam.room');
            });

        /*
         * Halaman kunci SENGAJA di luar `exam.active`: middleware itu
         * justru akan memantulkan sesi terkunci kembali ke halaman ini.
         * Kepemilikan sesi tetap diperiksa di controller.
         */
        Route::middleware('role:siswa')
            ->prefix('exam/session')
            ->group(function (): void {
                Route::get('{session}/locked', [ExamLockController::class, 'show'])
                    ->name('exam.locked');
                Route::post('{session}/locked/unlock', [ExamLockController::class, 'unlock'])
                    ->middleware('throttle:exam-unlock')
                    ->name('exam.unlock');
                Route::get('{session}/locked/status', [ExamLockController::class, 'status'])
                    ->name('exam.lock-status');
            });

        /*
        |----------------------------------------------------------------------
        | Rute modul (implementasi penuh menyusul di Fase 1-4 PRD).
        | Rutenya didaftarkan sekarang agar RBAC bisa diuji dan menu navigasi
        | tidak menghasilkan 404. Catatan: seluruhnya baru merender halaman
        | "fitur sedang dibangun".
        |----------------------------------------------------------------------
        */
        Route::middleware('role:admin')->group(function (): void {
            /*
             * Kelola Pengguna (PRD § 2H) — menggantikan placeholder `coming-soon`.
             *
             * `{user}/password/edit` dan `{user}/password` didaftarkan SEBELUM
             * `{user}/edit`: pola `{user}/edit` tidak akan tertangkap karena
             * segmennya berbeda, tapi urutan tetap dirapikan supaya tidak ada
             * keraguan saat menambah rute di kemudian hari.
             *
             * "Hapus" dipisah menjadi dua aksi (nonaktifkan/aktifkan) — bukan
             * DELETE — karena baris `users` tidak boleh dimusnahkan: riwayat
             * nilai & pelanggaran mereferensikannya lewat `exam_sessions`.
             */
            Route::prefix('users')->name('users.')->group(function (): void {
                Route::get('/', [UserController::class, 'index'])->name('index');
                Route::get('create', [UserController::class, 'create'])->name('create');
                Route::post('/', [UserController::class, 'store'])->name('store');

                /*
                 * Impor massal CSV (tasklist 8.3) — unggah → pratinjau + validasi
                 * per baris → pilih baris → simpan. Template didaftarkan lebih
                 * dulu agar tidak tertangkap rute berparameter apa pun.
                 */
                Route::get('import/template', [UserImportController::class, 'template'])->name('import.template');
                Route::get('import/template-xlsx', [UserImportController::class, 'templateXlsx'])->name('import.template.xlsx');
                Route::get('import', [UserImportController::class, 'create'])->name('import');
                Route::post('import', [UserImportController::class, 'parse'])->name('import.parse');
                Route::get('import/preview', [UserImportController::class, 'preview'])->name('import.preview');
                Route::post('import/preview', [UserImportController::class, 'store'])->name('import.store');

                Route::get('{user}/password/edit', [UserController::class, 'editPassword'])->name('password.edit');
                Route::put('{user}/password', [UserController::class, 'resetPassword'])->name('password.update');

                Route::put('{user}/deactivate', [UserController::class, 'deactivate'])->name('deactivate');
                Route::put('{user}/activate', [UserController::class, 'activate'])->name('activate');

                Route::get('{user}/edit', [UserController::class, 'edit'])->name('edit');
                Route::put('{user}', [UserController::class, 'update'])->name('update');
            });
        });

        /*
         * Kelola Mata Pelajaran (tasklist 8.5) — implementasi penuh,
         * menggantikan placeholder `Route::view('subjects', 'coming-soon')`.
         *
         * Sengaja dipindah ke grup `role:admin` SAJA, bukan `admin,guru`: mapel untuk
         * guru sudah tersedia sebagai dropdown di Bank Soal & Kelola Ujian, jadi
         * halaman manajemen ini tidak pernah dibutuhkan guru. Keputusan 8.5,
         * dicerminkan juga oleh `SubjectPolicy::viewAny()`.
         *
         * PENTING: grup ini harus berada DI ATAS grup `role:admin,guru`, karena
         * URL `/subjects` sama-sama cocok dengan awalan kedua middleware —
         * middleware yang cocok pertama inilah yang dipakai.
         */
        Route::middleware('role:admin')->prefix('subjects')->name('subjects.')->group(function (): void {
            Route::get('/', [SubjectController::class, 'index'])->name('index');
            Route::get('create', [SubjectController::class, 'create'])->name('create');
            Route::post('/', [SubjectController::class, 'store'])->name('store');
            Route::get('{subject}/edit', [SubjectController::class, 'edit'])->name('edit');
            Route::put('{subject}', [SubjectController::class, 'update'])->name('update');
            Route::delete('{subject}', [SubjectController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('role:admin,guru')->group(function (): void {
            /*
             * Bank Soal (PRD § 2D) — implementasi penuh, menggantikan placeholder.
             * Akses Admin & Guru; kepemilikan per-guru dijaga QuestionPolicy.
             */
            Route::prefix('questions')->name('questions.')->group(function (): void {
                Route::get('/', [QuestionController::class, 'index'])->name('index');
                Route::get('create', [QuestionController::class, 'create'])->name('create');
                Route::post('/', [QuestionController::class, 'store'])->name('store');

                /*
                 * Import Soal dari Word (PRD § 2C) — unggah → ekstraksi → pratinjau
                 * → simpan ke Bank Soal. `import/template` didaftarkan lebih dulu
                 * agar tidak tertangkap rute berparameter apa pun.
                 */
                Route::get('import/template', [QuestionImportController::class, 'template'])->name('import.template');
                Route::get('import', [QuestionImportController::class, 'create'])->name('import');
                Route::post('import', [QuestionImportController::class, 'parse'])->name('import.parse');
                Route::get('import/preview', [QuestionImportController::class, 'preview'])->name('import.preview');
                Route::post('import/preview', [QuestionImportController::class, 'store'])->name('import.store');

                /*
                 * Hapus satu grup impor sekaligus (PRD § 2C/2D). Literal
                 * `batches` didaftarkan SEBELUM rute `{question}` mengikuti
                 * konvensi `import/template` di atas — tanpa urutan ini URL
                 * `/questions/batches/3` akan dicoba dipetakan ke `{question}`
                 * dulu lalu gagal menemukan model.
                 */
                Route::delete('batches/{batch}', [QuestionController::class, 'destroyBatch'])
                    ->name('batches.destroy');

                Route::get('{question}/edit', [QuestionController::class, 'edit'])->name('edit');
                Route::get('{question}/inline-form', [QuestionController::class, 'inlineForm'])->name('inline-form');
                Route::put('{question}', [QuestionController::class, 'update'])->name('update');
                Route::delete('{question}', [QuestionController::class, 'destroy'])->name('destroy');
            });

            /*
             * Kelola Ujian (PRD § 2E) — CRUD + token PIN, menggantikan placeholder.
             * Akses Admin & Guru; kepemilikan per-guru dijaga ExamPolicy, dan
             * ujian yang sudah punya sesi siswa tidak bisa dihapus maupun diubah
             * jadwal/paket soalnya.
             */
            Route::prefix('exams')->name('exams.')->group(function (): void {
                /*
                 * "Salin Ujian" (PRD § 4H) — daftar ujian guru pengampu mapel
                 * yang sama, pintu satu-satunya untuk aksi salin. Literal
                 * `shared` didaftarkan SEBELUM rute `{exam}` mengikuti
                 * konvensi `questions/import/template` di atas. Middleware
                 * `role:guru`: admin sudah melihat semuanya di daftar Kelola,
                 * siswa tidak pernah sampai ke area ini.
                 */
                Route::get('shared', [ExamController::class, 'shared'])
                    ->middleware('role:guru')
                    ->name('shared');

                Route::get('/', [ExamController::class, 'index'])->name('index');
                Route::get('create', [ExamController::class, 'create'])->name('create');
                Route::post('/', [ExamController::class, 'store'])->name('store');
                Route::get('{exam}/edit', [ExamController::class, 'edit'])->name('edit');
                Route::put('{exam}', [ExamController::class, 'update'])->name('update');
                Route::delete('{exam}', [ExamController::class, 'destroy'])->name('destroy');
                /*
                 * Salin ujian (PRD § 4H) — guru se-mapel mendapat ujian milik
                 * sendiri dengan paket soal yang dirujuk bersama. POST, bukan
                 * GET: aksi ini menulis data (baris exams + pivot), jadi
                 * tidak boleh bisa dipicu lewat tautan/pratamu prarasa.
                 */
                Route::post('{exam}/duplicate', [ExamController::class, 'duplicate'])->name('duplicate');
            });

            /*
             * Rekap Nilai (PRD § 2F, Fase 3B) — menggantikan placeholder
             * `Route::view('reports', 'coming-soon')`.
             *
             * `sessions/{session}` didaftarkan SEBELUM `{exam}`: pola `{exam}`
             * dan literal `sessions` sama-sama cocok dengan URL
             * `/reports/sessions/12`, dan tanpa urutan ini Laravel akan
             * mencoba memetakannya ke `{exam}` dengan nilai "sessions" lalu
             * gagal menemukan model — persis seperti yang terjadi pada
             * `questions/import/template` di atas.
             *
             * Otorisasi kepemilikan ada di ExamPolicy dan dipanggil dari
             * controller pada TIAP aksi, termasuk ekspor, drilldown, dan penilaian
             * manual.
             */
            Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
            /*
             * Laporan Pelanggaran (PRD § 2G, Fase 3 item 8.2). `violations`
             * sebagai literal juga akan cocok dengan pola `reports/{exam}` di
             * bawah, jadi harus didaftarkan lebih dulu — persis seperti
             * `sessions/{session}` di bawah.
             */
            Route::get('reports/violations', [ReportController::class, 'violations'])
                ->name('reports.violations');
            Route::get('reports/sessions/{session}', [ReportController::class, 'showSession'])
                ->name('reports.session');
            // Penilaian manual uraian (3C). `answers/{answer}` adalah dua segmen
            // dan TIDAK akan tertangkap oleh pola di atas: `reports/sessions/{session}`
            // hanya punya satu segmen setelah `sessions`.
            Route::post('reports/sessions/{session}/answers/{answer}/grade', [ReportController::class, 'updateEssay'])
                ->name('reports.answer.grade');

            /*
             * Pengendalian sesi terkunci (hanya guru pemilik ujian).
             * Policy `manageLock` diperiksa di controller, bukan hanya
             * role, karena admin pun tidak boleh ikut campur.
             */
            Route::post('reports/sessions/{session}/release-token', [ReportController::class, 'issueReleaseToken'])
                ->middleware('throttle:exam-unlock')
                ->name('reports.sessions.release-token');
            Route::post('reports/sessions/{session}/reject-lock', [ReportController::class, 'rejectLock'])
                ->middleware('throttle:exam-unlock')
                ->name('reports.sessions.reject-lock');
            Route::get('reports/{exam}/export', [ReportController::class, 'export'])
                ->name('reports.export');
            Route::get('reports/{exam}', [ReportController::class, 'show'])
                ->name('reports.show');
        });
    });
});
