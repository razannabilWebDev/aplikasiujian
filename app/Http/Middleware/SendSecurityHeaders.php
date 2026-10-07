<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan yang melengkapi pertahanan ruang ujian (PRD § 2B).
 *
 * `Permissions-Policy: display-capture=()`
 *   Melarang halaman ini memanggil `navigator.mediaDevices.getDisplayMedia()`
 *   — jalur merekam/mengambil gambar layar lewat API peramban (tab sharing,
 *   screen recording extension). Ini SATU-SATUNYA pemblokiran screenshot
 *   yang benar-benar bisa ditegakkan dari sisi web; tangkapan layar level
 *   OS (PrintScreen, Snipping Tool, kamera HP) tidak punya API apa pun
 *   yang bisa dicegah — lihat `skills/pc_lockdown.md` untuk lapisan PC lab.
 *
 * `Permissions-Policy: fullscreen=(self)`
 *   Fullscreen hanya boleh diminta oleh dokumen same-origin. Kombinasi ini
 *   menjaga Fullscreen API tetap hidup untuk gerbang ruang ujian
 *   (`resources/js/exam/fullscreen.js`) sambil menutup pintu situs lain
 *   yang menanam iframe untuk memaksa layar penuh atas halaman ini.
 *
 * Header dipasang pada SELURUH respons grup `web`, bukan hanya rute ujian:
 * nilainya kecil, biayanya nol, dan memasangnya per-rute hanya menciptakan
 * satu titik yang bisa lupa saat rute ujian baru ditambahkan.
 */
class SendSecurityHeaders
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set(
            'Permissions-Policy',
            'display-capture=(), fullscreen=(self)',
        );

        return $response;
    }
}
