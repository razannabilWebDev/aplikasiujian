/**
 * Jembatan HTTP ruang ujian.
 *
 * SATU tempat yang tahu bentuk respons, cara mengirim CSRF, dan -- yang
 * paling penting -- apa yang harus dilakukan terhadap setiap kode status.
 * Semua modul lain (autosave, heartbeat, submit) mengirim lewat sini,
 * supaya tabel kode status di `tasklist.md` punya tepat satu
 * implementasi, bukan lima salinan yang bisa berbeda satu baris.
 *
 * Yang tidak boleh dilanggar:
 *  - Token CSRF SELALU dibaca dari `<meta name="csrf-token">`. Semua
 *    endpoint ruang ujian ada di grup middleware `web`, jadi setiap POST
 *    tanpa token akan kena 419.
 *  - `state` dari server adalah satu-satunya sumber kebenaran. Modul lain
 *    tidak pernah menyimpulkan "waktu sudah habis" atau "sesi sudah final"
 *    dari perhitungan browser sendiri.
 *  - Tidak ada `innerHTML` di jalur ini. Semua teks dari server masuk ke UI
 *    lewat `textContent` (di dalam Toast).
 */

import Toast from '../toast';

const CONFIG_ELEMENT_ID = 'exam-config';

/**
 * Penanda di sessionStorage: "reload untuk 419 sudah pernah dicoba".
 * Tanpa ini, halaman yang token CSRF-nya sudah mati akan melakukan
 * reload tanpa henti, karena setiap POST berikutnya kena 419 lagi --
 * dan setiap 419 itu memicu reload lagi.
 */
const CSRF_RELOAD_FLAG = 'exam:csrf-reloaded';

let cachedConfig = null;

/* ------------------------------------------------------------------ */
/* Konfigurasi dari server                                            */
/* ------------------------------------------------------------------ */

/**
 * Baca blok `#exam-config` yang dirender `room.blade.php`.
 *
 * Path endpoint diambil dari `route()` di server, bukan disusun ulang di
 * sini. Kalau suatu saat path-nya berubah, hanya `routes/web.php` yang
 * perlu diedit.
 *
 * @returns {Object}
 */
export function readConfig() {
    if (cachedConfig !== null) {
        return cachedConfig;
    }

    const element = document.getElementById(CONFIG_ELEMENT_ID);

    if (!element) {
        throw new Error(
            `Elemen #${CONFIG_ELEMENT_ID} tidak ditemukan. Ruang ujian tidak `
            + 'bisa menjalankan auto-save tanpa konfigurasi dari server.',
        );
    }

    cachedConfig = JSON.parse(element.textContent || '{}');

    return cachedConfig;
}

function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');

    if (!meta) {
        throw new Error(
            'Meta csrf-token tidak ditemukan. Tanpa itu setiap POST akan '
            + 'kena 419 (lihat Catatan Teknis No. 13).',
        );
    }

    return meta.content;
}

/* ------------------------------------------------------------------ */
/* Error                                                               */
/* ------------------------------------------------------------------ */

export class RequestError extends Error {
    /**
     * @param {string} message
     * @param {{status?: number, payload?: Object|null, retryAfter?: number, transient?: boolean}} meta
     */
    constructor(message, meta = {}) {
        super(message);

        this.name = 'RequestError';
        this.status = meta.status ?? 0;
        this.payload = meta.payload ?? null;
        this.retryAfter = meta.retryAfter ?? 0;

        /*
         * `transient` berarti "coba lagi tidak apa-apa": jaringan putus,
         * server sedang sibuk, atau kena rate limit. Kode status yang
         * berarti "coba lagi tidak berguna" -- misalnya 422 karena jawaban
         * ditolak -- TIDAK transient, dan mengirimnya lagi hanya
         * membakar kuota rate limit.
         */
        this.transient = meta.transient ?? false;
    }
}

/**
 * Kode status yang menutup sesi: tidak ada lagi yang bisa dilakukan di
 * halaman ini selain keluar.
 */
export function isTerminal(error) {
    return error instanceof RequestError && [401, 403, 409, 423].includes(error.status);
}

export function isLocked(error) {
    return error instanceof RequestError && error.status === 423;
}

/**
 * Pesan paling berguna dari server, jatuh ke teks generik kalau
 * responsnya tidak punya `message`.
 */
function messageFor(error) {
    if (error instanceof RequestError && error.payload?.message) {
        return String(error.payload.message);
    }

    return 'Terjadi kesalahan saat menghubungi server.';
}

function redirectTo(url) {
    if (url) {
        window.location.href = url;
    }
}

/**
 * Reaksi atas error yang mengakhiri sesi. Dipanggil satu kali per
 * permintaan gagal; setelah itu modul pemanggil berhenti bekerja.
 *
 * @param {RequestError} error
 * @returns {boolean} true bila sesi sudah dinyatakan selesai
 */
export function reportTerminal(error) {
    if (!(error instanceof RequestError)) {
        return false;
    }

    if (error.status === 401) {
        Toast.sticky('danger', 'Sesi login Anda sudah habis. Silakan masuk kembali.');

        redirectTo(readConfig().login_url);

        return true;
    }

    if (error.status === 403) {
        /*
         * Dua hal bisa menghasilkan 403: sesi bukan milik siswa ini, atau
         * `deadline` sudah habis. Keduanya menjawab pertanyaan yang sama
         * dari sisi UI -- "kamu tidak boleh tetap di halaman ini" -- jadi tidak
         * perlu dibedakan. Yang berbeda hanya teks pesannya, dan teks itu
         * sudah dibawa server sendiri.
         */
        Toast.sticky('warning', messageFor(error));

        redirectTo(readConfig().exams_url);

        return true;
    }

    if (error.status === 409) {
        Toast.sticky('info', messageFor(error) || 'Ujian ini sudah selesai. Halaman ditutup.');

        redirectTo(readConfig().exams_url);

        return true;
    }

    if (error.status === 423) {
        Toast.sticky('warning', messageFor(error) || 'Sesi dihentikan. Halaman dialihkan ke halaman kunci.');
        redirectTo(error.payload?.redirect || readConfig().lock_url || readConfig().exams_url);

        return true;
    }

    if (error.status === 419) {
        return recoverFromStaleCsrfToken();
    }

    return false;
}

/**
 * 419 berarti token CSRF kedaluwarsa -- biasanya karena halaman sudah
 * terbuka terlalu lama. Jalan keluarnya reload sekali, bukan reload
 * tanpa henti.
 *
 * @returns {boolean}
 */
function recoverFromStaleCsrfToken() {
    let alreadyReloaded = false;

    try {
        alreadyReloaded = window.sessionStorage.getItem(CSRF_RELOAD_FLAG) === '1';
    } catch {
        // Storage diblokir: anggap belum pernah reload, agar siswa tetap
        // punya satu kesempatan.
    }

    if (alreadyReloaded) {
        Toast.sticky(
            'danger',
            'Token keamanan halaman sudah kedaluwarsa. Silakan masuk kembali.',
        );
        redirectTo(readConfig().login_url);

        return true;
    }

    try {
        window.sessionStorage.setItem(CSRF_RELOAD_FLAG, '1');
    } catch {
        // Diabaikan, lihat catatan di atas.
    }

    window.location.reload();

    return true;
}

/**
 * 422 berarti server menolak jawabannya. Ini TIDAK transient: mengulang
 * request yang sama hanya menghasilkan 422 yang sama.
 */
function reportRejected(error) {
    const detail = error.payload?.errors
        ? Object.values(error.payload.errors).flat().join(' ')
        : '';

    Toast.danger(detail || messageFor(error), 'Jawaban ditolak');
}

/**
 * Beri tahu modul pemanggil bahwa request selesai dan sesi masih hidup,
 * lalu laporkan 422 supaya siswa tahu jawabannya tidak tersimpan.
 *
 * @returns {boolean} true bila error sudah ditangani di sini
 */
export function reportRecoverable(error) {
    if (error instanceof RequestError && error.status === 422) {
        reportRejected(error);

        return true;
    }

    return false;
}

/* ------------------------------------------------------------------ */
/* Backoff                                                             */
/* ------------------------------------------------------------------ */

/*
 * Fungsi jeda percobaan ulang TIDAK ada di file ini, tapi di
 * `exam/backoff.js`. Alasannya sederhana: berkas ini mengimpor
 * `toast.js` yang menyentuh `document`, sedangkan Node ESM hanya bisa
 * mengimpor berkas yang bebas dependency -- tanpa pemisahan itu,
 * `node --test` tidak akan pernah bisa menguji `backoffDelay()`.
 */

/* ------------------------------------------------------------------ */
/* Pengiriman                                                          */
/* ------------------------------------------------------------------ */

/**
 * Kirim satu request ke endpoint ruang ujian.
 *
 * Sengaja tidak melempar error mentah dari `fetch`: setiap kegagalan
 * dibungkus `RequestError` yang sudah membawa info apakah masih layak
 * dicoba lagi. Pemanggil tidak perlu tahu apa pun tentang jaringan.
 *
 * @param {string} url
 * @param {{method?: string, body?: Object|null, keepalive?: boolean, signal?: AbortSignal}} options
 * @returns {Promise<Object>} amplop respons dari server
 * @throws {RequestError}
 */
export async function send(url, options = {}) {
    const { method = 'GET', body = null, keepalive = false, signal = null } = options;

    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (body !== null) {
        headers['Content-Type'] = 'application/json';
        /*
         * Header CSRF wajib untuk semua method yang mengubah data. Heartbeat
         * (GET) tidak memerlukannya, tapi header ini dikirim juga supaya
         * satu jalur kode untuk semua endpoint.
         */
        headers['X-CSRF-TOKEN'] = csrfToken();
    }

    let response;

    try {
        response = await fetch(url, {
            method,
            headers,
            credentials: 'same-origin',
            keepalive,
            signal,
            body: body === null ? undefined : JSON.stringify(body),
        });
    } catch (error) {
        /*
         * `fetch` menolak hanya untuk kegagalan jaringan (DNS, koneksi
         * putus, CORS). Ini persis kasus "coba lagi tidak apa-apa".
         */
        throw new RequestError('Tidak ada koneksi ke server.', { transient: true });
    }

    let payload = null;

    try {
        payload = await response.json();
    } catch {
        // Respons non-JSON (mis. halaman error Laravel atau proxy).
        // Bukan kondisi sementara, tapi pesannya masih harus sampai ke UI.
        payload = null;
    }

    if (response.ok) {
        return payload ?? {};
    }

    throw new RequestError(messageFor({ payload }), {
        status: response.status,
        payload,
        retryAfter: Number(response.headers.get('Retry-After')) || 0,
        transient: response.status >= 500 || response.status === 429,
    });
}
