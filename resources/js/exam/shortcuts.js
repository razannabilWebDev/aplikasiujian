/**
 * Pemeriksa jalan pintas keyboard untuk guard ruang ujian.
 *
 * Sengaja dipisah dari `guard.js` dengan SATU alasan yang sama seperti
 * `guard-queue.js`: berkas ini bebas dependency dan tidak menyentuh DOM,
 * jadi bisa diuji langsung dengan `node --test` tanpa peramban.
 * `guard.js` menarik `bridge.js` yang menarik `toast.js`, dan `toast.js`
 * menyentuh `document` — satu import itu sudah membuat test Node gagal.
 *
 * Kedua fungsi murni MEMERIKSA, tidak pernah `preventDefault()`: keputusan
 * memblokir dan mencatat tetap di `guard.js` supaya satu kejadian tidak
 * berakhir di dua tempat yang bisa berbeda pendapat.
 */

/**
 * Apakah kombinasi tombol ini mencoba membuka alat pengembang?
 *
 * F12 dan Ctrl/⌘+Shift+I/J/C tidak bisa diblokir total (DevTools tetap
 * bisa dibuka lewat menu peramban), tapi `preventDefault()` menahan
 * sebagian besar jalan pintas pada Chrome, Edge, dan Firefox — persis
 * niat Catatan Teknis № 28: diblokir sebaik mungkin, dan tetap dicatat
 * (bobot 1) supaya ada jejaknya.
 *
 * `Ctrl+Shift+C` (inspeksi elemen) ikut dianggap devtools. Saat fokus di
 * `textarea` ini tidak mengganggu pengetikan karena kombinasi tersebut
 * tidak punya arti teks di peramban.
 *
 * @param {KeyboardEvent} event
 * @returns {boolean}
 */
export function isDevtoolsShortcut(event) {
    if (event.key === 'F12') {
        return true;
    }

    return (event.ctrlKey || event.metaKey)
        && event.shiftKey
        && (event.key === 'I' || event.key === 'J' || event.key === 'C');
}

/**
 * Apakah tombol ini mencoba mengambil gambar layar atau mencetak halaman?
 *
 * Dua jalur yang bisa ditahan `preventDefault()` di dalam peramban:
 *
 *  - `PrintScreen` / `Print` — tombol layar. Catatan jujurnya: di beberapa
 *    peramban OS tetap menangkap layar sebelum `keydown` sampai ke
 *    halaman, jadi ini BEST EFFORT, bukan jaminan. Jejaknya tetap dicatat
 *    (`screenshot_attempt`, bobot 0).
 *  - Ctrl/⌘ + P — dialog cetak peramban. Isi ruang ujian sendiri sudah
 *    dikosongkan oleh `@media print` di `resources/css/app.css`, jadi
 *    bahkan kalau pintu ini lolos, yang tercetak hanya halaman kosong.
 *
 * `Ctrl+Shift+P` sengaja TIDAK ikut: di Chrome/Firefox itu jalan pintas
 * command menu / mode peramban, bukan cetak.
 *
 * @param {KeyboardEvent} event
 * @returns {boolean}
 */
export function isCaptureShortcut(event) {
    if (event.key === 'PrintScreen' || event.key === 'Print') {
        return true;
    }

    return (event.ctrlKey || event.metaKey)
        && !event.shiftKey
        && !event.altKey
        && (event.key === 'p' || event.key === 'P');
}
