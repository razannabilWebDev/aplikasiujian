/**
 * Test unit gerbang layar penuh ruang ujian.
 *
 * Yang diuji adalah BUG yang pernah lolos: selama gerbang
 * "Masuk Layar Penuh" tampil, `<dialog>` terbuka tidak meng-inert-kan
 * latar, sehingga siswa bisa menekan Esc / mengklik di belakang dialog
 * dan mengerjakan soal tanpa layar penuh. Perbaikannya: overlay
 * `#exam-fullscreen-blocker` + `body.exam-fullscreen-locked` WAJIB
 * menyala sejak gerbang dibuka, dan baru dilepas ketika fullscreen
 * benar-benar aktif.
 *
 * `fullscreen.js` hanya memakai `document`, `window`, dan elemen DOM
 * sederhana, jadi semuanya bisa diganti objek palsu tanpa jsdom.
 *
 * Jalankan: `npm test`
 */

import assert from 'node:assert/strict';
import { afterEach, beforeEach, describe, it } from 'node:test';

import { installFullscreenGuard } from '../../resources/js/exam/fullscreen.js';

/* ------------------------------------------------------------------ */
/* Tiruan DOM minimal                                                  */
/* ------------------------------------------------------------------ */

class FakeClassList {
    constructor() {
        this.set = new Set();
    }

    add(...names) {
        names.forEach((name) => this.set.add(name));
    }

    remove(...names) {
        names.forEach((name) => this.set.delete(name));
    }

    contains(name) {
        return this.set.has(name);
    }

    toggle(name, force) {
        if (force === undefined) {
            this.set.has(name) ? this.set.delete(name) : this.set.add(name);

            return;
        }

        force ? this.set.add(name) : this.set.delete(name);
    }
}

class FakeElement {
    constructor(id, { selectorTargets = null } = {}) {
        this.id = id;
        this.classList = new FakeClassList();
        this.listeners = new Map();
        this.open = false;
        this.showModalCalls = 0;
        this.closeCalls = 0;
        this.selectorTargets = selectorTargets ?? {};
    }

    addEventListener(type, handler) {
        if (!this.listeners.has(type)) {
            this.listeners.set(type, new Set());
        }

        this.listeners.get(type).add(handler);
    }

    removeEventListener(type, handler) {
        this.listeners.get(type)?.delete(handler);
    }

    dispatch(type, event = {}) {
        [...(this.listeners.get(type) ?? [])].forEach((handler) => handler(event));
    }

    showModal() {
        if (this.open) {
            throw new Error('dialog sudah terbuka');
        }

        this.open = true;
        this.showModalCalls += 1;
    }

    close() {
        if (!this.open) {
            return;
        }

        this.open = false;
        this.closeCalls += 1;
        this.dispatch('close');
    }

    querySelector(selector) {
        return this.selectorTargets[selector] ?? null;
    }
}

/**
 * Pasang `document` + `window` palsu.
 *
 * `fullscreenEnabled` false membuat modul langsung jatuh ke fallback
 * visibility, jadi test ini selalu memasangnya `true` supaya jalur
 * gerbang yang diuji.
 */
function installFakeDom({ startedInFullscreen = false } = {}) {
    const gate = new FakeElement('exam-fullscreen-gate');
    const exitModal = new FakeElement('exam-fullscreen-exit');
    const blocker = new FakeElement('exam-fullscreen-blocker');

    const gateButton = { clicks: 0, onRequest: null };
    const blockerButton = { clicks: 0 };

    gate.selectorTargets = {
        '[data-exam-fullscreen-enter]': {
            addEventListener: (_type, handler) => {
                gateButton.onRequest = handler;
            },
        },
    };

    blocker.selectorTargets = {
        '[data-exam-fullscreen-enter]': {
            addEventListener: (_type, handler) => {
                blockerButton.onRequest = handler;
            },
        },
    };

    const elements = {
        'exam-fullscreen-gate': gate,
        'exam-fullscreen-exit': exitModal,
        'exam-fullscreen-blocker': blocker,
    };

    const documentListeners = new Map();
    const body = new FakeElement('body');

    const documentElement = {
        dataset: {},
        requestFullscreen() {
            if (startedInFullscreen || globalThis.__fullscreenGranted) {
                globalThis.__fullscreenElement = documentElement;

                return Promise.resolve();
            }

            return Promise.reject(new Error('not allowed'));
        },
    };

    const document = {
        fullscreenEnabled: true,
        fullscreenElement: startedInFullscreen ? documentElement : null,
        documentElement,
        body,
        getElementById: (id) => elements[id] ?? null,
        addEventListener: (type, handler) => {
            if (!documentListeners.has(type)) {
                documentListeners.set(type, new Set());
            }

            documentListeners.get(type).add(handler);
        },
        removeEventListener: (type, handler) => {
            documentListeners.get(type)?.delete(handler);
        },
        fire(type) {
            [...(documentListeners.get(type) ?? [])].forEach((handler) => handler());
        },
    };

    const timers = new Map();
    let nextTimer = 1;

    const win = {
        setTimeout: (fn) => {
            const id = nextTimer++;
            timers.set(id, fn);

            return id;
        },
        clearTimeout: (id) => timers.delete(id),
        runTimers() {
            const pending = [...timers.values()];
            timers.clear();
            pending.forEach((fn) => fn());
        },
    };

    globalThis.document = document;
    globalThis.window = win;

    return {
        document,
        win,
        gate,
        exitModal,
        blocker,
        body,
        gateButton,
        blockerButton,
        timers,
    };
}

/**
 * Tandai "fullscreen benar-benar aktif", lalu kirim `fullscreenchange`.
 */
function enterFullscreen(dom) {
    globalThis.__fullscreenElement = dom.document.documentElement;
    dom.document.fullscreenElement = dom.document.documentElement;
    dom.document.fire('fullscreenchange');
}

function exitFullscreen(dom) {
    globalThis.__fullscreenElement = null;
    dom.document.fullscreenElement = null;
    dom.document.fire('fullscreenchange');
}

beforeEach(() => {
    globalThis.__fullscreenElement = null;
    globalThis.__fullscreenGranted = false;
});

afterEach(() => {
    delete globalThis.document;
    delete globalThis.window;
    delete globalThis.__fullscreenElement;
    delete globalThis.__fullscreenGranted;
});

/* ------------------------------------------------------------------ */
/* Test                                                                */
/* ------------------------------------------------------------------ */

describe('installFullscreenGuard — gerbang mengunci area soal', () => {
    it('mengunci overlay sejak gerbang dibuka, bukan menunggu keluar fullscreen', () => {
        const dom = installFakeDom();

        installFullscreenGuard({ onExit: async () => null });

        assert.equal(dom.gate.open, true, 'gerbang harus tampil');
        assert.equal(
            dom.blocker.classList.contains('hidden'),
            false,
            'overlay blocker harus menyala selama gerbang terbuka',
        );
        assert.equal(dom.body.classList.contains('exam-fullscreen-locked'), true);
        assert.equal(dom.document.documentElement.dataset.fullscreenGate, 'ready');
    });

    it('melaporkan kunci ke auto-save lewat onLockChange saat gerbang dibuka', () => {
        const dom = installFakeDom();
        const reported = [];

        installFullscreenGuard({
            onExit: async () => null,
            onLockChange: (locked) => reported.push(locked),
        });

        assert.deepEqual(reported, [true]);
    });

    it('tidak melaporkan pelanggaran saat gerbang dibuka (masuk pertama bukan pelanggaran)', () => {
        const dom = installFakeDom();
        const exits = [];

        installFullscreenGuard({ onExit: async (payload) => {
            exits.push(payload);

            return null;
        } });

        dom.win.runTimers();

        assert.deepEqual(exits, []);
    });

    it('melepas kunci hanya setelah fullscreen benar-benar aktif', () => {
        const dom = installFakeDom();
        const reported = [];

        installFullscreenGuard({
            onExit: async () => null,
            onLockChange: (locked) => reported.push(locked),
        });

        enterFullscreen(dom);

        assert.equal(dom.gate.open, false);
        assert.equal(dom.blocker.classList.contains('hidden'), true);
        assert.equal(dom.body.classList.contains('exam-fullscreen-locked'), false);
        assert.deepEqual(reported, [true, false]);
    });

    it('tetap mengunci bila peramban menolak requestFullscreen dari tombol gerbang', async () => {
        const dom = installFakeDom();

        installFullscreenGuard({ onExit: async () => null });

        // Klik tombol gerbang: peramban menolak, kunci tidak boleh lepas.
        await dom.gateButton.onRequest();

        assert.equal(dom.blocker.classList.contains('hidden'), false);
        assert.equal(dom.body.classList.contains('exam-fullscreen-locked'), true);
        assert.equal(dom.gate.open, true, 'gerbang dibuka lagi supaya siswa bisa mencoba');
    });

    it('membuka kembali gerbang bila peramban menutupnya lewat Esc', () => {
        const dom = installFakeDom();

        installFullscreenGuard({ onExit: async () => null });

        // Perilaku bawaan sebagian peramban: `close` tanpa `cancel`.
        dom.gate.close();

        assert.equal(dom.gate.open, true, 'gerbang harus segera dibuka kembali');
        assert.equal(dom.body.classList.contains('exam-fullscreen-locked'), true);
    });

    it('setelah masuk lalu keluar, modal paksa kembali muncul dan dilaporkan sekali', () => {
        const dom = installFakeDom();
        const exits = [];

        installFullscreenGuard({
            onExit: async (payload) => {
                exits.push(payload);

                return { action: 'warning' };
            },
        });

        enterFullscreen(dom);
        exitFullscreen(dom);

        assert.equal(dom.exitModal.open, true);
        assert.equal(dom.body.classList.contains('exam-fullscreen-locked'), true);
        assert.equal(exits.length, 1);
        assert.equal(exits[0].reason, 'exit_fullscreen');
    });

    it('stop() melepas semua kunci dan dialog', () => {
        const dom = installFakeDom();

        const guard = installFullscreenGuard({ onExit: async () => null });

        guard.stop();

        assert.equal(dom.gate.open, false);
        assert.equal(dom.blocker.classList.contains('hidden'), true);
        assert.equal(dom.body.classList.contains('exam-fullscreen-locked'), false);
    });

    it('halaman dimuat ulang saat fullscreen masih aktif tidak menampilkan gerbang', () => {
        const dom = installFakeDom({ startedInFullscreen: true });

        installFullscreenGuard({ onExit: async () => null });

        assert.equal(dom.gate.open, false);
        assert.equal(dom.blocker.classList.contains('hidden'), true);
    });
});
