<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Policies\ExamPolicy;
use App\Policies\QuestionPolicy;
use App\Policies\SubjectPolicy;
use App\Policies\UserPolicy;
use App\Support\ViteFonts;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->registerPolicies();
        $this->registerBladeDirectives();
        $this->registerRateLimiters();

        // Helper font self-hosted (Inter) milik laravel-vite-plugin
        $this->app->singleton(ViteFonts::class);
    }

    /**
     * Pembatas laju untuk endpoint ruang ujian (PRD § 4: "Semua endpoint
     * API ujian dilindungi CSRF dan Rate Limiting").
     *
     * Dihitung per pengguna, bukan per IP, karena satu IP bisa dipakai
     * banyak siswa sekaligus. Batas per IP akan menjatuhkan semua orang
     * di satu ruang komputer hanya karena satu orang menyalahgunakannya.
     */
    private function registerRateLimiters(): void
    {
        /*
         * Auto-save & submit.
         *
         * Batasnya 120/menit, bukan 60, karena soal uraian memakai debounce
         * 500 ms (skills/ajax_autosave.md § 3) -- jadi mengetik tanpa
         * berhenti memang bisa mencapai 2 request/detik. Dengan batas 60,
         * siswa yang sedang menulis cepat akan kena 429, dan `Retry-After`
         * dari limiter per-menit bisa menyuruhnya menunggu sampai jendela
         * berikutnya dibuka (maks ~60 detik).
         *
         * Dampaknya bukan sekadar "tidak kesimpan": jawaban berikutnya ikut
         * antre di rantai request per-soal, dan kalau siswa menekan
         * Kumpulkan di saat itu, `flushPending()` ikut menunggu. Itu memindahkan
         * risiko kehilangan jawaban ke detik-detik akhir ujian -- tempat
         * salah satu yang paling tidak tepat.
         *
         * Endpoint ini murah: satu `UPDATE` by primary key pada baris
         * `student_answers`. Batas yang lebih liberal hanya menambah sedikit
         * beban DB; 429 di saat siswa menekan Kumpulkan jauh lebih mahal.
         */
        RateLimiter::for('exam-autosave', fn (Request $request): Limit => Limit::perMinute(120)
            ->by('exam-autosave|'.($request->user()?->id ?? $request->ip())));

        // Heartbeat & log pelanggaran: ruang ujian mengirim heartbeat tiap
        // 20 detik (3 per menit), jadi 30 per menit memberi kelonggaran 10x.
        RateLimiter::for('exam-poll', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('exam-poll|'.($request->user()?->id ?? $request->ip())));
    }

    private function registerPolicies(): void
    {
        Gate::policy(Exam::class, ExamPolicy::class);
        Gate::policy(Question::class, QuestionPolicy::class);
        Gate::policy(Subject::class, SubjectPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        /*
         * CATATAN: TIDAK memakai `Gate::before(fn () => $user->isAdmin())`.
         * Callback `before` dipanggil SEBELUM policy dan nilai `true`-nya
         * melewati seluruh pemeriksaan — termasuk aturan pengaman seperti
         * "Admin tidak boleh menghapus akunnya sendiri" dan "ujian yang sudah
         * punya sesi siswa tidak boleh dihapus".
         *
         * Akses Admin ditangani eksplisit di dalam tiap policy
         * (lihat helper `owns()` di ExamPolicy & QuestionPolicy).
         */
    }

    /**
     * Direktif `@role` untuk menyembunyikan menu navigasi sesuai peran,
     * agar view tidak perlu menulis `if ($user->role == 'admin')` berulang.
     *
     * Contoh: `@role('admin,guru')` ... `@endrole`
     */
    private function registerBladeDirectives(): void
    {
        Blade::directive('role', function (string $roles): string {
            /*
             * Blade mengirim ekspresi apa adanya termasuk tanda kutipnya,
             * yaitu `'admin,guru'`. Kutip luar harus dibuang dulu sebelum
             * dipecah per peran, kalau tidak.hasRole() hanya menerima satu
             * argumen bernama "admin,guru" dan selalu mengembalikan false.
             */
            $list = trim($roles, "'\"");

            $arguments = collect(explode(',', $list))
                ->map(fn (string $role) => "'".trim($role)."'")
                ->implode(', ');

            return "<?php if (auth()->check() && auth()->user()->hasRole({$arguments})): ?>";
        });

        Blade::directive('endrole', fn (): string => '<?php endif; ?>');

        // Menyuntikkan @font-face + preload untuk font self-hosted.
        Blade::directive('fonts', fn (): string => '<?php echo app(\App\Support\ViteFonts::class)->tags(); ?>');
    }
}
