/**
 * Timer hitung mundur ruang ujian.
 *
 * Dipisah dari `room.js` karena modul ini punya SATU konsumen tambahan:
 * heartbeat..auto-save harus bisa mengoreksi angka di layar dari
 * `remaining_seconds` server, dan itu tidak mungkin kalau penghitungnya
 * terkunci di dalam modul navigasi.
 *
 * Batas tanggung jawab: TAMPILAN. Modul ini tidak pernah memutuskan
 * "waktu sudah habis" -- itu keputusan server, yang hanya diketahui lewat
 * heartbeat atau lewat penolakan 403. Mengubah angka `data-remaining`
 * lewat Inspect Element hanya mengubah angka di layar; `deadline` di
 * server tetap menolak jawaban setelah waktu habis, apa pun yang
 * dilakukan browser.
 *
 * Tidak ada akses DOM di lingkup modul, jadi seluruh helper-nya bisa
 * diuji langsung dengan `node --test` tanpa browser.
 */

/**
 * Ubah detik menjadi "MM:SS" atau "HH:MM:SS".
 *
 * Fungsi murni, dijaga tetap murni supaya format dan koreksi drift bisa
 * diuji tanpa DOM -- lihat `tests/js/timer.test.mjs`.
 *
 * @param {number} totalSeconds
 * @returns {string}
 */
export function formatRemaining(totalSeconds) {
    const safe = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const hours = Math.floor(safe / 3600);
    const minutes = Math.floor((safe % 3600) / 60);
    const seconds = safe % 60;
    const pad = (value) => String(value).padStart(2, '0');

    return hours > 0
        ? `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`
        : `${pad(minutes)}:${pad(seconds)}`;
}

/**
 * Apakah angka di layar perlu diluruskan dengan angka server.
 *
 * Jawabannya TIDAK selalu "ya". Menyalin `remaining_seconds` mentah
 * setiap 20 detik membuat angka di layar berkedip: satu request yang
 * telat 100 ms sudah cukup untuk menggeser timer satu detik, dan siswa
 * akan melihat angka yang mundur-maju tanpa alasan jelas.
 *
 * Karena itu selisih kecil diabaikan, dan yang besar diperbaiki. Ambang
 * standarnya 3 detik -- cukup besar untuk menutup jeda throttle timer
 * browser di tab latar (yang bisa >= 1 menit), cukup kecil untuk tetap
 * akurat.
 *
 * @param {number} localSeconds angka yang sedang tampil
 * @param {number} serverSeconds angka dari `state.remaining_seconds`
 * @param {number} [threshold] detik minimum sebelum diluruskan
 * @returns {boolean}
 */
export function shouldCorrect(localSeconds, serverSeconds, threshold = 3) {
    const drift = Math.abs((Number(localSeconds) || 0) - (Number(serverSeconds) || 0));

    return drift >= threshold;
}

/**
 * Buat penghitung yang menempel pada satu elemen.
 *
 * @param {HTMLElement|null} element
 * @param {{onExpire?: () => void, warnAtSeconds?: number}} options
 */
export function createTimer(element, options = {}) {
    const { onExpire = null, warnAtSeconds = 300 } = options;

    let remaining = 0;
    let intervalId = null;
    let expired = false;

    function render() {
        if (!element) {
            return;
        }

        element.textContent = formatRemaining(remaining);
        // Merah di sisa <= 5 menit, sebagai penanda waktu hampir habis.
        element.classList.toggle('text-danger', remaining > 0 && remaining <= warnAtSeconds);
    }

    function tick() {
        if (remaining > 0) {
            remaining -= 1;
        }

        render();

        /*
         * `onExpire` hanya dipanggil SATU kali. Tanpa penjaga ini, hitungan
         * tetap berjalan di 0 dan pemanggilnya (heartbeat) akan menembak
         * server terus-menerus selama siswa membiarkan halaman terbuka
         * melewati deadline.
         */
        if (remaining === 0 && !expired) {
            expired = true;
            onExpire?.();
        }
    }

    return {
        /**
         * Set nilai lalu render. Tidak menyentuh interval yang sedang jalan.
         *
         * @param {number} seconds
         */
        set(seconds) {
            remaining = Math.max(0, Math.floor(Number(seconds) || 0));
            expired = false;
            render();
        },

        start() {
            if (intervalId !== null) {
                return;
            }

            intervalId = window.setInterval(tick, 1000);
        },

        stop() {
            if (intervalId === null) {
                return;
            }

            window.clearInterval(intervalId);
            intervalId = null;
        },

        /**
         * Luruskan angka di layar dengan angka server.
         *
         * @param {number} serverSeconds
         * @param {number} [threshold]
         * @returns {boolean} true kalau memang ada yang diluruskan
         */
        correct(serverSeconds, threshold = 3) {
            if (!shouldCorrect(remaining, serverSeconds, threshold)) {
                return false;
            }

            this.set(serverSeconds);

            return true;
        },

        remaining() {
            return remaining;
        },

        isExpired() {
            return expired;
        },
    };
}
