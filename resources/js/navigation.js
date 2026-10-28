/**
 * Kesegaran halaman saat kembali lewat tombol Back/Forward.
 *
 * Chrome (dan peramban modern lain) menyimpan halaman yang baru
 * ditinggalkan di **back/forward cache (bfcache)**. Saat siswa menekan
 * Back lalu Forward, dokumen lama dihidupkan kembali TANPA request ke
 * server -- lengkap dengan state JavaScript-nya yang sudah dibekukan.
 * Di ruang ujian itu berbahaya: `timer.js` dan `heartbeat.js` sudah
 * di-`stop()` oleh `pagehide`, jadi halaman bisa menampilkan sisa waktu
 * yang beku, dan daftar ujian yang sudah berubah tetap terlihat basi.
 *
 * `meta http-equiv="Cache-Control"` di layout TIDAK menyelesaikan ini.
 * Meta tag bukan header HTTP, dan sejak 2025 Chrome justru tetap
 * mengizinkan bfcache untuk respons `Cache-Control: no-store`. Satu-
 * satunya cara yang dijamin adalah memaksa request ulang dari sisi
 * halaman ketika browser memberi tahu bahwa dokumen dipulihkan dari
 * cache.
 *
 * Aturan yang tidak boleh dilanggar:
 *
 *  - HANYA reload ketika `event.persisted === true`. Nilai itu berarti
 *    "dokumen ini diambil dari bfcache". Load biasa selalu
 *    `persisted === false` dan TIDAK boleh di-reload -- kalau tidak,
 *    setiap halaman akan reload tanpa henti.
 *  - Listener dipasang di level modul, bukan menunggu DOMContentLoaded.
 *    `pageshow` pertama menyala setelah `load`, jadi listener yang
 *    dipasang saat modul dievaluasi sudah cukup awal; dan pada restore
 *    bfcache listener lama memang masih hidup.
 *
 * Untuk navigasi Back yang bukan bfcache, browser sudah melakukan
 * request dokumen baru. Laravel/Symfony mengirim `Cache-Control:
 * no-cache, private` pada respons HTML, sehingga cache disk pun wajib
 * revalidasi ke server -- tidak perlu reload tambahan di sini.
 */

/**
 * Apakah dokumen dipulihkan dari bfcache?
 *
 * Dipisah dari `installRestoreReload()` supaya bisa diuji tanpa DOM.
 *
 * @param {{persisted?: boolean}|null|undefined} event
 * @returns {boolean}
 */
export function shouldReloadOnRestore(event) {
    return event?.persisted === true;
}

/**
 * Pasang pemaksa reload saat halaman dipulihkan dari bfcache.
 *
 * @param {{
 *   target?: EventTarget,
 *   reload?: () => void,
 * }} [options]
 * @returns {() => void} fungsi untuk melepas listener (dipakai test)
 */
export function installRestoreReload({
    target = window,
    reload = () => window.location.reload(),
} = {}) {
    const onPageShow = (event) => {
        if (shouldReloadOnRestore(event)) {
            reload();
        }
    };

    target.addEventListener('pageshow', onPageShow);

    return () => target.removeEventListener('pageshow', onPageShow);
}
