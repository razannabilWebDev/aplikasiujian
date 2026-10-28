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

import {
    installFullscreenGuard,
    shouldOfferOrientationFix,
} from '../../resources/js/exam/fullscreen.js';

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
function installFakeDom({
    startedInFullscreen = false,
    orientation = 'portrait',
    coarsePointer = true,
    lockSupported = true,
    lockMode = 'resolve',
} = {}) {
    const gate = new FakeElement('exam-fullscreen-gate');
    const exitModal = new FakeElement('exam-fullscreen-exit');
    const blocker = new FakeElement('exam-fullscreen-blocker');
    const orientationButton = new FakeElement('orientation-fix');

    const screenListeners = new Map();

    const screenOrientation = {
        lockCalls: [],
        unlockCalls: 0,
        lock(value) {
            this.lockCalls.push(value);

            return lockMode === 'reject'
                ? Promise.reject(new Error('lock ditolak'))
                : Promise.resolve();
        },
        unlock() {
            this.unlockCalls += 1;
        },
        addEventListener(type, handler) {
            if (!screenListeners.has(type)) {
                screenListeners.set(type, new Set());
            }

            screenListeners.get(type).add(handler);
        },
        removeEventListener(type, handler) {
            screenListeners.get(type)?.delete(handler);
        },
        fire(type) {
            [...(screenListeners.get(type) ?? [])].forEach((handler) => handler());
        },
    };

    if (!lockSupported) {
        delete screenOrientation.lock;
    }

    let currentOrientation = orientation;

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
        requestCalls: 0,
        requestFullscreen() {
            this.requestCalls += 1;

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
        querySelector: (selector) => (
            selector === '[data-exam-orientation-fix]' ? orientationButton : null
        ),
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
    const windowListeners = new Map();

    const win = {
        innerWidth: currentOrientation === 'landscape' ? 812 : 375,
        innerHeight: currentOrientation === 'landscape' ? 375 : 812,
        setTimeout: (fn) => {
            const id = nextTimer++;
            timers.set(id, fn);

            return id;
        },
        clearTimeout: (id) => timers.delete(id),
        matchMedia: (query) => {
            let matches = false;

            if (query.includes('orientation: landscape')) {
                matches = currentOrientation === 'landscape';
            }

            if (query.includes('pointer: coarse')) {
                matches = coarsePointer;
            }

            return {
                matches,
                addEventListener: () => {},
                removeEventListener: () => {},
            };
        },
        addEventListener: (type, handler) => {
            if (!windowListeners.has(type)) {
                windowListeners.set(type, new Set());
            }

            windowListeners.get(type).add(handler);
        },
        removeEventListener: (type, handler) => {
            windowListeners.get(type)?.delete(handler);
        },
        fire(type) {
            [...(windowListeners.get(type) ?? [])].forEach((handler) => handler());
        },
        setOrientation(next) {
            currentOrientation = next;
            win.innerWidth = next === 'landscape' ? 812 : 375;
            win.innerHeight = next === 'landscape' ? 375 : 812;
        },
        runTimers() {
            const pending = [...timers.values()];
            timers.clear();
            pending.forEach((fn) => fn());
        },
    };

    globalThis.document = document;
    globalThis.window = win;
    globalThis.matchMedia = (query) => win.matchMedia(query);
    globalThis.screen = { orientation: screenOrientation };

    return {
        document,
        win,
        gate,
        exitModal,
        blocker,
        orientationButton,
        screenOrientation,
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
    delete globalThis.screen;
    delete globalThis.matchMedia;
    delete globalThis.__fullscreenElement;
    delete globalThis.__fullscreenGranted;
});

/**
 * Ambil handler klik tombol orientasi (FakeElement tidak mengembalikan
 * promise dari `dispatch`), lalu jalankan.
 */
function clickOrientationFix(dom) {
    const handler = [...(dom.orientationButton.listeners.get('click') ?? [])][0];

    return handler();
}

function isOrientationButtonVisible(dom) {
    return dom.orientationButton.classList.contains('hidden') === false;
}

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

describe('shouldOfferOrientationFix', () => {
    it('hanya true di perangkat sentuh landscape yang mendukung lock', () => {
        assert.equal(shouldOfferOrientationFix({
            landscape: true,
            coarsePointer: true,
            lockSupported: true,
        }), true);

        assert.equal(shouldOfferOrientationFix({
            landscape: false,
            coarsePointer: true,
            lockSupported: true,
        }), false);

        assert.equal(shouldOfferOrientationFix({
            landscape: true,
            coarsePointer: false,
            lockSupported: true,
        }), false);

        assert.equal(shouldOfferOrientationFix({
            landscape: true,
            coarsePointer: true,
            lockSupported: false,
        }), false);

        assert.equal(shouldOfferOrientationFix(), false);
    });
});

describe('installFullscreenGuard — auto-resync orientasi', () => {
    it('melepas lock orientasi setelah fullscreen berhasil dimasuki', async () => {
        const dom = installFakeDom();
        globalThis.__fullscreenGranted = true;

        installFullscreenGuard({ onExit: async () => null });

        await dom.gateButton.onRequest();

        assert.ok(
            dom.screenOrientation.unlockCalls >= 1,
            'unlock() harus dipanggil saat masuk fullscreen',
        );
    });

    it('melepas lock orientasi saat keluar fullscreen', () => {
        const dom = installFakeDom({ startedInFullscreen: true });

        installFullscreenGuard({ onExit: async () => null });

        const before = dom.screenOrientation.unlockCalls;

        exitFullscreen(dom);

        assert.ok(
            dom.screenOrientation.unlockCalls > before,
            'unlock() harus dipanggil saat keluar fullscreen',
        );
    });

    it('stop() melepas lock orientasi dan tidak error tanpa Screen Orientation API', () => {
        const dom = installFakeDom({ orientation: 'landscape', lockSupported: false });
        delete globalThis.screen;

        const guard = installFullscreenGuard({ onExit: async () => null });

        assert.doesNotThrow(() => guard.stop());
    });
});

describe('installFullscreenGuard — tombol "Putar ke Portrait"', () => {
    it('disembunyikan di portrait dan dimunculkan saat landscape', () => {
        const dom = installFakeDom();

        installFullscreenGuard({ onExit: async () => null });

        assert.equal(isOrientationButtonVisible(dom), false);

        dom.win.setOrientation('landscape');
        dom.screenOrientation.fire('change');

        assert.equal(isOrientationButtonVisible(dom), true);
    });

    it('tidak muncul di desktop (pointer halus) maupun tanpa dukungan lock', () => {
        const desktop = installFakeDom({ orientation: 'landscape', coarsePointer: false });

        installFullscreenGuard({ onExit: async () => null });

        assert.equal(isOrientationButtonVisible(desktop), false);

        const noLock = installFakeDom({ orientation: 'landscape', lockSupported: false });

        installFullscreenGuard({ onExit: async () => null });

        assert.equal(isOrientationButtonVisible(noLock), false);
    });

    it('lock portrait saat sudah fullscreen, lalu unlock setelah orientasi stabil', async () => {
        const dom = installFakeDom({ orientation: 'landscape' });

        installFullscreenGuard({ onExit: async () => null });

        enterFullscreen(dom);

        const unlockBefore = dom.screenOrientation.unlockCalls;

        await clickOrientationFix(dom);

        assert.deepEqual(dom.screenOrientation.lockCalls, ['portrait']);
        assert.equal(
            dom.screenOrientation.unlockCalls,
            unlockBefore,
            'lock belum boleh dilepas sebelum orientasi sempat berubah',
        );

        dom.win.runTimers();

        assert.equal(dom.screenOrientation.unlockCalls, unlockBefore + 1);
    });

    it('meminta fullscreen dulu bila tombol diklik di luar fullscreen', async () => {
        const dom = installFakeDom({ orientation: 'landscape' });
        globalThis.__fullscreenGranted = true;

        installFullscreenGuard({ onExit: async () => null });

        await clickOrientationFix(dom);

        assert.equal(dom.document.documentElement.requestCalls, 1);
        assert.deepEqual(dom.screenOrientation.lockCalls, ['portrait']);
    });

    it('memberi tahu siswa bila perangkat menolak lock', async () => {
        const dom = installFakeDom({ orientation: 'landscape', lockMode: 'reject' });
        const denied = [];

        installFullscreenGuard({
            onExit: async () => null,
            onOrientationDenied: () => denied.push(true),
        });

        enterFullscreen(dom);

        await clickOrientationFix(dom);

        assert.deepEqual(denied, [true]);
    });
});
