<?php

declare(strict_types=1);

namespace Tests\Browser\Concerns;

use Laravel\Dusk\Browser;

/**
 * Menutup gerbang "Masuk Layar Penuh" setelah masuk ruang ujian (1B3c).
 *
 * Kenapa perlu trait terpisah: `resources/js/exam/fullscreen.js` membuka
 * `<dialog>` begitu ruang ujian dimuat (kalau `document.fullscreenEnabled`).
 * Dialog berada di top layer dan latar di-inert, jadi SEMUA interaksi test
 * berikutnya -- klik radio, klik tombol, ukur overflow -- bisa ditolak
 * selama gerbang masih terbuka. Test harus menutupnya secara eksplisit
 * dan deterministik.
 *
 * Deterministik di sini berarti TIDAK bergantung pada dukungan fullscreen
 * headless Chrome:
 *
 *  - Nilai `documentElement.dataset.fullscreenGate` (`ready` /
 *    `unsupported` / `absent`) ditulis oleh `fullscreen.js` dan ditunggu
 *    sebagai penanda instalasi selesai -- bukan menebak-nebak apakah
 *    gerbang akan muncul.
 *  - Penutupan memakai KLIK PROGRAMATIK pada tombol gerbang, bukan
 *    klik WebDriver. Klik WebDriver adalah user gesture sungguhan, jadi
 *    `requestFullscreen()` bisa diterima, ruang ujian masuk mode layar
 *    penuh, dan hasil test berubah antara Chrome headed/headless. Klik
 *    JS tidak punya user activation: `requestFullscreen()` ditolak,
 *    handler tetap menutup gerbang lewat `finally`, dan ruang ujian
 *    berjalan normal -- persis aliran degradasi yang memang didesain.
 */
trait DismissingFullscreenGate
{
    /**
     * Tunggu instalasi `fullscreen.js` selesai, validasi keadaan gerbang,
     * lalu tutup lewat tombolnya.
     */
    protected function dismissFullscreenGate(Browser $browser): void
    {
        // Penanda instalasi: ditulis SEBELUM gerbang dibuka (atau saat
        // modul memutuskan untuk tidak aktif), jadi begitu nilai ini ada,
        // keadaan gerbang sudah final.
        $browser->waitUntil(
            'return document.documentElement.dataset.fullscreenGate !== undefined;',
            5
        );

        // Kalau peramban mendukung fullscreen, gerbang harus benar-benar
        // terbuka -- tanpa assertion ini, test tetap hijau walau gerbang
        // gagal muncul padahal `fullscreenGate === 'ready'`. Kalau tidak
        // didukung (iPhone / policy), gerbang memang tidak boleh ada;
        // jalur degradasi senyap inilah yang divalidasi.
        //
        // Skrip `waitUntil` WAJIB berupa SATU ekspresi yang diawali
        // `return `: Dusk men-prepend `return ` kalau tidak, dan
        // deklarasi `const` di awal akan berubah jadi `return const ...`
        // (sintaks invalid) -- kegagalan yang mudah sekali terlewat.
        $browser->waitUntil(
            "return document.documentElement.dataset.fullscreenGate !== 'ready'"
            .' || document.getElementById(\'exam-fullscreen-gate\')?.open === true;',
            5
        );

        $browser->script(
            "const button = document.querySelector('#exam-fullscreen-gate [data-exam-fullscreen-enter]');"
            .'if (button !== null) { button.click(); }'
        );

        $browser->waitUntil(
            "return document.getElementById('exam-fullscreen-gate')?.open !== true;",
            5
        );
    }
}
