/**
 * Test unit penjaga tombol Back ruang ujian.
 *
 * `back-guard.js` hanya memakai `window.history` dan
 * `window.addEventListener`, jadi keduanya bisa diganti objek palsu.
 * Yang diuji di sini adalah keputusan history-nya -- bagian yang paling
 * mudah rusak tanpa terlihat: penumpukan entry dan Back beruntun.
 *
 * Jalankan: `npm test`
 */

import assert from 'node:assert/strict';
import { afterEach, describe, it } from 'node:test';

import { installBackGuard } from '../../resources/js/exam/back-guard.js';

const ROOM_URL = 'http://localhost/exam/session/7#q3';

/**
 * @param {{state?: Object|null}} [options]
 * @returns {Object} objek tiruan `window`
 */
function createWindow({ state = null } = {}) {
    const events = new EventTarget();

    const win = {
        history: {
            state,
            pushes: [],
            pushState(next, _title, url) {
                this.state = next;
                this.pushes.push(url);
            },
        },
        location: { href: ROOM_URL },
        addEventListener: (type, handler) => events.addEventListener(type, handler),
        removeEventListener: (type, handler) => events.removeEventListener(type, handler),
        dispatch(type) {
            events.dispatchEvent(new Event(type));
        },
    };

    globalThis.window = win;

    return win;
}

afterEach(() => {
    delete globalThis.window;
});

describe('installBackGuard', () => {
    it('menambah satu entry penjaga saat halaman baru dibuka', () => {
        const win = createWindow();

        const guard = installBackGuard({ url: () => ROOM_URL });

        assert.equal(win.history.pushes.length, 1);
        assert.equal(win.history.pushes[0], ROOM_URL);
        assert.equal(win.history.state.examBackGuard, true);

        guard.stop();
    });

    it('tidak menumpuk entry saat halaman sudah berada di entry penjaga', () => {
        const win = createWindow({ state: { examBackGuard: true } });

        const guard = installBackGuard({ url: () => ROOM_URL });

        assert.equal(win.history.pushes.length, 0);

        guard.stop();
    });

    it('menahan Back beruntun dan hanya memicu onBlocked sekali', () => {
        const win = createWindow();
        let blocked = 0;

        const guard = installBackGuard({
            url: () => ROOM_URL,
            onBlocked: () => {
                blocked += 1;
            },
        });

        // Simulasikan dua kali Back: browser berpindah ke entry
        // sebelumnya yang tidak punya penanda penjaga.
        win.history.state = null;
        win.dispatch('popstate');
        win.history.state = null;
        win.dispatch('popstate');

        assert.equal(blocked, 1);
        // 1 entry saat install + 1 entry untuk tiap percobaan Back.
        assert.equal(win.history.pushes.length, 3);
        assert.equal(win.history.state.examBackGuard, true);

        guard.stop();
    });

    it('mengabaikan traversal ke entry penjaga (tombol Forward)', () => {
        const win = createWindow();
        let blocked = 0;

        const guard = installBackGuard({
            url: () => ROOM_URL,
            onBlocked: () => {
                blocked += 1;
            },
        });

        const pushesAfterInstall = win.history.pushes.length;

        // Forward mendarat di entry ber-state penjaga: bukan percobaan
        // keluar, jadi tidak boleh menambah history atau memicu reload.
        win.dispatch('popstate');

        assert.equal(blocked, 0);
        assert.equal(win.history.pushes.length, pushesAfterInstall);

        guard.stop();
    });

    it('tidak menahan Back ketika sesi sudah final', () => {
        const win = createWindow();
        let blocked = 0;

        const guard = installBackGuard({
            isActive: () => false,
            url: () => ROOM_URL,
            onBlocked: () => {
                blocked += 1;
            },
        });

        const pushesAfterInstall = win.history.pushes.length;

        win.history.state = null;
        win.dispatch('popstate');

        assert.equal(blocked, 0);
        assert.equal(win.history.pushes.length, pushesAfterInstall);

        guard.stop();
    });

    it('melepas listener saat stop(), sehingga Back kembali normal', () => {
        const win = createWindow();
        let blocked = 0;

        const guard = installBackGuard({
            url: () => ROOM_URL,
            onBlocked: () => {
                blocked += 1;
            },
        });

        guard.stop();

        win.history.state = null;
        win.dispatch('popstate');

        assert.equal(blocked, 0);
    });
});
