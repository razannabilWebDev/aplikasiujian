/**
 * Auto-save jawaban ruang ujian (PRD § 2A, skills/ajax_autosave.md).
 *
 * Tiga sumber perubahan, semuanya mengirim ke endpoint yang sama:
 *   1. Pilihan ganda   -> event `change`, LANGSUNG, tanpa debounce.
 *      Satu klik = satu request, dan `exam-autosave` (120/menit) jauh di
 *      atas kebutuhan nyata. Debounce di sini justru berbahaya: siswa
 *      menekan tombol "Kumpulkan" 200 ms setelah memilih, dan jawaban
 *      yang masih di-debounce akan hilang.
 *   2. Jawaban uraian   -> event `input`, DEBOUNCE 500 ms sesuai skill,
 *      ditambah flush saat `change` (blur) supaya 500 ms terakhir tidak
 *      tertinggal.
 *   3. Checkbox ragu-ragu -> `change`, seperti pilihan ganda.
 *
 * Tiga aturan yang jadi alasan file ini tidak sesederhana `fetch` biasa:
 *
 * A. RANTAI PER SOAL. Dua request untuk soal yang sama yang menyala
 *    bersamaan bisa tiba di server dengan urutan terbalik, dan jawaban
 *    yang tersimpan jadi yang lama. Jadi setiap soal punya rantai
 *    promise-nya sendiri: request berikutnya menunggu yang sebelumnya
 *    selesai, bukan berlomba.
 *
 * B. WARNA GRID HANYA DARI KONFIRMASI SERVER. `skills/ajax_autosave.md`
 *    § 3 menanyakan warna grid berubah saat request jalan, lalu
 *    dikembalikan ke semula kalau gagal. Di sini warna hanya berubah
 *    setelah server mengonfirmasi -- saat request jalan, nomornya cuma
 *    diredupkan. Konsekuensinya: grid tidak pernah menampilkan jawaban
 *    yang ternyata tidak tersimpan, dan tidak ada jalur "revert" yang
 *    bisa salah. Isi jawaban siswa sendiri TIDAK PERNAH disentuh saat
 *    gagal -- membatalkan ketikan yang sudah diketik adalah kehilangan
 *    pekerjaan mereka, bukan perbaikan.
 *
 * C. JAWABAN SISWA DIAMANKAN SAAT KUMPULKAN. `flushPending()` menyelesaikan
 *    request yang masih menggantung dan mengirim yang masih di-debounce
 *    SEBELUM `POST .../submit` dikirim. Kalau ada yang gagal
 *    permanen, submit tetap dikirim: kalau jaringan memang mati, POST
 *    submit juga akan mati dan tidak ada yang hilang. Menahan siswa di
 *    modal konfirmasi justru menjebaknya.
 */

import Toast from '../toast';
import { isTerminal, readConfig, reportRecoverable, reportTerminal, send } from './bridge';
import { sleep, waitBefore } from './backoff';
import { saveStatusView, shouldAnnounce } from './save-status';

/**
 * Warna grid navigasi. HARUS sama persis dengan yang dirender
 * `room.blade.php` -- kalau berbeda, tombol akan menyimpan utility
 * kelas yang tidak lagi dipakai dan warnanya jadi tidak bisa ditebak
 * (utility Tailwind bisa berubah urutannya setelah build ulang).
 *
 * Konvensi EduLock (DESIGN_SYSTEM.md § 10 / § 18): terjawab = navy
 * brand, ragu-ragu = amber, kosong = muted. `room.blade.php` punya
 * legenda teks yang sama dengan tiga kelas ini -- kedua tempat itu
 * wajib satu suara.
 */
const NAV_STATES = {
    unanswered: ['border-line', 'bg-muted', 'text-secondary'],
    answered: ['border-brand', 'bg-brand', 'text-white'],
    doubtful: ['border-warning', 'bg-warning', 'text-white'],
};

const NAV_STATE_CLASSES = [
    ...new Set(Object.values(NAV_STATES).flat()),
];

/**
 * Jarak minimum antar toast "gagal menyimpan". Tanpa ini, satu outage
 * jaringan selama 30 detik bisa menyhut 20 toast yang menumpuk dan
 * menutupi soal yang sedang dikerjakan.
 */
const FAILURE_TOAST_INTERVAL_MS = 10000;

/**
 * @param {{root: HTMLElement, onTerminal?: () => void}} options
 */
export function createAutosave(options) {
    const { root, onTerminal = null } = options;
    const config = readConfig();

    const maxRetries = Number(config.max_retries) || 3;
    const debounceMs = Number(config.essay_debounce_ms) || 500;

    /**
     * Ruang ujian sedang terkunci (gerbang layar penuh atau modal paksa
     * kembali tampil). Selama `true`, `change` dan `input` DIABAIKAN
     * sepenuhnya -- bukan ditunda -- supaya jawaban yang tidak sengaja
     * terbentuk saat siswa mengklik di belakang dialog tidak pernah
     * sampai ke server.
     *
     * Sekadar `pointer-events: none` tidak cukup: mengaktifkan
     * `<label>` pembungkus radio lewat keyboard, menekan tombol panah
     * pada grup radio, dan menekan Enter di textarea tetap memicu event
     * pada elemennya sendiri.
     */
    let locked = false;

    /**
     * questionId -> Promise. Wujud nyata dari aturan (A): satu soal hanya
     * boleh punya satu request yang sedang berjalan.
     *
     * @type {Map<number, Promise<Object>>}
     */
    const chains = new Map();

    /**
     * questionId -> nomor urut naik. Balasan request yang sudah basi
     * (mis. essay yang sudah diketik 5 karakter baru) DIABAIKAN, bukan
     * ditimpa -- kalau tidak, grid akan berkedip ke keadaan lama.
     *
     * @type {Map<number, number>}
     */
    const sequences = new Map();

    /**
     * questionId -> jawaban terakhir yang sudah DIKONFIRMASI server.
     * Dipakai untuk (1) menentukan warna grid, (2) menghitung badge
     * progres, (3) menghemat request yang isinya tidak berubah.
     *
     * @type {Map<number, {answered: boolean, doubtful: boolean, key: string}>}
     */
    const confirmed = new Map();

    /** @type {Map<number, ReturnType<typeof setTimeout>>} */
    const essayTimers = new Map();

    /** @type {Map<number, {questionId: number, answer: string|null, isDoubtful: boolean}>} */
    const essayPending = new Map();

    /**
     * questionId -> payload terakhir yang BELUM dikonfirmasi server.
     *
     * Dipakai `snapshotDrafts()` saat sesi dikunci: kalau flush gagal,
     * `room.js` menyimpannya di localStorage dan mengirim ulang setelah
     * guru membuka kunci. Entri dihapus hanya setelah server menerima
     * payload yang sama.
     *
     * @type {Map<number, {questionId: number, answer: string|null, isDoubtful: boolean, key: string}>}
     */
    const drafts = new Map();

    let closed = false;
    let lastFailureToast = 0;

    /**
     * Soal yang request-nya sedang berjalan. Dipakai indikator simpan
     * (`[data-save-status]`), BUKAN untuk keputusan penyimpanan -- itu
     * tetap milik `chains` dan `confirmed`.
     */
    const savingIds = new Set();

    /** Hasil percobaan terakhir: 'saved' | 'failed' | null. */
    let lastOutcome = null;

    /** Apakah ada jawaban yang pernah dikonfirmasi server. */
    let hasSaved = false;

    /*
     * Pengumuman pembaca layar dipisah dari teks yang terlihat: teks
     * boleh berubah sesering request, tetapi `aria-live` hanya diisi
     * pada keadaan final dan maksimal sekali per `ANNOUNCE_INTERVAL_MS`.
     */
    let lastStatusText = '';
    let lastAnnouncedAt = 0;
    let statusReady = false;

    /* ---------------------------------------------------------------- */
    /* Pembacaan DOM                                                    */
    /* ---------------------------------------------------------------- */

    function blockOf(questionId) {
        return root.querySelector(`[data-question-block][data-question-id="${questionId}"]`);
    }

    function navOf(questionId) {
        const block = blockOf(questionId);

        if (!block) {
            return null;
        }

        return document.querySelector(
            `[data-exam-nav][data-position="${block.dataset.position}"]`,
        );
    }

    function doubtfulInputOf(questionId) {
        return blockOf(questionId)?.querySelector('[data-doubtful]') ?? null;
    }

    function readIsDoubtful(questionId) {
        return Boolean(doubtfulInputOf(questionId)?.checked);
    }

    function payloadKey(answer, isDoubtful) {
        return `${answer ?? ''}|${isDoubtful ? '1' : '0'}`;
    }

    /**
     * Cerminkan keadaan simpan ke baris progres (DESIGN_SYSTEM.md § 30).
     *
     * Teks yang terlihat mengikuti setiap perubahan; pengumuman pembaca
     * layar hanya untuk keadaan final dan di-throttle. Keduanya dipisah
     * karena mengetik uraian memicu satu request tiap 500 ms -- kalau
     * `aria-live` ikut berubah setiap kali, siswa pengguna pembaca layar
     * tidak akan pernah selesai mendengar soalnya.
     */
    function refreshSaveStatus() {
        const view = saveStatusView({
            saving: savingIds.size,
            outcome: lastOutcome,
            hasSaved,
        });

        const wrapper = document.querySelector('[data-save-status]');
        const textEl = document.querySelector('[data-save-status-text]');
        const spinner = document.querySelector('[data-save-spinner]');

        if (textEl) {
            textEl.textContent = view.text;
        }

        if (spinner) {
            spinner.hidden = !view.busy;
        }

        if (wrapper) {
            wrapper.classList.toggle('text-danger', view.tone === 'danger');
            wrapper.classList.toggle('text-secondary', view.tone !== 'danger');
        }

        // Render pertama hanya menyiapkan keadaan; jangan mengumumkan
        // "Tersimpan otomatis" tepat saat halaman dibuka.
        if (!statusReady) {
            statusReady = true;
            lastStatusText = view.text;
            lastAnnouncedAt = Date.now();

            return;
        }

        const announcer = document.querySelector('[data-save-announcer]');

        if (announcer && shouldAnnounce({
            previousText: lastStatusText,
            next: view,
            now: Date.now(),
            lastAnnouncedAt,
        })) {
            announcer.textContent = view.text;
            lastAnnouncedAt = Date.now();
        }

        lastStatusText = view.text;
    }

    function markSaving(questionId) {
        navOf(questionId)?.classList.add('exam-nav-saving');
        savingIds.add(Number(questionId));
        refreshSaveStatus();
    }

    function clearSaving(questionId) {
        navOf(questionId)?.classList.remove('exam-nav-saving');
        savingIds.delete(Number(questionId));
        refreshSaveStatus();
    }

    /**
     * Warnai tombol grid. Semua kelas state DIBUKA lebih dulu, baru yang
     * benar dipasang -- bukan sekadar menambahkan, supaya ragu-ragu yang
     * baru saja dilepas benar-benar hilang.
     */
    function paintNav(questionId, answered, doubtful) {
        const button = navOf(questionId);

        if (!button) {
            return;
        }

        const state = doubtful ? 'doubtful' : (answered ? 'answered' : 'unanswered');

        button.classList.remove(...NAV_STATE_CLASSES);
        button.classList.add(...NAV_STATES[state]);
    }

    function refreshProgress() {
        let answered = 0;
        let doubtful = 0;

        confirmed.forEach((value) => {
            if (value.doubtful) {
                doubtful += 1;
            }

            if (value.answered) {
                answered += 1;
            }
        });

        const answeredEl = document.querySelector('[data-progress-answered]');
        const doubtfulEl = document.querySelector('[data-progress-doubtful-count]');

        // `textContent`, bukan `innerHTML`: angka ini memang angka, tapi
        // tidak ada alasan untuk membukanya jadi jalur XSS.
        if (answeredEl) {
            answeredEl.textContent = String(answered);
        }

        if (doubtfulEl) {
            doubtfulEl.textContent = String(doubtful);
        }

        // Badge "Ragu-ragu" hanya dirender server kalau jumlahnya > 0, jadi
        // badge itu perlu dibuat/dibuang dari sini supaya tidak pernah
        // menampilkan "Ragu-ragu 0".
        const wrapper = document.querySelector('[data-progress-doubtful]');

        if (wrapper) {
            wrapper.hidden = doubtful === 0;
        }
    }

    function notifyFailure(error) {
        // Status di baris progres harus sudah benar SEBELUM toast:
        // "Gagal menyimpan" adalah keadaan final, bukan efek samping.
        lastOutcome = 'failed';
        refreshSaveStatus();

        const now = Date.now();

        if (now - lastFailureToast < FAILURE_TOAST_INTERVAL_MS) {
            return;
        }

        lastFailureToast = now;

        Toast.danger(
            'Some jawaban belum tersimpan. Koneksi akan dicoba lagi otomatis. '
            + 'Jangan tutup halaman ini sebelum semua nomor soal berwarna hijau atau kuning.',
            'Gagal menyimpan',
        );
    }

    /* ---------------------------------------------------------------- */
    /* Pengiriman                                                       */
    /* ---------------------------------------------------------------- */

    function nextSequence(questionId) {
        const value = (sequences.get(questionId) ?? 0) + 1;

        sequences.set(questionId, value);

        return value;
    }

    /**
     * Satu percobaan kirim, lengkap dengan retry/backoff.
     *
     * TIDAK pernah melempar error: pemanggil memakai rantai promise, dan
     * promise yang menolak akan mematikan seluruh rantai untuk soal itu.
     *
     * @returns {Promise<{ok: boolean}>}
     */
    async function attempt(questionId, payload) {
        const sequence = nextSequence(questionId);

        markSaving(questionId);

        for (let tryIndex = 0; tryIndex <= maxRetries; tryIndex += 1) {
            if (closed) {
                return { ok: false };
            }

            try {
                const envelope = await send(config.endpoints.answer, {
                    method: 'POST',
                    body: {
                        question_id: Number(questionId),
                        // Label yang TAMPIL, bukan label asli di bank soal.
                        // `option_map` sudah di-expand di server
                        // (`StudentAnswer::displayOptions()`), jadi
                        // `normalizeAnswer()` yang memetakannya kembali.
                        answer: payload.answer,
                        is_doubtful: payload.isDoubtful,
                    },
                });

                /*
                 * Hanya terapkan kalau ini masih balasan terbaru untuk soal
                 * ini. Essay yang sedang diketik bisa punya beberapa request
                 * dalam antrean; yang lebih baru harus menang.
                 */
                if (sequences.get(questionId) === sequence) {
                    applyServerState(questionId, envelope);
                } else {
                    // Balasan basi tidak boleh diterapkan, tetapi indikator
                    // "Menyimpan…" untuk soal ini tetap harus dilepas --
                    // kalau tidak, status bisa tertinggal selamanya.
                    clearSaving(questionId);
                }

                return { ok: true };
            } catch (error) {
                if (isTerminal(error)) {
                    // 401/403/409/423: halaman ini sudah tidak berguna lagi.
                    reportTerminal(error);
                    closed = true;
                    onTerminal?.();

                    return { ok: false, terminal: true };
                }

                if (reportRecoverable(error)) {
                    // 422: jawabannya ditolak. Mengulangnya tidak akan
                    // mengubah apa pun -- jangan buang kuota rate limit.
                    // Tandai gagal DULU supaya status tidak sempat
                    // berkedip "Tersimpan" sebelum kembali ke "Gagal".
                    lastOutcome = 'failed';
                    clearSaving(questionId);

                    return { ok: false, rejected: true };
                }

                if (!error.transient) {
                    lastOutcome = 'failed';
                    clearSaving(questionId);
                    notifyFailure(error);

                    return { ok: false };
                }

                if (tryIndex === maxRetries) {
                    break;
                }

                await sleep(waitBefore(error, tryIndex));
            }
        }

        /*
         * Semua percobaan habis. Grid dikembalikan ke keadaan terakhir
         * yang Dikonfirmasi server -- yang, karena tidak ada warna
         * optimistis, memang sudah benar sejak awal.
         */
        lastOutcome = 'failed';
        clearSaving(questionId);
        notifyFailure();

        return { ok: false };
    }

    /**
     * Terapkan jawaban yang baru saja dikonfirmasi server.
     *
     * Sumber kebenaran untuk `answer` di sini adalah balasan server
     * (`envelope.answer`), bukan tebakan client: kalau server memotong
     * atau menolak sesuatu, grid harus menampilkan keadaan yang
     * sebenarnya.
     */
    function applyServerState(questionId, envelope) {
        const answered = envelope.answer !== null && envelope.answer !== '';
        const doubtful = Boolean(envelope.is_doubtful);

        confirmed.set(questionId, {
            answered,
            doubtful,
            key: payloadKey(envelope.answer, doubtful),
        });

        const block = blockOf(questionId);

        if (block) {
            block.dataset.answered = String(answered);
            block.dataset.doubtful = String(doubtful);
        }

        // Konfirmasi server = satu-satunya sumber "Tersimpan".
        lastOutcome = 'saved';
        hasSaved = true;

        clearSaving(questionId);
        paintNav(questionId, answered, doubtful);
        refreshProgress();
    }

    /**
     * Masukkan payload ke rantai soal ini (aturan A).
     *
     * @returns {Promise<{ok: boolean}>}
     */
    function queue(questionId, answer, isDoubtful) {
        const payload = { questionId, answer, isDoubtful };
        const key = payloadKey(answer, isDoubtful);
        const previous = chains.get(questionId) ?? Promise.resolve({ ok: true });

        drafts.set(questionId, { questionId, answer, isDoubtful, key });

        const next = previous
            // Kegagalan sebelumnya tidak boleh memblokir rantai: siswa
            // yang mengoreksi jawaban setelah gagal tetap harus bisa
            // mengirimnya.
            .catch(() => ({ ok: false }))
            .then(() => attempt(questionId, payload));

        next.then((result) => {
            if (!result?.ok) {
                return;
            }

            const current = drafts.get(questionId);

            if (current?.key === key) {
                drafts.delete(questionId);
            }
        });

        chains.set(questionId, next);

        // Bersihkan peta kalau soal ini sudah tidak ada antrean, supaya
        // `flushPending()` tidak menunggu promise yang sudah selesai.
        next.finally(() => {
            if (chains.get(questionId) === next) {
                chains.delete(questionId);
            }
        });

        return next;
    }

    /**
     * Kirim kalau isinya benar-benar berubah.
     *
     * Tanpa ini, satu klik pada radio yang sudah terpilih atau satu
     * ketikan yang dihapus sampai kosong akan tetap menembak server.
     *
     * @returns {Promise<Object>|null}
     */
    function queueIfChanged(questionId, answer, isDoubtful) {
        const key = payloadKey(answer, isDoubtful);
        const previous = confirmed.get(questionId);

        if (previous && previous.key === key) {
            return null;
        }

        return queue(questionId, answer, isDoubtful);
    }

    /* ---------------------------------------------------------------- */
    /* Penyambungan event                                               */
    /* ---------------------------------------------------------------- */

    /**
     * Sorotan label pilihan ikut digeser saat siswa memilih, karena kelas
     * `border-brand bg-brand/5` di-blade dirender dari database --
     * tanpa ini, pilihan kedua akan tetap terlihat tidak aktif sampai
     * halaman dimuat ulang.
     */
    function paintOptionHighlight(block, selectedLabel) {
        block.querySelectorAll('[data-option]').forEach((option) => {
            const active = option.dataset.label === selectedLabel;

            option.classList.toggle('border-brand', active);
            option.classList.toggle('bg-brand/5', active);
        });
    }

    function bindChoice(block) {
        const questionId = block.dataset.questionId;

        if (!questionId || !block.querySelector('[data-option]')) {
            return;
        }

        block.querySelectorAll('[data-option] input[type="radio"]').forEach((input) => {
            input.addEventListener('change', () => {
                if (locked || !input.checked) {
                    return;
                }

                paintOptionHighlight(block, input.value);
                queueIfChanged(questionId, input.value, readIsDoubtful(questionId));
            });
        });
    }

    function bindDoubtful(block) {
        const questionId = block.dataset.questionId;
        const checkbox = block.querySelector('[data-doubtful]');

        if (!questionId || !checkbox) {
            return;
        }

        checkbox.addEventListener('change', () => {
            if (locked) {
                return;
            }

            const selected = block.querySelector('[data-option] input:checked');

            queueIfChanged(questionId, selected?.value ?? null, checkbox.checked);
        });
    }

    function bindEssay(block) {
        const questionId = block.dataset.questionId;
        const textarea = block.querySelector('[data-essay]');

        if (!questionId || !textarea) {
            return;
        }

        const schedule = () => {
            if (locked) {
                return;
            }

            window.clearTimeout(essayTimers.get(questionId));

            const isDoubtful = readIsDoubtful(questionId);

            essayPending.set(questionId, {
                questionId,
                answer: textarea.value,
                isDoubtful,
            });

            drafts.set(questionId, {
                questionId,
                answer: textarea.value,
                isDoubtful,
                key: payloadKey(textarea.value, isDoubtful),
            });

            essayTimers.set(
                questionId,
                window.setTimeout(() => flushEssay(questionId), debounceMs),
            );
        };

        textarea.addEventListener('input', schedule);

        /*
         * Flush saat blur. Debounce 500 ms berarti jawaban terakhir bisa
         * saja belum terkirim ketika siswa menekan tombol soal berikutnya
         * atau menekan Kumpulkan -- dan `flushPending()` adalah jaring
         * pengaman, bukan pengganti. Flush di sini lebih cepat dan tidak
         * bergantung pada siswa melakukan hal yang benar.
         */
        textarea.addEventListener('change', () => {
            if (locked || essayTimers.has(questionId)) {
                flushEssay(questionId);
            }
        });
    }

    /**
     * Kirim jawaban uraian yang masih di-debounce, sekarang juga.
     *
     * @param {number} questionId
     * @param {boolean} [immediate] true untuk jalur `pagehide`
     */
    function flushEssay(questionId, immediate = false) {
        window.clearTimeout(essayTimers.get(questionId));
        essayTimers.delete(questionId);

        const pending = essayPending.get(questionId);

        essayPending.delete(questionId);

        if (!pending) {
            return null;
        }

        if (immediate) {
            return send(config.endpoints.answer, {
                method: 'POST',
                keepalive: true,
                body: {
                    question_id: questionId,
                    answer: pending.answer,
                    is_doubtful: pending.isDoubtful,
                },
            }).catch(() => null);
        }

        return queueIfChanged(questionId, pending.answer, pending.isDoubtful);
    }

    function bindAll() {
        const blocks = [...root.querySelectorAll('[data-question-block]')];

        blocks.forEach((block) => {
            const questionId = block.dataset.questionId;

            if (!questionId) {
                return;
            }

            // Seed dari keadaan yang sudah dirender server, supaya
            // `flushPending()` dan badge progres tahu kondisi awal.
            confirmed.set(questionId, {
                answered: block.dataset.answered === 'true',
                doubtful: block.dataset.doubtful === 'true',
                key: payloadKey(
                    block.querySelector('[data-option] input:checked')?.value
                        ?? block.querySelector('[data-essay]')?.value
                        ?? null,
                    block.dataset.doubtful === 'true',
                ),
            });

            bindChoice(block);
            bindDoubtful(block);
            bindEssay(block);
        });
    }

    bindAll();
    refreshSaveStatus();

    /*
     * `pagehide` dipakai, bukan `beforeunload`, karena `beforeunload`
     * memblokir navigasi dan memunculkan dialog konfirmasi bawaan browser
     * -- persis kejadian yang tidak boleh terjadi di ruang ujian.
     *
     * `keepalive: true` membuat request boleh selesai walau dokumen sudah
     * ditutup, jadi 500 ms terakhir mengetik tidak hilang.
     */
    window.addEventListener('pagehide', () => {
        closed = true;
        essayPending.forEach((pending, questionId) => {
            flushEssay(questionId, true);
        });
    });

    return {
        /**
         * Tuntaskan semua yang masih menggantung.
         *
         * Dipanggil `room.js` tepat sebelum `POST .../submit`. Mengembalikan
         * `true` kalau semua request berhasil.
         *
         * @returns {Promise<boolean>}
         */
        async flushPending() {
            // Essay yang masih di-debounce harusindler dulu SEBELUM antrean
            // dibaca, supaya request yang baru dibuat ikut terhitung.
            [...essayTimers.keys()].forEach((questionId) => {
                flushEssay(questionId);
            });

            const pending = [...chains.values()];

            if (pending.length === 0) {
                return true;
            }

            const results = await Promise.allSettled(pending);

            return results.every((result) => result.status === 'fulfilled' && result.value.ok);
        },

        /**
         * @param {number} questionId
         * @returns {boolean}
         */
        isSaving(questionId) {
            return chains.has(Number(questionId)) || essayTimers.has(Number(questionId));
        },

        isClosed() {
            return closed;
        },

        /**
         * Kunci/buka penulisan jawaban.
         *
         * Dipanggil `room.js` saat gerbang layar penuh tampil, saat modal
         * paksa kembali tampil, dan saat siswa berhasil kembali ke layar
         * penuh.
         *
         * Saat mengunci, ketikan uraian yang masih di-debounce DIBATALKAN
         * tanpa dikirim dan dikembalikan ke draf lokal, bukan dibuang:
         * kalau siswa mengetik lalu gerbang muncul (mis. karena keluar
         * fullscreen), isi textarea tetap utuh dan akan terkirim lagi
         * setelah siswa mengetik berikutnya atau menekan Kumpulkan.
         *
         * @param {boolean} value
         */
        setLocked(value) {
            const next = Boolean(value);

            if (next === locked) {
                return;
            }

            locked = next;

            if (!locked) {
                return;
            }

            essayTimers.forEach((timer, questionId) => {
                window.clearTimeout(timer);
                essayTimers.delete(questionId);

                const pending = essayPending.get(questionId);

                if (!pending) {
                    return;
                }

                // Draf sudah dibuat di `schedule()`; cukup pastikan
                // nilainya yang terakhir, lalu lupakan antreannya.
                drafts.set(questionId, {
                    questionId,
                    answer: pending.answer,
                    isDoubtful: pending.isDoubtful,
                    key: payloadKey(pending.answer, pending.isDoubtful),
                });

                essayPending.delete(questionId);
            });
        },

        /**
         * Payload yang belum dikonfirmasi server, untuk disimpan lokal
         * sebelum sesi dikunci.
         *
         * @returns {Array<{questionId: number, answer: string|null, isDoubtful: boolean}>}
         */
        snapshotDrafts() {
            return [...drafts.values()].map(({ questionId, answer, isDoubtful }) => ({
                questionId,
                answer,
                isDoubtful,
            }));
        },

        /**
         * Kembalikan draf yang gagal terkirim SEBELUM sesi terkunci.
         * Dipanggil sekali saat ruang ujian dimuat ulang setelah token
         * pelepasan diterima.
         *
         * @param {Array<{questionId: number, answer: string|null, isDoubtful: boolean}>} entries
         */
        restoreDrafts(entries) {
            if (!Array.isArray(entries)) {
                return;
            }

            entries.forEach((entry) => {
                const questionId = Number(entry?.questionId);

                if (!Number.isFinite(questionId)) {
                    return;
                }

                const block = blockOf(questionId);

                if (!block) {
                    return;
                }

                const answer = entry.answer ?? null;
                const isDoubtful = Boolean(entry.isDoubtful);

                const textarea = block.querySelector('[data-essay]');

                if (textarea && typeof answer === 'string') {
                    textarea.value = answer;
                }

                block.querySelectorAll('[data-option] input[type="radio"]').forEach((input) => {
                    input.checked = answer !== null && input.value === answer;
                });

                const selected = block.querySelector('[data-option] input:checked');

                if (selected) {
                    paintOptionHighlight(block, selected.value);
                }

                const doubtful = block.querySelector('[data-doubtful]');

                if (doubtful) {
                    doubtful.checked = isDoubtful;
                }

                queue(questionId, answer, isDoubtful);
            });
        },
    };
}
