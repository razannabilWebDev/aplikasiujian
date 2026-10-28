/**
 * Guard ruang ujian (sub-tahap 1B3a + 1B3b + blokir cetak/ambil gambar).
 *
 * Mencegah, mencatat, lalu memberi tahu SEKALI. Tidak ada satu pun
 * handler yang menutup sesi:
 *
 *  - 1B3a (BLOKIR, bobot 0): `{type}right_click`, `{type}copy`,
 *    `{type}text_cut`, `{type}paste` -- dicegah total di client dan
 *    dicatat sebagai log bobot 0, `violation_count` tidak bergerak.
 *    `selectstart` tetap dicegah, tetapi SENYAP: tanpa toast dan tanpa
 *    log (lihat catatan pada `BLOCKED_EVENTS`).
 *  - Blokir cetak/ambil gambar (BLOKIR, bobot 0): PrintScreen, Ctrl+P,
 *    dan `beforeprint` dicatat `screenshot_attempt`. Pencetakan sendiri
 *    dikosongkan `@media print` -- peramban tidak bisa memblokir
 *    tangkapan layar level OS, jadi ini best effort + jejak, bukan
 *    jaminan (lihat `skills/pc_lockdown.md`).
 *  - 1B3b (DETEKSI, bobot 1): `{type}tab_switch`, `{type}fullscreen_exit`,
 *    `{type}window_blur`, `{type}devtools` -- tidak bisa dicegah, hanya
 *    diamati; tetap dicatat sebagai log bobot 1 (Catatan Teknis № 28).
 *
 * Auto-submit 3-strike sudah dimatikan; pemicunya hanya `deadline` habis
 * dan client diam lebih dari 60 detik (sub-tahap 1C).
 *
 * Aturan yang tidak boleh dilanggar:
 *
 *  - PENCEGAHAN. Semua listener dipasang di `document` dalam fase
 *    BUBBLE, bukan di elemen soal. Kalau dipasang di elemen soal, siswa
 *    tinggal menyalin teks soal dengan listener yang belum terpasang --
 *    listener ditambahkan saat DOM siap, dan `user-select: none` baru
 *    aktif setelah CSS dimuat.
 *
 *  - KECUALIAN TEKS AREA. Soal uraian tetap ada, jadi
 *    `copy`, `cut`, `paste`, dan `selectstart` TIDAK diblokir ketika
 *    target-nya bisa diedit. Tanpa pengecualian ini siswa tidak bisa
 *    memindahkan kursor di dalam jawabannya sendiri, dan yang lebih buruk
 *    `user-select: none` di area soal ikut mematikan seleksi di dalam
 *    `textarea` pada sebagian peramban. Sisanya tetap tercatat.
 *
 *  - SELEKSI SENYAP. Menyorot teks bukan bukti kecurangan: `selectstart`
 *    juga menyala saat siswa sekadar mengklik teks untuk menempatkan
 *    kursor. Dulu kejadian itu memunculkan toast dan tercatat sebagai
 *    `selection_blocked`, sehingga laporan pengawas dipenuhi false
 *    positive. Sejak 2026-10-22 pencegahan seleksi tetap berjalan
 *    (`preventDefault()` + `user-select: none` di `app.css`), tetapi
 *    tanpa toast dan tanpa log. Percobaan menyalin yang sungguhan tetap
 *    tercatat lewat `copy`/`cut`/`paste`.
 *
 *  - DETEKSI TANPA TOAST. Deteksi bobot 1 (pindah tab, keluar fullscreen,
 *    kehilangan fokus) dicatat senyap: siswa tidak diberi tahu jatahnya
 *    (keputusan № 25) dan deretan notifikasi hanya menambah distraksi.
 *    Hanya `devtools` yang dapat ditahan `preventDefault()` yang
 *    mendapat satu toast, seragam dengan blok lain.
 *
 *  - DIAM SAAT GAGAL. Kesalahan pengiriman tidak pernah jadi toast.
 *    429 di sini berarti kuota `exam-poll` habis, dan memberi tahu siswa
 *    tentang itu hanya menambah ketakutan tanpa ada yang bisa ia lakukan.
 *    Yang penting antreannya tidak menumpuk: throttle sudah membatasi laju
 *    sebelum permintaan pertama dikirim.
 */

import Toast from '../toast';
import { readConfig, send } from './bridge';
import { DEFAULT_THROTTLE_MS, createThrottle, describeEntry } from './guard-queue';
import { isCaptureShortcut, isDevtoolsShortcut } from './shortcuts';

/**
 * Target yang boleh disalin, dipotong, dan ditempel.
 *
 * `[contenteditable]` ikut karena sorgumnya tidak dikunci di markup --
 * kalau nanti ada editor soal uraian yang memakai `contenteditable`,
 * pengecualian ini otomatis ikut berlaku tanpa perlu diubah lagi.
 */
const EDITABLE_SELECTOR = 'textarea, [contenteditable=""], [contenteditable="true"]';

/**
 * Peristiwa yang diblokir, dipetakan ke jenis pelanggaran.
 *
 * `message` ditampilkan ke siswa. Isinya sengaja TIDAK menyebut jumlah,
 * sisa jatah, atau nama jenis secara teknis ("klik kanan diblokir")
 * -- cukup memberi tahu aksinya dinonaktifkan, supaya siswa tidak
 * menebak-nebak batas apa yang berlaku. Aturan mainnya: satu toast per
 * jenis per sesi, lihat `notified` di bawah.
 *
 * `silent: true` mematikan toast DAN log untuk satu peristiwa. Hanya
 * `selectstart` yang memakainya: pencegahannya tetap perlu, tetapi
 * kejadiannya terlalu mudah terpicu oleh interaksi biasa (klik untuk
 * menempatkan kursor) untuk dianggap pelanggaran.
 */
const BLOCKED_EVENTS = [
    {
        event: 'contextmenu',
        type: 'right_click',
        message: 'Klik kanan dinonaktifkan selama ujian berlangsung.',
    },
    {
        event: 'copy',
        type: 'copy',
        message: 'Menyalin teks soal dinonaktifkan.',
    },
    {
        event: 'cut',
        type: 'text_cut',
        message: 'Memotong teks soal dinonaktifkan.',
    },
    {
        event: 'paste',
        type: 'paste',
        message: 'Menempel teks dinonaktifkan.',
    },
    {
        /*
         * Seleksi dicegah, tetapi tidak di-toast dan tidak dicatat. `type`
         * hanya dipertahankan agar bentuk entri tetap seragam; dengan
         * `silent`, nilainya tidak pernah dikirim ke server.
         */
        event: 'selectstart',
        type: 'selection_blocked',
        message: 'Menyorot teks soal dinonaktifkan.',
        silent: true,
    },
];

/**
 * Apakah target kejadian bisa diedit siswa?
 *
 * `target` dari listener di `document` adalah elemen terdalam yang
 * dikenai peristiwa -- jadi untuk shortcut keyboard, itu `textarea` yang
 * sedang difokus, bukan `<body>`. Inilah yang membuat pengecualian
 * textarea bekerja tanpa perlu memeriksa `activeElement` terpisah.
 *
 * @param {EventTarget|null} target
 * @returns {boolean}
 */
function isEditableTarget(target) {
    return target instanceof Element && target.closest(EDITABLE_SELECTOR) !== null;
}

/**
 * Pasang guard.
 *
 * @param {{config?: Object}} options `config` dioper agar blok
 *   `#exam-config` tidak perlu dibaca dua kali. Kalau tidak diberi,
 *   modul membacanya sendiri dan quietly berhenti kalau blok itu tidak
 *   ada -- `room.js` sudah menampilkan toast untuk kasus itu.
 * @returns {{record: (type: string) => void, stop: () => void}|null}
 *   null kalau tidak ada endpoint. `record()` dipakai `fullscreen.js`
 *   mencatat upaya kembali ke layar penuh yang ditolak peramban lewat
 *   throttle yang sama, supaya tidak ada jalur pengiriman kedua.
 */
export function installGuard({ config = null } = {}) {
    let resolved = config;

    if (resolved === null) {
        try {
            resolved = readConfig();
        } catch {
            return null;
        }
    }

    const url = resolved?.endpoints?.violation;

    // Tanpa endpoint, memasang listener hanya menghasilkan log
    // hilang tanpa jejak. Lebih baik ruang ujian berjalan tanpa guard
    // daripada Diam-diam tidak merekam apa pun.
    if (typeof url !== 'string' || url === '') {
        return null;
    }

    const intervalMs = Number(resolved.guard_throttle_ms) || DEFAULT_THROTTLE_MS;
    const throttle = createThrottle(intervalMs);

    /*
     * Satu toast per jenis per SESI, bukan per kejadian. Tanpa itu,
     * siswa yang menahan klik kanan akan mendapat puluhan toast dan
     * blokir terasa lambat. Dengan itu blokir tetap terasa disengaja
     * (siswa tahu aksinya dinonaktifkan) tapi tidak pernah berubah
     * jadi deretan notifikasi.

     * "Sekali per jenis" cukup untuk 1B3a, karena yang dijaga di sini
     * hanya pengalaman yang terlihat, bukan penghitungan. Penghitungan
     * murni milik 1B3b.
     */
    const notified = new Set();

    let stopped = false;
    let timer = null;

    /*
     * Penunda pemeriksaan `window_blur` (lihat `onWindowBlur`). Disimpan
     * supaya bisa dibatalkan di `stop()` -- kalau sesi final di detik yang
     * sama dengan blur, catatan basi tidak boleh menyala setelah mati.
     */
    let blurCheckTimer = null;

    function dispatch(entry, { keepalive = false } = {}) {
        /*
         * Sengaja tidak di-`await` di jalur throttle dan tidak pernah
         * dilempar ke pemanggil. `send()` sudah melempar `RequestError`
         * untuk semua kegagalan; di sini semuanya ditelan. Rinciannya
         * ada di docblock berkas ini.
         */
        send(url, {
            method: 'POST',
            keepalive,
            body: {
                violation_type: entry.type,
                description: describeEntry(entry),
            },
        }).catch(() => {
            // Diam. Lihat docblock: 429 di sini tidak ada yang bisa
            // dilakukan siswa, dan memberi tahu tidak memperbaiki apa pun.
        });
    }

    function pump() {
        const entry = throttle.take(Date.now());

        if (entry) {
            dispatch(entry);
        }

        /*
         * Kalau masih ada yang tertunda, jadwalkan percobaan berikut
         * tepat setelah jeda global habis. Tanpa ini, kejadian kedua
         * yang jatuh di dalam jendela throttle hanya akan terkirim saat
         * halaman ditutup -- lognya benar tapi terlambat.
         */
        if (throttle.isPending() && timer === null) {
            timer = window.setTimeout(() => {
                timer = null;

                pump();
            }, intervalMs);
        }
    }

    function flush() {
        if (stopped) {
            return;
        }

        if (timer !== null) {
            window.clearTimeout(timer);
            timer = null;
        }

        /*
         * `keepalive: true` supaya request tetap dikirim walau dokumen
         * sedang dibongkar. Batasnya 64 kB per request dan payload-nya
         * cuma puluhan byte, jadi aman.
         *
         * Sengaja tidak di-`await`: saat `pagehide` datang, tidak ada
         * jaminan serial yang memblokir pengiriman. Kirim semuanya
         * sekaligus dan biarkan browser yang mengurusnya.
         */
        throttle.drain().forEach((entry) => {
            dispatch(entry, { keepalive: true });
        });
    }

    function onVisibilityChange() {
        if (document.visibilityState !== 'hidden') {
            return;
        }

        /*
         * Dokumen tersembunyi = siswa tidak sedang melihat ujian (bobot
         * 1, `tab_switch`). Ini tidak bisa dicegah -- hanya diamati --
         * jadi dicatat tanpa toast. `pump()` mengirim lewat throttle
         * global yang sama dengan jenis lain, lalu `flush()` tetap
         * mengosongkan antrean lain dengan `keepalive`.
         */
        throttle.record('tab_switch');

        pump();

        flush();
    }

    const attached = [];

    BLOCKED_EVENTS.forEach(({ event, type, message, silent = false }) => {
        const handler = (domEvent) => {
            if (stopped) {
                return;
            }

            if (isEditableTarget(domEvent.target)) {
                // Pengecualian textarea: tidak diblokir, tidak dicatat.
                return;
            }

            domEvent.preventDefault();

            /*
             * `silent`: pencegahan sudah dilakukan `preventDefault()` di
             * atas, lalu berhenti. Tanpa toast (interaksi biasa bukan
             * pelanggaran) dan tanpa log (tidak ada yang perlu dibaca
             * pengawas dari sekadar menempatkan kursor).
             */
            if (silent) {
                return;
            }

            if (!notified.has(type)) {
                notified.add(type);

                Toast.warning(message, 'Aksi dinonaktifkan');
            }

            throttle.record(type);

            pump();
        };

        document.addEventListener(event, handler);

        attached.push({ event, handler });
    });

    /*
     * Jalan pintas keyboard: alat pengembang (F12 / Ctrl+Shift+I/J/C) dan
     * ambil gambar / cetak (PrintScreen / Ctrl+P). Keduanya satu-satunya
     * deteksi yang tetap bisa ditahan `preventDefault()` di level
     * peramban, jadi masing-masing mendapat satu toast per sesi --
     * seragam dengan blok lain.
     *
     * Pengecualian `isEditableTarget` sengaja TIDAK dipakai di sini:
     * Ctrl+P tetap harus diblokir meski fokus di `textarea`, karena yang
     * dicetak seluruh halaman, bukan isinya.
     */
    const keydownHandler = (domEvent) => {
        if (stopped) {
            return;
        }

        if (isDevtoolsShortcut(domEvent)) {
            domEvent.preventDefault();

            if (!notified.has('devtools')) {
                notified.add('devtools');

                Toast.warning('Alat pengembang dinonaktifkan selama ujian berlangsung.', 'Aksi dinonaktifkan');
            }

            throttle.record('devtools');

            pump();

            return;
        }

        if (!isCaptureShortcut(domEvent)) {
            return;
        }

        domEvent.preventDefault();

        if (!notified.has('screenshot_attempt')) {
            notified.add('screenshot_attempt');

            Toast.warning(
                'Mengambil gambar atau mencetak layar ujian tidak diizinkan selama ujian berlangsung.',
                'Aksi dinonaktifkan',
            );
        }

        throttle.record('screenshot_attempt');

        pump();
    };

    document.addEventListener('keydown', keydownHandler);

    attached.push({ event: 'keydown', handler: keydownHandler });

    /*
     * Pencetakan lewat MENU peramban (Ctrl+P sudah ditahan di atas, tapi
     * menu peramban tidak punya jalan pintas yang bisa dicegah). Tidak
     * ada `preventDefault()` di sini: `beforeprint` tidak bisa dibatalkan
     * secara andal di semua peramban. Yang menjaga isi ujian tetap adalah
     * `@media print` di `resources/css/app.css` yang mengosongkan
     * `body.exam-body` -- siswa tetap meninggalkan jejak `screenshot_attempt`.
     */
    const beforePrintHandler = () => {
        if (stopped) {
            return;
        }

        throttle.record('screenshot_attempt');

        pump();
    };

    window.addEventListener('beforeprint', beforePrintHandler);

    attached.push({ event: 'beforeprint', handler: beforePrintHandler, target: window });

    /*
     * Keluar layar penuh (bobot 1). Deteksi ini tetap SENYAP (tanpa
     * toast baru -- Catatan Teknis № 28): yang menagih siswa adalah
     * modal paksa kembali dari `fullscreen.js`, bukan notifikasi.
     * Saat `fullscreenchange` datang karena MASUK fullscreen,
     * `fullscreenElement` terisi dan dilewati.
     *
     * Ruang ujian kini MEMAKSA layar penuh lewat gerbang
     * (`resources/js/exam/fullscreen.js`), jadi hampir setiap keluar akan
     * tercatat di sini -- persis yang diinginkan PRD § 2B.
     */
    const fullscreenHandler = () => {
        if (stopped) {
            return;
        }

        const active = document.fullscreenElement ?? document.webkitFullscreenElement;

        if (active) {
            return;
        }

        throttle.record('fullscreen_exit');

        pump();
    };

    document.addEventListener('fullscreenchange', fullscreenHandler);

    attached.push({ event: 'fullscreenchange', handler: fullscreenHandler });

    /*
     * Jendela kehilangan fokus (bobot 1), dengan dedupe terhadap
     * `tab_switch`: pindah tab memicu `blur` DAN
     * `visibilitychange -> hidden` hampir bersamaan. Mencatat keduanya
     * akan menggandakan counter untuk satu aksi fisik. Maka `blur`
     * ditunda satu macrotask -- kalau setelahnya dokumen ternyata
     * tersembunyi, cukup `tab_switch` yang tercatat; kalau tidak (fokus
     * pindah ke chrome peramban / DevTools yang menempel), barulah
     * `window_blur` dicatat.
     */
    const onWindowBlur = () => {
        if (stopped) {
            return;
        }

        if (blurCheckTimer !== null) {
            window.clearTimeout(blurCheckTimer);
        }

        blurCheckTimer = window.setTimeout(() => {
            blurCheckTimer = null;

            if (stopped || document.visibilityState === 'hidden') {
                return;
            }

            throttle.record('window_blur');

            pump();
        }, 0);
    };

    window.addEventListener('blur', onWindowBlur);

    attached.push({ event: 'blur', handler: onWindowBlur, target: window });

    /*
     * Dua peristiwa, satu funsinya. `visibilitychange` lebih andal
     * (jalan sebelum `pagehide` dan sempat menunggu promise), dan
     * `drain()` mengosongkan antrean, jadi termasuk ketika keduanya
     * tetap terpanggil tidak ada yang terkirim dua kali.
     */
    document.addEventListener('visibilitychange', onVisibilityChange);
    window.addEventListener('pagehide', flush);

    attached.push({ event: 'visibilitychange', handler: onVisibilityChange });
    attached.push({ event: 'pagehide', handler: flush, target: window });

    return {
        /**
         * Kirim SEKARANG seluruh antrean pelanggaran yang masih tertunda.
         *
         * Dipakai `room.js` sebelum reload yang disengaja (tombol Back).
         * Reload membuang dokumen, dan tanpa ini entri yang belum
         * melewati jeda throttle akan hilang dari laporan pengawas.
         * `flush()` memakai `keepalive`, jadi request tetap jalan walau
         * halaman sedang dibongkar.
         */
        flushNow() {
            flush();
        },

        /**
         * Catat satu pelanggaran lewat throttle global yang sama,
         * tanpa toast. Dipakai `fullscreen.js` saat peramban menolak
         * memaksa kembali ke layar penuh: jejaknya harus masuk, tapi
         * siswa tidak boleh dikunci di luar ujian.
         *
         * @param {string} type salah satu nilai `ViolationType`
         */
        record(type) {
            if (stopped) {
                return;
            }

            throttle.record(type);

            pump();
        },

        /**
         * Berhenti merekam. Dipanggil saat server menyatakan sesi sudah
         * final: setelah itu setiap POST hanya menghasilkan 409, dan
         * membakar kuota untuk tidak ada gunanya.
         */
        stop() {
            stopped = true;

            if (timer !== null) {
                window.clearTimeout(timer);
                timer = null;
            }

            if (blurCheckTimer !== null) {
                window.clearTimeout(blurCheckTimer);
                blurCheckTimer = null;
            }

            attached.forEach(({ event, handler, target = document }) => {
                target.removeEventListener(event, handler);
            });
        },
    };
}
