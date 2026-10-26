/**
 * Test unit status simpan ruang ujian (DESIGN_SYSTEM.md § 30).
 *
 * Dua aturan produk yang dijaga di sini:
 *  1. "Tersimpan" hanya boleh muncul dari konfirmasi server
 *     (`hasSaved`/`outcome`), tidak pernah dari niat menyimpan di browser.
 *  2. `aria-live` tidak boleh dibacakan setiap 500 ms saat siswa mengetik
 *     uraian; hanya keadaan final yang diumumkan, dan di-throttle.
 *
 * Jalankan: `npm test`
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
    ANNOUNCE_INTERVAL_MS,
    SAVE_IDLE_TEXT,
    saveStatusView,
    shouldAnnounce,
} from '../../resources/js/exam/save-status.js';

describe('saveStatusView', () => {
    it('menampilkan teks awal sebelum ada perubahan', () => {
        assert.deepEqual(saveStatusView(), {
            text: SAVE_IDLE_TEXT,
            tone: 'muted',
            busy: false,
        });
    });

    it('mengutamakan keadaan menyimpan di atas hasil sebelumnya', () => {
        assert.deepEqual(
            saveStatusView({ saving: 1, outcome: 'saved', hasSaved: true }),
            { text: 'Menyimpan…', tone: 'muted', busy: true },
        );
    });

    it('menampilkan Tersimpan hanya setelah server mengonfirmasi', () => {
        assert.equal(saveStatusView({ outcome: 'saved', hasSaved: true }).text, 'Tersimpan');
        assert.equal(saveStatusView({ outcome: 'saved', hasSaved: false }).text, SAVE_IDLE_TEXT);
    });

    it('menampilkan kegagalan sebagai nada bahaya', () => {
        const view = saveStatusView({ outcome: 'failed', hasSaved: true });

        assert.equal(view.tone, 'danger');
        assert.match(view.text, /Gagal menyimpan/);
        assert.equal(view.busy, false);
    });
});

describe('shouldAnnounce', () => {
    const saved = { text: 'Tersimpan', busy: false };
    const saving = { text: 'Menyimpan…', busy: true };

    it('tidak mengumumkan keadaan sibuk', () => {
        assert.equal(shouldAnnounce({
            previousText: 'Tersimpan otomatis',
            next: saving,
            now: 10000,
            lastAnnouncedAt: 0,
        }), false);
    });

    it('mengumumkan keadaan final yang berubah', () => {
        assert.equal(shouldAnnounce({
            previousText: 'Menyimpan…',
            next: saved,
            now: 10000,
            lastAnnouncedAt: 0,
        }), true);
    });

    it('tidak mengulang teks yang sama', () => {
        assert.equal(shouldAnnounce({
            previousText: 'Tersimpan',
            next: saved,
            now: 10000,
            lastAnnouncedAt: 0,
        }), false);
    });

    it('menahan pengumuman beruntun di bawah interval', () => {
        assert.equal(shouldAnnounce({
            previousText: 'Menyimpan…',
            next: saved,
            now: ANNOUNCE_INTERVAL_MS - 1,
            lastAnnouncedAt: 1,
        }), false);
    });

    it('mengumumkan lagi setelah interval lewat', () => {
        assert.equal(shouldAnnounce({
            previousText: 'Menyimpan…',
            next: saved,
            now: ANNOUNCE_INTERVAL_MS + 1,
            lastAnnouncedAt: 1,
        }), true);
    });
});
