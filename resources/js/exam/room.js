/**
 * Ruang ujian — orkestrator.
 *
 * File ini hanya merangkai modul-modul lain. Semua logika auto-save,
 * heartbeat, dan konfirmasi ada di berkas masing-masing:
 *
 *   exam/bridge.js    satu-satunya tempat yang tahu CSRF, bentuk respons,
 *                     dan apa yang harus dilakukan terhadap kode status
 *   exam/timer.js     hitung mundur, bisa dikoreksi dari server
 *   exam/autosave.js  radio / uraian / ragu-ragu -> POST .../answer
 *   exam/heartbeat.js GET .../heartbeat tiap 20 detik
 *   exam/guard.js     blokir ringan + log (1B3a + cetak/ambil gambar)
 *   exam/fullscreen.js gerbang paksa layar penuh + modal paksa kembali
 *   modal.js          driver generik <x-modal>
 *
 * Yang dipatuhi:
 *  - Navigasi tidak pernah memakai tombol panah global. Radio button
 *    memakai tombol panah untuk berpindah pilihan, jadi listener global
 *    akan menabrak perilaku native browser.
 *  - Penanda soal pada URL memakai `history.replaceState`, bukan
 *    `location.hash` biasa. Hash biasa menambah entry di tombol Back,
 *    dan tombol Back di ruang ujian bisa mengembalikan halaman ke soal
 *    sebelumnya tanpa disengaja.
 *  - Tidak ada satu pun keputusan "apakah ujian sudah selesai" yang
 *    diambil di sini. Semuanya menunggu jawaban server.
 */

import Toast from '../toast';
import { closeModal } from '../modal';
import { isLocked, isTerminal, readConfig, reportTerminal, send } from './bridge';
import { createAutosave } from './autosave';
import { createHeartbeat } from './heartbeat';
import { createTimer } from './timer';
import { installGuard } from './guard';
import { installFullscreenGuard } from './fullscreen';
import { installBackGuard } from './back-guard';

const STORAGE_KEY = 'exam:text-scale';

const SUBMIT_MODAL_ID = '#exam-submit';

const DRAFTS_KEY_PREFIX = 'exam:drafts:';

function getDraftKey(sessionId) {
    return `${DRAFTS_KEY_PREFIX}${sessionId}`;
}

function readDrafts(sessionId) {
    try {
        const raw = localStorage.getItem(getDraftKey(sessionId));
        if (!raw) {
            return [];
        }

        const parsed = JSON.parse(raw);

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function saveDrafts(sessionId, drafts) {
    if (!sessionId || !Array.isArray(drafts) || drafts.length === 0) {
        return;
    }

    try {
        localStorage.setItem(getDraftKey(sessionId), JSON.stringify(drafts));
    } catch {
        // Abaikan
    }
}

function clearDrafts(sessionId) {
    if (!sessionId) {
        return;
    }

    try {
        localStorage.removeItem(getDraftKey(sessionId));
    } catch {
        // Abaikan
    }
}

function snapshotDraftsFromAutosave(autosave) {
    if (!autosave || typeof autosave.snapshotDrafts !== 'function') {
        return [];
    }

    try {
        return autosave.snapshotDrafts() || [];
    } catch {
        return [];
    }
}

async function flushWithTimeout(autosave, ms = 2500) {
    if (!autosave || typeof autosave.flushPending !== 'function') {
        return true;
    }

    try {
        return await Promise.race([
            autosave.flushPending(),
            new Promise((resolve) => setTimeout(() => resolve(false), ms)),
        ]);
    } catch {
        return false;
    }
}

/* ------------------------------------------------------------------ */
/* Navigasi soal                                                       */
/* ------------------------------------------------------------------ */

function readInitialPosition(blocks) {
    const raw = window.location.hash.replace('#q', '');
    const parsed = Number.parseInt(raw, 10);

    if (Number.isNaN(parsed)) {
        return 1;
    }

    return blocks.some((block) => Number(block.dataset.position) === parsed)
        ? parsed
        : 1;
}

function bindNavigation(root) {
    const blocks = [...root.querySelectorAll('[data-question-block]')];

    if (blocks.length === 0) {
        return {
            url: () => window.location.href,
        };
    }

    const counter = document.querySelector('[data-exam-counter]');
    const navButtons = [...document.querySelectorAll('[data-exam-nav]')];
    const prevButton = document.querySelector('[data-exam-prev]');
    const nextButton = document.querySelector('[data-exam-next]');

    let current = 0;

    function show(position) {
        current = blocks.findIndex(
            (block) => Number(block.dataset.position) === position,
        );

        if (current === -1) {
            return;
        }

        blocks.forEach((block, index) => {
            block.classList.toggle('hidden', index !== current);
        });

        navButtons.forEach((button) => {
            const active = Number(button.dataset.position) === position;

            button.classList.toggle('ring-2', active);
            button.classList.toggle('ring-brand', active);
            button.classList.toggle('ring-offset-1', active);
        });

        if (counter) {
            counter.textContent = `Soal ${position} dari ${blocks.length}`;
        }

        prevButton?.toggleAttribute('disabled', current === 0);
        nextButton?.toggleAttribute('disabled', current === blocks.length - 1);

        /*
         * State history DIPERTAHANKAN, bukan di-null-kan. `back-guard.js`
         * menaruh penanda `examBackGuard` di state entry-nya; kalau
         * `replaceState(null, ...)` menghapusnya, setiap reload akan
         * menambah entry penjaga baru dan tombol Back menumpuk history.
         */
        window.history.replaceState(window.history.state, '', `#q${position}`);
    }

    function step(offset) {
        const next = current + offset;

        if (next < 0 || next >= blocks.length) {
            return;
        }

        show(Number(blocks[next].dataset.position));
    }

    prevButton?.addEventListener('click', () => step(-1));
    nextButton?.addEventListener('click', () => step(1));

    navButtons.forEach((button) => {
        button.addEventListener('click', () => {
            show(Number(button.dataset.position));
        });
    });

    show(readInitialPosition(blocks));

    return {
        /**
         * URL soal yang SEDANG tampil.
         *
         * Dipakai penjaga tombol Back (`back-guard.js`) ketika ia harus
         * menambah entry history baru. Entry lama bisa menyimpan hash
         * soal yang berbeda, jadi `window.location.href` saja tidak
         * cukup -- reload setelah Back akan mendarat di soal yang salah.
         *
         * @returns {string}
         */
        url() {
            const position = Number(blocks[current]?.dataset.position);

            if (!Number.isFinite(position)) {
                return window.location.href;
            }

            return `${window.location.pathname}${window.location.search}#q${position}`;
        },
    };
}

/* ------------------------------------------------------------------ */
/* Kontrol ukuran teks (aksesibilitas, PRD § 2A)                       */
/* ------------------------------------------------------------------ */

function applyScale(scale) {
    document.documentElement.style.setProperty('--exam-scale', String(scale));

    document.querySelectorAll('[data-text-size]').forEach((button) => {
        const active = button.dataset.textSize === String(scale);

        // Kedua kelas dilepas/dipasang, bukan hanya menambahkan yang aktif.
        // Kalau `text-white` ditambahkan di atas `text-white/70` yang sudah
        // ada, warna akhirnya bergantung pada urutan utility di CSS hasil
        // build -- bisa berubah kalau Tailwind diperbarui.
        //
        // Tombol ini berada di header NAVY, jadi state aktifnya putih penuh.
        button.classList.toggle('text-white', active);
        button.classList.toggle('text-white/70', !active);
        button.setAttribute('aria-pressed', String(active));
    });
}

function bindTextSize() {
    const buttons = [...document.querySelectorAll('[data-text-size]')];

    if (buttons.length === 0) {
        return;
    }

    let stored = null;

    try {
        stored = window.localStorage.getItem(STORAGE_KEY);
    } catch {
        // Private mode / storage diblokir: ukuran teks tetap bisa diubah,
        // hanya tidak diingat antar halaman.
    }

    const allowed = buttons.map((button) => button.dataset.textSize);

    applyScale(allowed.includes(stored) ? stored : '1');

    buttons.forEach((button) => {
        button.addEventListener('click', () => {
            applyScale(button.dataset.textSize);

            try {
                window.localStorage.setItem(STORAGE_KEY, button.dataset.textSize);
            } catch {
                // Diabaikan, lihat catatan di atas.
            }
        });
    });
}

/* ------------------------------------------------------------------ */
/* Pengumpulan jawaban                                                 */
/* ------------------------------------------------------------------ */

/**
 * Kunci seluruh kontrol soal.
 *
 * Dipakai kalau server menyatakan sesi sudah final: meninggalkan
 * question yang bisa diklik akan membuat siswa mengira jawabannya masih
 * bisa disimpan, padahal apa pun yang ia ketik akan ditolak dengan 409.
 */
function lockControls() {
    document.querySelectorAll('[data-question-block]').forEach((block) => {
        block.querySelectorAll('input, textarea').forEach((field) => {
            field.disabled = true;
        });
    });

    document.querySelectorAll('[data-exam-prev], [data-exam-next], [data-exam-nav], [data-exam-submit]')
        .forEach((button) => {
            button.setAttribute('disabled', 'disabled');
        });

    document.body.classList.add('pointer-events-none');
}

/**
 * Alur tombol "Kumpulkan".
 *
 * Urutannya penting dan tidak boleh diacak:
 *   1. `flushPending()` menyelesaikan SEMUA request yang masih menggantung
 *      dan mengirim yang masih di-debounce. Ini yang mencegah jawaban
 *      500 ms terakhir hilang -- tombol yang bisa diklik tanpa flush akan
 *      membuang pekerjaan siswa.
 *   2. Baru `POST .../submit` dikirim.
 *
 * Kalau flush gagal, submit tetap dikirim. Alasannya di `autosave.js`:
 * kalau jaringan memang mati, POST submit juga akan mati, jadi tidak ada
 * yang hilang. Menahan siswa di modal hanya menjebaknya.
 */
function bindSubmit({ config, autosave, onFinished }) {
    const button = document.querySelector('[data-exam-submit]');
    const confirmButton = document.querySelector('[data-exam-submit-confirm]');

    if (!button || !confirmButton) {
        return;
    }

    let submitting = false;

    confirmButton.addEventListener('click', async () => {
        // Pengaman klik ganda. Tombolnya baru nonaktif setelah DOM sempat
        // dirender ulang, dan dua klik cepat itu kejadian yang biasa.
        if (submitting) {
            return;
        }

        submitting = true;

        const originalLabel = confirmButton.textContent;

        confirmButton.textContent = 'Mengumpulkan...';
        confirmButton.setAttribute('disabled', 'disabled');

        try {
            const flushed = await autosave.flushPending();

            if (!flushed) {
                Toast.warning(
                    'Sebagian jawaban belum terkonfirmasi tersimpan. '
                    + 'Pengumpulan tetap dilanjutkan.',
                    'Penyimpanan belum tuntas',
                );
            }

            clearDrafts(config.session_id);

            const envelope = await send(config.endpoints.submit, { method: 'POST' });

            closeModal(SUBMIT_MODAL_ID);

            Toast.success(envelope.message ?? 'Ujian dikumpulkan.');

            onFinished?.();

            window.location.href = config.exams_url;
        } catch (error) {
            submitting = false;
            confirmButton.textContent = originalLabel;
            confirmButton.removeAttribute('disabled');

            if (isTerminal(error)) {
                reportTerminal(error);
                onFinished?.();

                return;
            }

            // 422/429 sudah ditangani bridge. Sisanya: jaringan atau 5xx.
            // Modal sengaja dibiarkan terbuka supaya siswa bisa menekan
            // tombolnya lagi tanpa harus membuka ulang dialog.
            Toast.sticky(
                'danger',
                'Ujian belum berhasil dikumpulkan. Periksa koneksi lalu coba lagi.',
                'Gagal mengumpulkan',
            );
        }
    });
}

/* ------------------------------------------------------------------ */
/* Inisialisasi                                                        */
/* ------------------------------------------------------------------ */

function init() {
    const room = document.querySelector('[data-exam-room]');

    // Tanpa blok soal, navigasi tidak punya yang ditampilkan. Timer dan
    // kontrol ukuran teks tetap dipasang supaya halaman tetap hidup.
    let navigation = null;

    if (room) {
        navigation = bindNavigation(room);
    }

    bindTextSize();

    // Tanpa `#exam-config`, auto-save dan heartbeat tidak boleh jalan
    // sama sekali: lebih baik halaman diam daripada diam-diam membuang
    // jawaban. `readConfig()` melempar error kalau blok itu hilang.
    let config;

    try {
        config = readConfig();
    } catch (error) {
        Toast.sticky('danger', error.message, 'Ruang ujian tidak siap');

        return;
    }

    const driftThreshold = Number(config.drift_threshold_seconds) || 3;

    /*
     * `beatNow` sengaja baru diisi setelah heartbeat dibuat. `onExpire`
     * di bawah memakainya lewat closure, dan `onExpire` baru dipanggil
     * satu detik setelah timer berjalan -- jadi pada saat itu variabelnya
     * sudah terisi.
     */
    let beatNow = () => {};
    let autosave = null;
    let backGuard = null;

    /*
     * `final` berarti sesi sudah tidak boleh dilanjutkan (submit berhasil,
     * waktu habis, atau dikunci). Selama masih false, tombol Back ditahan
     * di ruang ujian; setelah true, Back boleh membawa siswa keluar.
     */
    let final = false;

    /*
     * Guard dipasang lebih dulu, sebelum timer, karena blokir ringan
     * adalah bagian ruang ujian yang menambah listener di `document`
     * -- dan `document` sudah siap di titik ini. Kalau
     * `installGuard()` mengembalikan null, itu berarti blok
     * `#exam-config` tidak punya `endpoints.violation`; auto-save tetap
     * jalan, blokir ringan tidak ada. `guard.js` sudah menjelaskan
     * kenapa memilih diam daripada memasang listener yang tidak bisa
     * mengirim apa pun.
     */
    const guard = installGuard({ config });

    async function reportExit(payload) {
        const flushed = await flushWithTimeout(autosave, 2500);
        const drafts = snapshotDraftsFromAutosave(autosave);
        if (!flushed && drafts.length > 0) {
            saveDrafts(config.session_id, drafts);
        } else {
            clearDrafts(config.session_id);
        }

        try {
            const envelope = await send(config.endpoints.exit, {
                method: 'POST',
                body: payload,
            });

            if (envelope?.action === 'locked' || envelope?.locked) {
                redirectToLock({ lock_url: envelope.redirect || config.lock_url });
                return envelope;
            }

            if (envelope?.action === 'expired' || envelope?.action === 'finished') {
                stopEverything();
                window.location.href = config.exams_url;
                return envelope;
            }

            return envelope;
        } catch (error) {
            if (isLocked(error)) {
                redirectToLock({ lock_url: error.payload?.redirect || config.lock_url });
                return { action: 'locked', locked: true };
            }

            throw error;
        }
    }

    async function reportExitDuration(violationId, durationMs) {
        if (!violationId || durationMs === null || durationMs === undefined || !config.endpoints.exit_duration) {
            return;
        }

        try {
            const url = config.endpoints.exit_duration.replace('__VIOLATION_ID__', String(violationId));
            await send(url, {
                method: 'PATCH',
                body: { duration_ms: durationMs },
            });
        } catch {
            // Abaikan
        }
    }

    /*
     * Gerbang layar penuh dipasang SETELAH guard: kalau peramban
     * menolak memaksa kembali ke layar penuh, siswa tidak boleh
     * terkunci di luar ujian -- modal ditutup, tapi kegagalannya tetap
     * dicatat lewat `guard.record()` (satu antrean, satu throttle).
     * Di peramban tanpa fullscreen API (iPhone) modul ini senyap dan
     * ujian berjalan normal.
     *
     * Modul ini bisa langsung mengunci overlay saat gerbang dibuka,
     * sehingga `onLockChange(true)` bisa terpanggil SEBELUM `autosave`
     * dibuat di bawah. Itu tidak masalah: opsinya memakai `autosave?.`,
     * dan kunci awal diterapkan sekali lagi tepat setelah
     * `createAutosave()`.
     */
    const fullscreen = installFullscreenGuard({
        onExit: reportExit,
        onReturn: ({ violationId, durationMs }) => reportExitDuration(violationId, durationMs),
        onLocked: (result) => redirectToLock({ lock_url: result?.redirect || config.lock_url }),
        onWarning: (result) => {
            Toast.warning(
                result?.message ?? 'Jangan keluar dari layar penuh. Jika terulang, sesi akan dihentikan.',
                'Peringatan',
            );
        },
        // Peristiwa keluarnya sudah dilaporkan lewat endpoint `exit`;
        // jangan mencatat `fullscreen_exit` generik lagi di sini.
        onResumeDenied: () => {},
        /*
         * Tombol "Putar ke Portrait" bisa ditolak perangkat (OEM yang
         * membatasi Screen Orientation API). Beri tahu siswa apa yang
         * harus dilakukan alih-alih membiarkan tombol seolah tidak
         * berfungsi -- batas jujur, bukan janji bahwa web bisa selalu
         * memulihkan orientasi.
         */
        onOrientationDenied: () => {
            Toast.warning(
                'Perangkat tidak mengizinkan putar otomatis. Aktifkan auto-rotate lalu putar HP.',
                'Tidak Bisa Memutar',
            );
        },
        /*
         * Selama gerbang layar penuh atau modal paksa kembali tampil,
         * jawaban TIDAK BOLEH tersimpan. `pointer-events: none` dari CSS
         * hanya memblokir tetikus: mengklik `<label>` pembungkus radio
         * lewat keyboard, menekan Enter di textarea, atau memakai tombol
         * panah tetap memicu `change`/`input` pada elemennya. Karena
         * auto-save memasang listener LANGSUNG di elemen (bukan
         * delegasi), hanya modul ini yang bisa menolaknya.
         */
        onLockChange: (locked) => autosave?.setLocked(locked),
    });

    const timer = createTimer(document.querySelector('[data-timer]'), {
        onExpire: () => {
            /*
             * Timer lokal mencapai nol BUKAN berarti waktu ujian habis --
             * hanya bahwa hitungan di layar habis. Yang memastikan adalah
             * server, jadi langsung tanya server. Kalau memang habis,
             * middleware menutup sesi dan membalas 403.
             */
            beatNow();
        },
    });

    timer.set(Number(config.remaining_seconds) || 0);

    function stopEverything() {
        final = true;

        backGuard?.stop();
        timer.stop();
        heartbeat.stop();

        /*
         * Setelah sesi final, `POST .../violation` hanya menghasilkan
         * 409. Melanjutkannya hanya membakar kuota `exam-poll` untuk
         * hasil yang sudah tidak berguna.
         */
        guard?.stop();
        fullscreen?.stop();

        /*
         * `fullscreen.stop()` melepas overlay dan memanggil
         * `onLockChange(false)`, tapi lepaskan juga di sini: kalau
         * modul layar penuh tidak terpasang (iPhone / markup hilang),
         * auto-save tetap tidak boleh dianggap terkunci setelah sesi
         * ditutup.
         */
        autosave?.setLocked(false);

        lockControls();
    }

    function redirectToLock(config) {
        stopEverything();
        if (config?.lock_url) {
            window.location.href = config.lock_url;
            return;
        }
        if (config?.exams_url) {
            window.location.href = config.exams_url;
        }
    }

    const heartbeat = createHeartbeat({
        onSnapshot: (state) => {
            // Koreksi SELISIH-nya (lihat `shouldCorrectDrift`), bukan
            // menyalin angka mentah -- itu yang mencegah timer berkedip.
            timer.correct(state.remaining_seconds, driftThreshold);

            if (state.is_finished) {
                stopEverything();
            }
        },
        onTerminal: () => {
            stopEverything();
        },
    });

    beatNow = () => {
        heartbeat.beat();
    };

    autosave = createAutosave({
        root: room ?? document.createElement('div'),
        onTerminal: () => {
            stopEverything();
        },
    });

    /*
     * `fullscreen` memasang overlay kunci saat gerbang dibuka, dan itu
     * terjadi SEBELUM `autosave` ada -- callback `onLockChange` saat itu
     * tidak menemukan sasaran. Keadaan kunci dibaca ulang dari DOM di
     * sini supaya auto-save tidak menerima ketikan/klik yang seharusnya
     * ditolak selama gerbang masih terbuka.
     */
    if (document.body.classList.contains('exam-fullscreen-locked')) {
        autosave.setLocked(true);
    }

    // Kembalikan draf yang gagal terkirim sebelum sesi terkunci.
    if (typeof autosave.restoreDrafts === 'function') {
        const drafts = readDrafts(config.session_id);
        if (drafts.length > 0) {
            try {
                autosave.restoreDrafts(drafts);
            } catch {
                // Abaikan
            }
            clearDrafts(config.session_id);
        }
    } else {
        clearDrafts(config.session_id);
    }

    /*
     * Penjaga tombol Back (PRD § 2B: siswa tidak boleh meninggalkan
     * ruang ujian). Dipasang setelah autosave siap supaya reload yang
     * dipicu Back sempat menyelesaikan jawaban yang masih di-debounce.
     *
     * Urutan `onBlocked` tidak boleh diacak:
     *   1. flush auto-save + simpan draf kalau gagal (pola yang sama
     *      dengan `reportExit`);
     *   2. kuras antrean pelanggaran;
     *   3. MATIKAN guard & fullscreen SEBELUM reload. Reload membuat
     *      peramban keluar dari layar penuh; tanpa stop, `fullscreen.js`
     *      akan menganggapnya pelanggaran dan bisa mengunci siswa
     *      padahal ia tetap berada di ujian (gerbang layar penuh muncul
     *      lagi setelah reload);
     *   4. reload -- server memvalidasi ulang sesi lewat `exam.active`.
     */
    backGuard = installBackGuard({
        isActive: () => !final,
        url: () => navigation?.url() ?? window.location.href,
        onBlocked: async () => {
            const flushed = await flushWithTimeout(autosave, 1500);
            const drafts = snapshotDraftsFromAutosave(autosave);

            if (!flushed && drafts.length > 0) {
                saveDrafts(config.session_id, drafts);
            } else {
                clearDrafts(config.session_id);
            }

            guard?.flushNow();
            guard?.stop();
            fullscreen?.stop();
            timer.stop();
            heartbeat.stop();

            window.location.reload();
        },
    });

    bindSubmit({
        config,
        autosave,
        onFinished: () => {
            /*
             * Sesi selesai: penjaga Back tidak boleh menahan siswa lagi.
             * Tanpa ini, menekan Back tepat setelah submit bisa memicu
             * reload ruang ujian sebelum redirect ke daftar ujian.
             */
            final = true;
            backGuard?.stop();

            timer.stop();

            /*
             * Tutup gerbang/modal layar penuh sebelum halaman berpindah:
             * tanpa ini, keluar fullscreen saat navigasi bisa memicu
             * modal paksa kembali di tengah-tengah halaman yang sedang
             * dibongkar.
             */
            fullscreen?.stop();
        },
    });

    timer.start();
    heartbeat.start();

    // Jaring pengaman terakhir: heartbeat dan auto-save sudah memasang
    // listener `pagehide` masing-masing, tapi listener ini menutup
    // countdown begitu halaman tidak bisa dipakai lagi.
    window.addEventListener('pagehide', () => {
        timer.stop();
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
