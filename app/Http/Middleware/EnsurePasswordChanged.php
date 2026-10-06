<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Tahan akun yang masih memakai kata sandi orang lain (tasklist 8.6).
 *
 * **Kenapa ini middleware, bukan cek di tiap controller.** Satu-satunya aturan
 * yang berlaku adalah "belum ganti sandi = belum boleh masuk ke halaman mana
 * pun selain form ganti sandi". Kalau aturan itu ditulis per controller,
 * setiap halaman baru yang lahir tanpa ingat akan menjadi pintu bocor — dan di
 * aplikasi ujian dampaknya bukan sekadar tampilan: akun dengan sandi bersama
 * bisa duduk ujian. Satu gerbang, satu allowlist.
 *
 * **Allowlist sengaja pendek dan ditulis per nama route**, bukan berdasarkan
 * prefix URL. Yang boleh diakses hanya tiga: melihat form, menyimpan sandi
 * baru, dan keluar. Kalau logout ikut dikunci, akun yang sandinya terlupakan
 * (siswa salah masuk, atau admin me-reset di tengah ujian) tidak punya jalan
 * keluar tanpa menyelesaikan langkah yang sedang diminta.
 */
class EnsurePasswordChanged
{
    /**
     * Rute yang tetap boleh diakses saat kata sandi belum diganti.
     *
     * @var array<int, string>
     */
    private const ALLOWED_ROUTES = [
        'account.password.edit',
        'account.password.update',
        'logout',
    ];

    /**
     * @param  Closure(Request): SymfonyResponse  $next
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        $user = $request->user();

        // Tamu ditangani middleware `auth`; middleware ini tidak punya alasan
        // untuk menahan pengguna yang belum login, jadi cukup diteruskan.
        if (! $user instanceof User || ! $user->mustChangePassword()) {
            return $next($request);
        }

        if ($request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        /*
         * Dua bentuk balasan, sama seperti `exam.active`: endpoint ruang
         * ujian punya JavaScript yang mengurai JSON dan tidak bisa mengikuti
         * redirect ke halaman HTML. Memberi HTML di sana akan membuat
         * autosave/heartbeat gagal diam-diam dengan galat yang tidak
         * dipahami siswa.
         */
        if ($request->is('api/*') || $request->expectsJson()) {
            return new JsonResponse([
                'message' => 'Ganti kata sandi Anda sebelum melanjutkan.',
            ], Response::HTTP_FORBIDDEN);
        }

        return redirect()
            ->route('account.password.edit')
            ->with('warning', 'Ganti kata sandi Anda terlebih dahulu sebelum memakai sistem.');
    }
}
