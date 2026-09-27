/**
 * Helper waktu untuk percobaan ulang (retry backoff).
 *
 * Sengaja dipisah dari `bridge.js` dan TIDAK punya import apa pun, supaya
 * bisa diuji langsung oleh `node --test` tanpa peramban dan tanpa
 * menarik modul lain yang menyentuh DOM. Node ESM hanya bisa mengimpor
 * berkas yang benar-benar bebas dependency; `bridge.js` menarik
 * `toast.js` yang butuh `document`.
 *
 * Fungsi-fungsinya murni: tidak ada jam, tidak ada jaringan, tidak ada
 * penyimpanan. Hasilnya bisa diuji persis seperti yang terjadi di
 * peramban.
 */

/**
 * Jeda antar percobaan ulang: 1s, 2s, 4s, 8s, lalu berhenti di 8s.
 *
 * Batas atasnya penting. Tanpa `Math.min`, `2 ** attempt` akan meloverflow
 * ke `Infinity` pada attempt ke-1024, dan `setTimeout` dengan `Infinity`
 * praktis tidak pernah dipanggil -- retry terlihat berjalan tapi diam.
 *
 * @param {number} attempt 0 untuk percobaan pertama yang gagal
 * @returns {number} milidetik
 */
export function backoffDelay(attempt) {
    return Math.min(8000, 1000 * (2 ** Math.max(0, attempt)));
}

/**
 * Berapa milidetik harus ditunggu sebelum percobaan berikutnya.
 *
 * Untuk 429, angka `Retry-After` dari server didahulukan: limiter per
 * menit bisa menyuruh tunggu sampai jendela berikutnya dibuka, dan
 * mengabaikannya hanya memperpanjang masalah.
 *
 * @param {{retryAfter?: number}} error
 * @param {number} attempt
 * @returns {number} milidetik
 */
export function waitBefore(error, attempt) {
    const retryAfter = (error?.retryAfter ?? 0) * 1000;

    return Math.max(backoffDelay(attempt), retryAfter);
}

/**
 * @param {number} ms
 * @returns {Promise<void>}
 */
export function sleep(ms) {
    return new Promise((resolve) => {
        setTimeout(resolve, ms);
    });
}
