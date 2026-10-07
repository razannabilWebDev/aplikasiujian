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
 *      Kalau permintaan ditolak (kebijakan peramban, mode tamu), gerbang
 *      tetap ditutup: siswa melanjutkan ujian tanpa fullscreen, tapi
 *      jalur deteksi `guard.js` (F11, pindah tab, blur) tetap hidup.
 *
 *   2. MODAL PAKSA KEMBALI (#exam-fullscreen-exit)
 *      Muncul setiap kali siswa keluar dari fullscreen yang SUDAH PERNAH
 *      dimasuki. Tidak bisa ditutup lewat Escape, backdrop, atau klik di
 *      luar panel -- hanya tombol "Kembali ke Layar Penuh". Kalau
 *      peramban menolak permintaan ulangnya, modal ditutup supaya siswa
 *      tidak terkunci di luar ujian, tapi kegagalannya dicatat lewat
 *      `onResumeDenied` (guard.js tetap mengirim `fullscreen_exit` bobot 1
 *      lewat throttle global yang sama).
 *
 * PERANGKAT TANPA FULLSCREEN (iPhone / iOS WebView / `Permissions-Policy`
 * yang melarang): modul ini SENYAP -- `document.fullscreenEnabled` false,
 * tidak ada gerbang, tidak ada modal, ujian berjalan normal. Fitur lain
 * (watermark, deteksi pindah tab, blokir cetak) tidak bergantung pada
 * sini. Keputusan: mengizinkan ujian tanpa peringatan, bukan menolak
 * siswa karena batasan perangkat yang tidak bisa ia ubah.
 *
 * Modul ini TIDAK mengirim apa pun ke server sendiri-sendiri: pencatatan
 * pelanggaran tetap sepenuhnya milik `guard.js` supaya ada SATU antrean
 * dan SATU throttle untuk seluruh endpoint violation.
 */

const GATE_ID = 'exam-fullscreen-gate';
const EXIT_ID = 'exam-fullscreen-exit';

const TRIGGER_SELECTOR = '[data-exam-fullscreen-enter]';

/**
 * Pasang penjaga layar penuh.
 *
 * @param {{onResumeDenied?: (() => void)|null}} options callback saat
 *   peramban menolak memaksa kembali ke layar penuh (biasanya karena
 *   gesture sudah kadaluarsa) -- dipakai `room.js` meneruskannya ke
 *   `guard.record('fullscreen_exit')`.
 * @returns {{stop: () => void}|null} null kalau tidak didukung /
 *   markup dialog tidak ada, supaya `room.js` cukup cek sekali.
 */
export function installFullscreenGuard({ onResumeDenied = null } = {}) {
    const gate = document.getElementById(GATE_ID);
    const exitModal = document.getElementById(EXIT_ID);

    if (!gate || !exitModal) {
        document.documentElement.dataset.fullscreenGate = 'absent';

        return null;
    }

    /*
     * Feature detection ganda:
     *  - `requestFullscreen` belum ada = peramban lawas / iOS Safari.
     *  - `fullscreenEnabled === false` = didukung tapi DILARANG
     *    Permissions-Policy / elemen sandboxed. Header aplikasi sendiri
     *    mengirim `fullscreen=(self)`, jadi untuk halaman ini angkanya
     *    true kecuali ada pihak ketiga yang menimpanya.
     */
    const supported = typeof document.documentElement.requestFullscreen === 'function'
        && document.fullscreenEnabled;

    if (!supported) {
        document.documentElement.dataset.fullscreenGate = 'unsupported';

        return null;
    }

    let stopped = false;

    /*
     * `entered` bukan sekadar "pernah ada fullscreenElement", tapi
     * penanda bahwa aturan paksa-layar-penuh memang berlaku untuk sesi
     * ini. Tanpa penanda ini, siswa yang memuat halaman saat browser
     * sedang F11 (yang memicu `fullscreenchange` tanpa gerbang) akan
     * dibilang belum pernah masuk -- dan modal tidak akan muncul saat
     * ia menekan Esc.
     */
    let entered = Boolean(document.fullscreenElement ?? document.webkitFullscreenElement);

    /*
     * Escape pada `<dialog>` memicu event `cancel` yang menutupnya
     * sendiri. Untuk kedua dialog ini Escape bukan jalan keluar yang
     * sah: Escape SELALU keluar fullscreen dulu (kebijakan peramban,
     * tidak bisa dicegah), dan setelah itu yang muncul adalah modal --
     * Escape kedua tidak boleh menutup modal begitu saja.
     */
    const keepOpen = (event) => event.preventDefault();

    gate.addEventListener('cancel', keepOpen);
    exitModal.addEventListener('cancel', keepOpen);

    function openDialog(dialog) {
        if (stopped || dialog.open) {
            return;
        }

        try {
            dialog.showModal();
        } catch {
            /*
             * `showModal()` melempar kalau elemen sedang dalam transisi
             * penutupan. Kondisi transient seperti ini tidak layak
             * menggagalkan seluruh penjaga -- percobaan berikutnya
             * (keluar masuk fullscreen) akan memanggilnya lagi.
             */
        }
    }

    function closeDialog(dialog) {
        if (dialog.open) {
            dialog.close();
        }
    }

    /**
     * Minta fullscreen, selalu sebagai Promise.
     *
     * Hasil `null` (peramban lama yang tidak mengembalikan promise)
     * dianggap berhasil: yang menentukan keberhasilan mutlak tetap
     * event `fullscreenchange`, bukan nilai promise.
     */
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

    const onFullscreenChange = () => {
        if (stopped) {
            return;
        }

        const active = document.fullscreenElement ?? document.webkitFullscreenElement;

        if (active) {
            entered = true;
            closeDialog(gate);
            closeDialog(exitModal);

            return;
        }

        if (!entered) {
            // Belum pernah masuk: tidak ada yang dilanggar, tidak ada
            // yang dipaksa. (Misal: `fullscreenchange` pertama memang
            // selalu gerbang yang belum terpasang.)
            return;
        }

        openDialog(exitModal);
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

                // Peramban menolak padahal gesture ada (biasanya
                // sudah kadaluarsa). Tutup modal supaya siswa tidak
                // terkunci di luar ujian, tapi jejaknya tetap masuk.
                onResumeDenied?.();
            })
            .finally(() => closeDialog(exitModal));
    });

    /*
     * Penanda untuk test & debug: `document.documentElement.dataset.fullscreenGate`
     *
     *   'ready'       -> didukung, gerbang sedang/telah ditampilkan
     *   'unsupported' -> tanpa fullscreen API: ujian tanpa gerbang
     *   'absent'      -> markup dialog tidak ada (room.blade berubah)
     *
     * Test Dusk memakai nilai ini supaya tidak menebak-nebak apakah
     * headless Chrome mendukung fullscreen.
     */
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

            closeDialog(gate);
            closeDialog(exitModal);
        },
    };
}
