<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureExamSessionActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\SendSecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Caddy -> nginx -> php-fpm: TLS dihentikan Caddy, lalu Caddy mengirim
        // X-Forwarded-Proto=https. nginx meneruskan header itu apa adanya
        // (bukan $scheme, yang selalu http untuk koneksi internal Caddy->nginx)
        // dan menetapkan X-Forwarded-Port=443. trustProxies('*') aman karena
        // port PHP tidak dipublikasikan; nginx juga memulihkan IP klien lewat
        // real_ip sebelum meneruskannya.
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn (Request $request) => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => route('dashboard'));

        /*
         * Header `Permissions-Policy` (display-capture diblokir, fullscreen
         * same-origin) — melengkapi anti-cheat ruang ujian. Lihat
         * `app/Http/Middleware/SendSecurityHeaders.php` untuk alasannya.
         */
        $middleware->web(append: [
            SendSecurityHeaders::class,
        ]);

        /*
         * PENTING: `Middleware::alias()` MENIMPA, bukan merge — jadi panggil
         * HANYA SEKALI. Alias bawaan Laravel (auth, throttle, can, dll.) sudah
         * digabung otomatis oleh `getMiddlewareAliases()`.
         */
        $middleware->alias([
            // `role:admin,guru` — pembatasan akses berbasis peran (RBAC)
            'role' => EnsureUserHasRole::class,
            'guest' => RedirectIfAuthenticated::class,
            // `exam.active` — kepemilikan sesi + status + sisa waktu ujian
            'exam.active' => EnsureExamSessionActive::class,
            // `password.changed` — akun hasil impor/reset admin wajib
            // mengganti sandi sebelum boleh memakai halaman mana pun
            'password.changed' => EnsurePasswordChanged::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
