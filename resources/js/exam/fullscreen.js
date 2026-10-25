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
 *      SELAMA GERBANG TERBUKA, AREA SOAL DIKUNCI lewat overlay
 *      `#exam-fullscreen-blocker` (sama seperti saat keluar fullscreen).
 *      `<dialog>` yang terbuka TIDAK meng-inert-kan latar: tanpa overlay
 *      ini, siswa bisa menutup dialog dengan Esc (peramban tertentu)
 *      atau mengklik di belakangnya lalu menjawab soal tanpa memakai
 *      layar penuh. Kunci HANYA dilepas setelah fullscreen benar-benar
 *      aktif -- bukan setelah dialog tertutup.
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
 *   onLockChange?: ((locked: boolean) => void)|null,
 * }} options `onLockChange` dipanggil setiap kali overlay kunci
 *   dinyalakan/dilepas. Dipakai `room.js` untuk menghentikan auto-save
 *   selama soal tidak boleh dijawab (klik label, Enter di textarea, dan
 *   panah radio tidak bisa dicegah hanya dengan CSS `pointer-events`).
 * @returns {{stop: () => void}|null}
 */
export function installFullscreenGuard({
    onExit = null,
    onReturn = null,
    onLocked = null,
    onWarning = null,
    onResumeDenied = null,
    onLockChange = null,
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

    /*
     * `locked` dicatat supaya callback `onLockChange` hanya dipanggil saat
     * keadaannya benar-benar berubah. Tanpa itu, `fullscreenchange` yang
     * menyala dua kali untuk satu aksi akan mengunci auto-save dua kali
     * dan melepasnya sekali -- siswa kehilangan kemampuan menjawab.
     */
    let locked = false;

    function lockExamUI() {
        if (!blocker) {
            return;
        }

        blocker.classList.remove('hidden');
        document.body.classList.add('exam-fullscreen-locked');

        if (locked) {
            return;
        }

        locked = true;
        onLockChange?.(true);
    }

    function unlockExamUI() {
        if (blocker) {
            blocker.classList.add('hidden');
            document.body.classList.remove('exam-fullscreen-locked');
        }

        if (!locked) {
            return;
        }

        locked = false;
        onLockChange?.(false);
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
            /*
             * Fullscreen tidak pernah aktif. Ini terjadi kalau peramban
             * membatalkan permintaan atau mengirim event tanpa perubahan.
             * Penguncian TETAP dipertahankan: soal baru boleh dijawab
             * setelah fullscreen benar-benar aktif. Masuk pertama lewat
             * gerbang juga bukan pelanggaran, jadi tidak dilaporkan.
             */
            if (!gate.open && !exitModal.open) {
                openDialog(gate);
            }

            lockExamUI();

            return;
        }

        openDialog(exitModal);
        lockExamUI();
        void reportExit();
    };

    /*
     * Jaring pengaman untuk peramban yang tidak mengirim
     * `fullscreenchange` saat siswa keluar (Safari lama). Tanpa
     * pemeriksaan ini, modal paksa kembali bisa tidak pernah muncul.
     * Pemeriksaan dilakukan satu macrotask kemudian supaya tidak
     * bertabrakan dengan perubahan yang sedang berjalan.
     */
    let swapCheckTimer = null;

    const scheduleSwapCheck = () => {
        if (swapCheckTimer !== null) {
            window.clearTimeout(swapCheckTimer);
        }

        swapCheckTimer = window.setTimeout(() => {
            swapCheckTimer = null;

            if (stopped) {
                return;
            }

            const active = document.fullscreenElement ?? document.webkitFullscreenElement;

            if (!active && entered && !exitModal.open) {
                openDialog(exitModal);
                lockExamUI();
                void reportExit();
            }
        }, 150);
    };

    /*
     * Jaring pengaman kedua: klik `ESC` kadang menutup `<dialog>` lewat
     * perilaku bawaan peramban tanpa `cancel` yang bisa dicegah. Kalau
     * itu terjadi, AREA SOAL TETAP TERKUNCI dan dialog dibuka kembali.
     * Yang membuka kunci hanya fullscreen yang benar-benar aktif.
     */
    const reopenIfLocked = (dialog) => {
        const onClose = () => {
            if (stopped || document.fullscreenElement || document.webkitFullscreenElement) {
                return;
            }

            lockExamUI();
            scheduleSwapCheck();
            openDialog(dialog);
        };

        dialog.addEventListener('close', onClose);

        return () => dialog.removeEventListener('close', onClose);
    };

    document.addEventListener('fullscreenchange', onFullscreenChange);

    const detachGateClose = reopenIfLocked(gate);
    const detachExitClose = reopenIfLocked(exitModal);

    const keepLocked = () => {
        lockExamUI();
    };

    const gateButton = gate.querySelector(TRIGGER_SELECTOR);

    /*
     * Klik "Masuk Layar Penuh" di gerbang. Bila peramban menolak (tidak
     * ada user activation, atau berkas ini dipicu skrip), kunci TETAP
     * menyala dan gerbang dibuka lagi supaya siswa bisa mencoba ulang.
     * Jika `requestFullscreen()` berhasil, `fullscreenchange` yang
     * melepas kunci -- bukan `finally` di sini.
     */
    gateButton?.addEventListener('click', () => {
        requestFullscreen()
            .then(() => closeDialog(gate))
            .catch(() => {
                closeDialog(gate);
                keepLocked();
                openDialog(gate);
            });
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
            .catch(() => {
                keepLocked();
            });
    });

    document.documentElement.dataset.fullscreenGate = 'ready';

    if (!entered) {
        // Gerbang tampil DAN area soal terkunci: dialog terbuka saja
        // tidak meng-inert-kan latar, jadi tanpa ini siswa bisa
        // mengerjakan soal tanpa memakai layar penuh.
        lockExamUI();
        openDialog(gate);
    } else {
        // Halaman dimuat ulang saat fullscreen masih aktif: tidak perlu
        // kunci apa pun, dan tidak ada yang perlu dilaporkan.
        unlockExamUI();
    }

    return {
        stop() {
            if (stopped) {
                return;
            }

            stopped = true;

            if (swapCheckTimer !== null) {
                window.clearTimeout(swapCheckTimer);
                swapCheckTimer = null;
            }

            document.removeEventListener('fullscreenchange', onFullscreenChange);
            gate.removeEventListener('cancel', keepOpen);
            exitModal.removeEventListener('cancel', keepOpen);

            detachGateClose();
            detachExitClose();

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
