/**
 * Test unit untuk pemaksa reload saat halaman dipulihkan dari bfcache.
 *
 * Yang diuji hanya keputusan murni + pemasangan listener pada
 * `EventTarget` palsu. Perilaku bfcache Chrome yang sebenarnya tetap
 * diverifikasi manual di browser (lihat `tasklist.md`), karena headless
 * test tidak bisa menjamin kapan peramban memakai back/forward cache.
 *
 * Jalankan: `npm test`
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
    installRestoreReload,
    shouldReloadOnRestore,
} from '../../resources/js/navigation.js';

/**
 * `PageTransitionEvent` tidak selalu tersedia di Node; properti
 * `persisted` cukup ditempel ke `Event` biasa.
 *
 * @param {boolean} persisted
 * @returns {Event}
 */
function pageShowEvent(persisted) {
    const event = new Event('pageshow');

    Object.defineProperty(event, 'persisted', { value: persisted });

    return event;
}

describe('shouldReloadOnRestore', () => {
    it('hanya true ketika dokumen berasal dari bfcache', () => {
        assert.equal(shouldReloadOnRestore({ persisted: true }), true);
        assert.equal(shouldReloadOnRestore({ persisted: false }), false);
        assert.equal(shouldReloadOnRestore({}), false);
        assert.equal(shouldReloadOnRestore(null), false);
        assert.equal(shouldReloadOnRestore(undefined), false);
    });
});

describe('installRestoreReload', () => {
    it('memuat ulang halaman saat pageshow dari bfcache', () => {
        const target = new EventTarget();
        let reloads = 0;

        const uninstall = installRestoreReload({
            target,
            reload: () => {
                reloads += 1;
            },
        });

        target.dispatchEvent(pageShowEvent(true));

        assert.equal(reloads, 1);

        uninstall();
    });

    it('tidak memuat ulang pada load biasa (persisted=false)', () => {
        const target = new EventTarget();
        let reloads = 0;

        const uninstall = installRestoreReload({
            target,
            reload: () => {
                reloads += 1;
            },
        });

        target.dispatchEvent(pageShowEvent(false));

        assert.equal(reloads, 0);

        uninstall();
    });

    it('berhenti mendengarkan setelah dilepas', () => {
        const target = new EventTarget();
        let reloads = 0;

        const uninstall = installRestoreReload({
            target,
            reload: () => {
                reloads += 1;
            },
        });

        uninstall();
        target.dispatchEvent(pageShowEvent(true));

        assert.equal(reloads, 0);
    });
});
