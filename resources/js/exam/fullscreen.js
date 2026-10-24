/**
 * Paksa layar penuh ruang ujian (PRD § 2B "Mode Layar Penuh Paksa").
 *
 * Dua dialog `<dialog>` di `room.blade.php`, keduanya dikendalikan dari
 * sini:
 *
 *   1. GERBANG (#exam-fullscreen-gate)
 *      Muncul saat halaman dimuat selama peramban MENDUKUNG fullscreen.
 *      Satu-satunya jalan menutupnya adalah menekan tombol, karena
 *      `requestFullscreen()` WAJIB dipicu user gesture (klik) -- tidak
 *      ada yang bisa dilakukan peramban di belakang layar untuk ini.
 *      MASUK pertama ini BUKAN pelanggaran.
 *
 *   2. MODAL PAKSA KEMBALI (#exam-fullscreen-exit)
 *      Muncul setiap kali siswa keluar dari fullscreen. Peristiwa keluar
 *      langsung dilaporkan ke server lewat `onExit`, BUKAN menunggu
 *      tombol ditekan: server yang memutuskan peringatan atau kunci,
 *      dan keputusan itu tidak boleh bergantung pada siswa menekan
 *      tombol "Kembali ke Layar Penuh".
 *
 * PERANGKAT TANPA FULLSCREEN (iPhone / iOS WebView / `Permissions-Policy`
 * yang melarang): modul ini beralih ke `visibilitychange`. Halaman yang
 * tersembunyi >= 1,5 detik dihitung sebagai satu pelanggaran; getaran
 * singkat (< 1,5 detik) hanya masuk audit. Ambang kuncinya sama:
 * peristiwa pertama peringatan, peristiwa kedua menghentikan sesi.
 *
 * Modul ini TIDAK mengirim apa pun sendiri: `room.js` yang menyediakan
 * `onExit` (flush auto-save lalu POST .../exit) supaya hanya ada SATU
 * jalur pelaporan untuk kedua strategi.
 */

const GATE_ID = 'exam-fullscreen-gate';
const EXIT_ID = 'exam-fullscreen-exit';

const TRIGGER_SELECTOR = '[data-exam-fullscreen-enter]';

const VISIBILITY_MIN_MS = 1500;

/**
 * @param {{
 *   onExit?: ((payload: Object) => Promise<Object|null>)|null,
 *   onReturn?: ((info: {violationId: number|null, durationMs: number|null}) => void)|null,
 *   onLocked?: ((result: Object|null) => void)|null,
 *   onWarning?: ((result: Object|null) => void)|null,
 *   onResumeDenied?: (() => void)|null,
 * }} options
 * @returns {{stop: () => void}|null}
 */
export function installFullscreenGuard({
    onExit = null,
    onReturn = null,
    onLocked = null,
    onWarning = null,
    onResumeDenied = null,
} = {}) {
    const supported = typeof document.documentElement.requestFullscreen === 'function'
        && document.fullscreenEnabled;

    if (!supported) {
        return installVisibilityFallback({ onExit, onLocked, onWarning });
    }

    const gate = document.getElementById(GATE_ID);
    const exitModal = document.getElementById(EXIT_ID);

    if (!gate || !exitModal) {
        document.documentElement.dataset.fullscreenGate = 'absent';

        return null;
    }

    let stopped = false;
    let entered = Boolean(document.fullscreenElement ?? document.webkitFullscreenElement);
    let reporting = false;

    const keepOpen = (event) => event.preventDefault();

    gate.addEventListener('cancel', keepOpen);
    exitModal.addEventListener('cancel', keepOpen);

    const blocker = document.getElementById('exam-fullscreen-blocker');

    function lockExamUI() {
        if (!blocker) {
            return;
        }

        blocker.classList.remove('hidden');
        document.body.classList.add('exam-fullscreen-locked');
    }

    function unlockExamUI() {
        if (!blocker) {
            return;
        }

        blocker.classList.add('hidden');
        document.body.classList.remove('exam-fullscreen-locked');
    }

    function openDialog(dialog) {
        if (stopped || dialog.open) {
            return;
        }

        try {
            dialog.showModal();
        } catch {
            // `showModal()` melempar kalau dialog sedang bertransisi.
        }
    }

    function closeDialog(dialog) {
        if (dialog.open) {
            dialog.close();
        }
    }

    function requestFullscreen() {
        try {
            const result = document.documentElement.requestFullscreen();

            if (result && typeof result.then === 'function') {
                return result;
            }
        } catch {
            // Element danger langsung dilempar di peramban tertentu.
        }

        return Promise.resolve();
    }

    /**
     * Laporkan satu peristiwa keluar. Hanya satu laporan boleh berjalan
     * pada satu waktu: `fullscreenchange` kadang menyala dua kali untuk
     * satu penekanan Esc di sebagian peramban.
     */
    async function reportExit() {
        if (stopped || reporting || typeof onExit !== 'function') {
            return;
        }

        reporting = true;

        try {
            const result = await onExit({
                strategy: 'fullscreen',
                reason: 'exit_fullscreen',
                duration_ms: null,
                device_type: 'desktop',
            });

            if (result?.locked || result?.action === 'locked') {
                onLocked?.(result);
                return;
            }

            if (result?.action === 'warning') {
                onWarning?.(result);
            }
        } catch {
            /*
             * Gagal melapor TIDAK menutup modal: siswa tetap diarahkan
             * kembali ke layar penuh. Server tetap punya catatan dari
             * percobaan berikutnya.
             */
        } finally {
            reporting = false;
        }
    }

    const onFullscreenChange = () => {
        if (stopped) {
            return;
        }

        const active = document.fullscreenElement ?? document.webkitFullscreenElement;

        if (active) {
            entered = true;
            closeDialog(gate);
            closeDialog(exitModal);
            unlockExamUI();
            onReturn?.({ violationId: null, durationMs: null });

            return;
        }

        if (!entered) {
            // Masuk pertama lewat gerbang bukan pelanggaran; `entered`
            // baru true setelah fullscreen benar-benar aktif.
            unlockExamUI();

            return;
        }

        openDialog(exitModal);
        lockExamUI();
        void reportExit();
    };

    document.addEventListener('fullscreenchange', onFullscreenChange);

    const gateButton = gate.querySelector(TRIGGER_SELECTOR);

    gateButton?.addEventListener('click', () => {
        requestFullscreen()
            .catch(() => null)
            .finally(() => closeDialog(gate));
    });

    const resumeButton = exitModal.querySelector(TRIGGER_SELECTOR);

    resumeButton?.addEventListener('click', () => {
        requestFullscreen()
            .catch(() => {
                if (stopped) {
                    return;
                }

                // Peramban menolak padahal gesture ada (biasanya sudah
                // kadaluarsa). Tutup modal supaya siswa tidak terkunci
                // di luar ujian; peristiwa keluarnya sudah dilaporkan.
                onResumeDenied?.();
            })
            .finally(() => closeDialog(exitModal));
    });

    const blockerButton = blocker?.querySelector(TRIGGER_SELECTOR);

    blockerButton?.addEventListener('click', () => {
        requestFullscreen()
            .catch(() => null);
    });

    document.documentElement.dataset.fullscreenGate = 'ready';

    if (!entered) {
        openDialog(gate);
    }

    return {
        stop() {
            if (stopped) {
                return;
            }

            stopped = true;

            document.removeEventListener('fullscreenchange', onFullscreenChange);
            gate.removeEventListener('cancel', keepOpen);
            exitModal.removeEventListener('cancel', keepOpen);

            unlockExamUI();
            closeDialog(gate);
            closeDialog(exitModal);
        },
    };
}

/**
 * Fallback iOS / peramban tanpa Fullscreen API.
 *
 * Durasi baru diketahui saat halaman terlihat lagi, jadi satu peristiwa
 * dikirim pada saat itu dengan `duration_ms` yang sudah lengkap. Itu
 * lebih baik daripada mengirim dua event (hidden lalu visible) yang
 * membuat server harus menghitung ulang status kunci.
 */
function installVisibilityFallback({ onExit = null, onLocked = null, onWarning = null } = {}) {
    if (typeof onExit !== 'function' || typeof document.addEventListener !== 'function') {
        document.documentElement.dataset.fullscreenGate = 'unsupported';

        return null;
    }

    let stopped = false;
    let hiddenAt = null;
    let reporting = false;

    const isMobile = /Mobi|Android|iPhone|iPad|iPod/i.test(navigator.userAgent);

    const report = async (durationMs) => {
        if (stopped || reporting) {
            return;
        }

        reporting = true;

        try {
            const result = await onExit({
                strategy: 'visibility',
                reason: 'visibility_hidden',
                duration_ms: durationMs,
                device_type: isMobile ? 'mobile' : 'desktop',
            });

            if (result?.locked || result?.action === 'locked') {
                onLocked?.(result);
                return;
            }

            if (result?.action === 'warning') {
                onWarning?.(result);
            }
        } catch {
            // Abaikan: heartbeat berikutnya tetap menjaga sesi hidup.
        } finally {
            reporting = false;
        }
    };

    const onVisibilityChange = () => {
        if (stopped) {
            return;
        }

        if (document.hidden || document.visibilityState === 'hidden') {
            hiddenAt = Date.now();

            return;
        }

        if (hiddenAt === null) {
            return;
        }

        const durationMs = Date.now() - hiddenAt;

        hiddenAt = null;

        // < 1,5 detik tetap dicatat untuk audit, tetapi server menandainya
        // `counted: false` sehingga tidak menambah strike.
        void report(durationMs);
    };

    document.addEventListener('visibilitychange', onVisibilityChange);
    document.documentElement.dataset.fullscreenGate = 'unsupported';
    document.documentElement.dataset.fullscreenStrategy = 'visibility';

    return {
        stop() {
            stopped = true;
            document.removeEventListener('visibilitychange', onVisibilityChange);
        },
    };
}
