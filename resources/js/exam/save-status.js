/**
 * Logika status simpan ruang ujian (DESIGN_SYSTEM.md § 30).
 *
 * Dipisahkan dari `autosave.js` sebagai fungsi murni supaya bisa diuji
 * tanpa DOM dan tanpa jaringan. Yang menentukan teks hanya tiga fakta:
 *
 *  1. `saving`  -- jumlah soal yang request-nya sedang berjalan.
 *  2. `outcome` -- hasil percobaan TERAKHIR: `'saved'` atau `'failed'`.
 *  3. `hasSaved` -- apakah sejak halaman dimuat ada jawaban yang pernah
 *     dikonfirmasi server.
 *
 * Aturan produk yang penting: "Tersimpan" HANYA boleh muncul dari
 * konfirmasi server. Karena itu modul ini tidak menerima input
 * "niat menyimpan" dari browser -- `autosave.js` baru memanggilnya
 * setelah balasan sukses tiba.
 */

/** Teks awal sebelum siswa mengubah apa pun. */
export const SAVE_IDLE_TEXT = 'Tersimpan otomatis';

/** Jarak minimum antar pengumuman pembaca layar (ms). */
export const ANNOUNCE_INTERVAL_MS = 3000;

/**
 * @param {{saving?: number, outcome?: 'saved'|'failed'|null, hasSaved?: boolean}} state
 * @returns {{text: string, tone: 'muted'|'danger', busy: boolean}}
 */
export function saveStatusView(state = {}) {
    const saving = Number(state.saving) || 0;
    const outcome = state.outcome ?? null;

    if (saving > 0) {
        return { text: 'Menyimpan…', tone: 'muted', busy: true };
    }

    if (outcome === 'failed') {
        return {
            text: 'Gagal menyimpan — dicoba ulang otomatis',
            tone: 'danger',
            busy: false,
        };
    }

    if (state.hasSaved) {
        return { text: 'Tersimpan', tone: 'muted', busy: false };
    }

    return { text: SAVE_IDLE_TEXT, tone: 'muted', busy: false };
}

/**
 * Pembaca layar tidak boleh dibacakan "Menyimpan/Tersimpan" setiap kali
 * siswa mengetik uraian (satu request per 500 ms). Hanya keadaan final
 * yang diumumkan, dan maksimal sekali per `intervalMs`.
 *
 * @param {{
 *   previousText?: string,
 *   next?: {text: string, busy: boolean},
 *   now?: number,
 *   lastAnnouncedAt?: number,
 *   intervalMs?: number,
 * }} state
 * @returns {boolean}
 */
export function shouldAnnounce(state = {}) {
    const {
        previousText = '',
        next = null,
        now = 0,
        lastAnnouncedAt = 0,
        intervalMs = ANNOUNCE_INTERVAL_MS,
    } = state;

    if (!next || next.busy) {
        return false;
    }

    if (next.text === previousText) {
        return false;
    }

    return now - lastAnnouncedAt >= intervalMs;
}
