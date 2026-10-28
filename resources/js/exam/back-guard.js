/**
 * Penjaga tombol Back ruang ujian.
 *
 * Tujuan produk: siswa tidak bisa "keluar" dari ruang ujian hanya dengan
 * menekan Back/Alt+Left. Setiap percobaan kembali akan menahan dokumen
 * di tempatnya, lalu `room.js` memuat ulang halaman supaya timer,
 * heartbeat, dan status sesi diambil ulang dari server.
 *
 * Cara kerjanya murni history API, tanpa `beforeunload`:
 *
 *   1. Saat dipasang, satu entry history "penjaga" ditambahkan dengan
 *      URL yang sama. Entry ini yang pertama kali dicapai saat Back
 *      ditekan, sehingga tidak ada navigasi ke dokumen lain.
 *   2. `popstate` menyala setiap kali entry berubah. Handler WAJIB
 *      menambahkan penjaga baru SECARA SINKRON sebelum melakukan apa pun
 *      yang asinkron. Kalau tidak, Back yang ditekan dua kali cepat akan
 *      lolos ke dokumen sebelumnya sebelum reload sempat berjalan.
 *   3. `onBlocked` baru dipanggil sekali per percobaan (flag
 *      `handling`); pemanggil yang memutuskan apakah halaman di-reload
 *      atau tidak.
 *
 * Yang tidak dilakukan di sini:
 *
 *  - Tidak ada keputusan "sesi sudah selesai". `isActive()` disediakan
 *    `room.js`; begitu sesi final/terkunci, penjaga diam dan siswa
 *    boleh meninggalkan halaman.
 *  - Tidak menyentuh `location.href` maupun `location.reload()`.
 *    Semua efek samping ada di pemanggil supaya urutan flush auto-save
 *    -> stop modul -> reload tetap satu tempat.
 */

/**
 * @param {{
 *   isActive?: () => boolean,
 *   url?: () => string,
 *   onBlocked?: (() => void)|null,
 * }} [options]
 * @returns {{stop: () => void}|null}
 */
export function installBackGuard({
    isActive = () => true,
    url = () => window.location.href,
    onBlocked = null,
} = {}) {
    if (
        typeof window === 'undefined'
        || typeof window.history?.pushState !== 'function'
    ) {
        return null;
    }

    let stopped = false;
    let handling = false;

    /**
     * Tambahkan entry penjaga. `replaceState` milik `room.js` hanya
     * mengubah entry paling atas, jadi entry sebelumnya bisa menyimpan
     * hash soal yang lama. Karena itu URL selalu diambil ulang dari
     * `url()` -- bukan dari `window.location.href` yang sudah berubah
     * oleh traversal history.
     */
    function pushSentinel() {
        try {
            window.history.pushState(
                { examBackGuard: true },
                '',
                url() || window.location.href,
            );
        } catch {
            // History diblokir (mode privasi ketat / iframe sandbox):
            // biarkan halaman berjalan tanpa penjaga daripada melempar
            // error yang mematikan seluruh `room.js`.
        }
    }

    function onPopState() {
        if (stopped) {
            return;
        }

        // Sesi sudah final/terkunci: Back adalah jalan keluar yang sah.
        if (!isActive()) {
            return;
        }

        /*
         * Entry ber-state penjaga berarti traversal menuju entry yang
         * KITA buat sendiri (mis. tombol Forward). Itu bukan percobaan
         * keluar, dan menambah penjaga lagi hanya menumpuk history.
         */
        if (window.history.state?.examBackGuard === true) {
            return;
        }

        pushSentinel();

        if (handling) {
            return;
        }

        handling = true;

        try {
            onBlocked?.();
        } catch {
            // Kalau pemanggil gagal menyiapkan reload, jangan biarkan
            // penjaga mati permanen: percobaan Back berikutnya boleh
            // mencoba lagi.
            handling = false;
        }
    }

    /*
     * Jangan menambah penjaga baru kalau entry saat ini SUDAH penjaga.
     * Reload mempertahankan state history, dan `room.js` sekarang
     * memakai `replaceState(history.state, ...)` sehingga penanda ini
     * tidak terhapus saat hash soal diperbarui. Tanpa penjagaan ini,
     * setiap siklus Back -> reload menambah satu entry history dan
     * siswa harus menekan Back berkali-kali setelah ujian selesai.
     */
    if (window.history.state?.examBackGuard !== true) {
        pushSentinel();
    }

    window.addEventListener('popstate', onPopState);

    return {
        stop() {
            if (stopped) {
                return;
            }

            stopped = true;

            window.removeEventListener('popstate', onPopState);
        },
    };
}
