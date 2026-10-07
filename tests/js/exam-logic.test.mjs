/**
 * Test unit untuk logika murni ruang ujian.
 *
 * Dipakai `node --test` dari Node bawaan -- tanpa framework, tanpa
 * dependency baru, sesuai batasan "Tanpa library pihak ketiga".
 *
 * Cakupannya sengaja cuma hal-hal yang TIDAK bisa dibuktikan dari sisi
 * PHP dan juga tidak bisa dibuktikan di browser tanpa alat peramban:
 *
 *   - `formatRemaining()`  format MM:SS / HH:MM:SS
 *   - `shouldCorrect()`   keputusan mengoreksi drift timer
 *   - `backoffDelay()`    jeda percobaan ulang
 *
 * Yang TIDAK diuji di sini dan memang tidak bisa: focus trap modal,
 * perangkap fokus, dan urutan request. Semuanya butuh DOM sungguhan.
 * Untuk bagian itu, andalkan verifikasi manual di browser.
 *
 * Jalankan: `npm test`
 */

import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { backoffDelay } from '../../resources/js/exam/backoff.js';
import {
    DEFAULT_THROTTLE_MS,
    MAX_DRAIN_PER_FLUSH,
    createThrottle,
    describeEntry,
} from '../../resources/js/exam/guard-queue.js';
import { formatRemaining, shouldCorrect } from '../../resources/js/exam/timer.js';
import {
    isCaptureShortcut,
    isDevtoolsShortcut,
} from '../../resources/js/exam/shortcuts.js';

describe('formatRemaining', () => {
    it('memformat di bawah satu jam sebagai MM:SS', () => {
        assert.equal(formatRemaining(0), '00:00');
        assert.equal(formatRemaining(5), '00:05');
        assert.equal(formatRemaining(65), '01:05');
        assert.equal(formatRemaining(599), '09:59');
        assert.equal(formatRemaining(1800), '30:00');
    });

    it('memformat satu jam ke atas sebagai HH:MM:SS', () => {
        assert.equal(formatRemaining(3600), '01:00:00');
        assert.equal(formatRemaining(3661), '01:01:01');
        assert.equal(formatRemaining(36000), '10:00:00');
    });

    /*
     * Kasus yang akan terlihat di layar kalau tidak ditangani: angka
     * negatif akan dirender menjadi "00:-1", dan siswa akan mengira
     * timer-nya rusak -- bukan bahwa waktu ujiannya sudah habis.
     */
    it('tidak pernah menghasilkan karakter negatif atau NaN', () => {
        assert.equal(formatRemaining(-1), '00:00');
        assert.equal(formatRemaining(-3600), '00:00');
        assert.equal(formatRemaining(NaN), '00:00');
        assert.equal(formatRemaining(undefined), '00:00');
        assert.equal(formatRemaining(90.7), '01:30');
    });
});

describe('shouldCorrect', () => {
    /*
     * Ambang 3 detik bukan angka arbitrer:
     *  - cukup besar untuk menutup jeda `setInterval` di tab latar yang
     *    bisa mencapai satu menit,
     *  - cukup kecil untuk tetap akurat saat jitter jaringan hanya
     *    beberapa ratus milidetik.
     */
    it('mengabaikan selisih kecil supaya timer tidak berkedip', () => {
        assert.equal(shouldCorrect(1000, 1000), false);
        assert.equal(shouldCorrect(1000, 1001), false);
        assert.equal(shouldCorrect(1000, 999), false);
        assert.equal(shouldCorrect(1000, 1002), false);
    });

    it('meluruskan begitu selisih mencapai ambang', () => {
        assert.equal(shouldCorrect(1000, 997), true);
        assert.equal(shouldCorrect(1000, 1003), true);
        assert.equal(shouldCorrect(1000, 940), true);
    });

    it('menghormati ambang yang dikirim server', () => {
        assert.equal(shouldCorrect(100, 90, 15), false);
        assert.equal(shouldCorrect(100, 90, 10), true);
        assert.equal(shouldCorrect(100, 90, 30), false);
    });

    /*
     * Sisi server tidak akan pernah mengirim angka NaN, tapi sisi
     * peramban: `state.remaining_seconds` yang undefined akan
     * membuat `Math.abs(NaN)` bernilai NaN, dan `NaN >= 3` bernilai
     * false -- artinya koreksi diam-diam dilewati. Lebih aman dianggap
     * perlu diluruskan supaya angka di layar kembali normal.
     */
    it('berpihak pada koreksi kalau salah satu sisinya tidak valid', () => {
        assert.equal(shouldCorrect(1000, undefined), true);
        assert.equal(shouldCorrect(1000, NaN), true);
    });
});

describe('backoffDelay', () => {
    it('menggandakan jeda sampai dibatasi 8 detik', () => {
        assert.equal(backoffDelay(0), 1000);
        assert.equal(backoffDelay(1), 2000);
        assert.equal(backoffDelay(2), 4000);
        assert.equal(backoffDelay(3), 8000);
    });

    it('tidak pernah melebihi batas, berapa pun percobaannya', () => {
        // `2 ** 40` sudah meloverflow ke Infinity kalau tidak ada
        // `Math.min`, dan `setTimeout` dengan Infinity akan menua.
        assert.equal(backoffDelay(40), 8000);
        assert.equal(backoffDelay(1000), 8000);
    });

    it('menangani indeks negatif tanpa menghasilkan pecahan', () => {
        assert.equal(backoffDelay(-1), 1000);
    });
});

/*
 * Throttle log pelanggaran (sub-tahap 1B3a).
 *
 * Bagian ini ada karena throttle inilah yang menjaga kuota
 * `exam-poll` (30/menit) yang dipakai BERSAMA heartbeat. Kalau throttle
 * bocor, heartbeat ikut terpotong, `last_heartbeat_at` jadi basi, dan
 * sub-tahap 1C akan menutup sesi yang sedang dikerjakan dengan benar.
 * Jadi sifat di bawah ini bukan soal kecepatan -- ini soal
 * benar atau salahnya bukti yang sampai ke pengawas.
 */
describe('createThrottle', () => {
    const JENIS = ['right_click', 'copy', 'text_cut', 'paste', 'selection_blocked'];

    it('tidak menahan kejadian pertama', () => {
        const throttle = createThrottle(3000);

        throttle.record('right_click');

        // Tanpa ini, klik kanan pertama siswa akan hilang sampai halaman
        // ditutup -- dan biasanya itu satu-satunya bukti yang pernah ada.
        assert.deepEqual(throttle.take(0), { type: 'right_click', count: 1 });
    });

    it('menahan kejadian berikutnya sampai jeda global habis', () => {
        const throttle = createThrottle(3000);

        throttle.record('right_click');
        assert.notEqual(throttle.take(0), null);

        throttle.record('copy');

        assert.equal(throttle.take(0), null);
        assert.equal(throttle.take(2999), null);
        assert.equal(throttle.isPending(), true);

        assert.deepEqual(throttle.take(3000), { type: 'copy', count: 1 });
    });

    /*
     * Ini inti dari throttle GLOBAL. Throttle per-jenis akan melepas
     * kelima jenis sekaligus di detik yang sama, lalu mengulang setiap 3
     * detik: 100 laporan per menit, hampir empat kali lipat kuota.
     */
    it('berlaku global, bukan per jenis', () => {
        const throttle = createThrottle(3000);

        JENIS.forEach((type) => throttle.record(type));

        // Kelima jenis tercatat pada detik yang sama. Throttle per-jenis
        // akan melepas semuanya sekaligus di detik nol itu juga.
        assert.notEqual(throttle.take(0), null);
        assert.equal(throttle.take(0), null);
        assert.equal(throttle.take(2999), null);

        const sentAt = [];
        let now = 3000;

        while (throttle.isPending() && now < 30000) {
            if (throttle.take(now)) {
                sentAt.push(now);
            }

            now += 100;
        }

        // Lima jenis, satu per jendela 3 detik. Throttle per-jenis
        // menyelesaikan semuanya di 0 ms; yang ini butuh 12 detik.
        assert.equal(sentAt.length, 4);
        assert.equal(sentAt[3], 12000);
    });

    it('menggabungkan kejadian berulang jadi satu laporan bercount', () => {
        const throttle = createThrottle(3000);

        for (let i = 0; i < 40; i += 1) {
            throttle.record('right_click');
        }

        assert.equal(throttle.countOf('right_click'), 40);
        assert.equal(throttle.pendingTypes(), 1);
        assert.deepEqual(throttle.take(0), { type: 'right_click', count: 40 });
    });

    it('membuang antrean dalam urutan pencatatan', () => {
        const throttle = createThrottle(3000);

        throttle.record('copy');
        throttle.record('right_click');
        throttle.record('paste');

        assert.deepEqual(throttle.take(0), { type: 'copy', count: 1 });
        assert.deepEqual(throttle.take(4000), { type: 'right_click', count: 1 });
        assert.deepEqual(throttle.take(8000), { type: 'paste', count: 1 });
        assert.equal(throttle.take(12000), null);
    });

    /*
     * `drain()` berjalan di `pagehide`, di jalur yang tidak ada jeda dan
     * tidak ada retry. Kalau tidak dibatasi, satu kali flush bisa menembus
     * kuota.
     */
    it('drain() menghormati batas jenis per sekali flush', () => {
        const throttle = createThrottle(3000);

        JENIS.forEach((type) => throttle.record(type));

        const drained = throttle.drain();

        assert.equal(drained.length, MAX_DRAIN_PER_FLUSH);
        assert.equal(throttle.isPending(), false);
    });

    /*
     * `ViolationType` kini punya 10 jenis (1B3a + 1B3b + 1B3c), tapi cap
     * `drain()` TETAP 5 karena kuota `exam-poll` tidak ikut naik
     * (Catatan Teknis № 28): 23/menit jalan normal + burst 5 = 28,
     * masih di bawah 30. Kelebihan 5 jenis bukan dibuang diam-diam --
     * mereka menunggu jalur throttle normal (3 detik) untuk dikirim.
     */
    it('drain() tetap membatasi 10 jenis menjadi 5 karena kuota tidak naik', () => {
        const throttle = createThrottle(3000);

        [
            'right_click', 'copy', 'text_cut', 'paste', 'selection_blocked',
            'tab_switch', 'fullscreen_exit', 'window_blur', 'devtools',
            'screenshot_attempt',
        ].forEach((type) => throttle.record(type));

        const drained = throttle.drain();

        assert.equal(drained.length, MAX_DRAIN_PER_FLUSH);
        assert.equal(throttle.pendingTypes(), 5);
    });

    it('drain() mengosongkan antrean sehingga flush ganda tidak mengirim dua kali', () => {
        const throttle = createThrottle(3000);

        throttle.record('right_click');
        throttle.record('copy');

        assert.equal(throttle.drain().length, 2);
        // `visibilitychange` DAN `pagehide` bisa keduanya terpanggil.
        assert.deepEqual(throttle.drain(), []);
    });

    it('drain() tidak membuka kembali jendela throttle', () => {
        const throttle = createThrottle(3000);

        throttle.record('right_click');
        throttle.take(0);
        throttle.record('copy');

        throttle.drain();

        // Kalau `drain()` mengulang `lastSentAt`, satu `pagehide`
        // ditambah satu `visibilitychange` bisa menembus kuota.
        assert.equal(throttle.take(1000), null);
    });

    /*
     * Jaminan kuota yang sebenarnya. 500 kejadian dari lima jenis,
     * tersebar di 0..59880 ms, tidak boleh menghasilkan lebih dari 20
     * laporan: `exam-poll` menyediakan 30 per menit dan heartbeat sudah
     * memakan 3.
     */
    it('tidak pernah melampaui 20 laporan per menit walau dibanjiri 500 kejadian', () => {
        const throttle = createThrottle(DEFAULT_THROTTLE_MS);

        let sent = 0;

        for (let i = 0; i < 500; i += 1) {
            throttle.record(JENIS[i % JENIS.length]);

            // 500 kejadian tersebar rata dalam 60 detik.
            if (throttle.take(i * 120)) {
                sent += 1;
            }
        }

        // Kirim di 0, lalu setiap kelipatan 3000 ms: 0, 3000, ... 57000.
        assert.equal(sent, 20);
        assert.ok(
            sent + 3 <= 30,
            `laporan ${sent}/menit + heartbeat 3/menit harus muat di kuota exam-poll 30/menit`,
        );

        // Sisa antrean masih ada dan harus keluar lewat `drain()`.
        assert.equal(throttle.isPending(), true);
    });

    it('countOf mengembalikan 0 untuk jenis yang tidak pernah tercatat', () => {
        const throttle = createThrottle(3000);

        assert.equal(throttle.countOf('paste'), 0);
    });
});

describe('describeEntry', () => {
    it('tidak menulis apa pun untuk kejadian tunggal', () => {
        // Deskripsi kosong membuat baris `violations` lebih bersih dan
        // tidak menyiratkan ada pengulangan yang tidak terjadi.
        assert.equal(describeEntry({ type: 'right_click', count: 1 }), null);
    });

    it('menyebut jumlah saat kejadian digabung', () => {
        // Tanpa ini, "klik kanan sekali" dan "menahan klik kanan 40 kali"
        // menghasilkan satu baris yang identik -- pengawas Fase 3 tidak
        // bisa membedakan keduanya.
        const text = describeEntry({ type: 'right_click', count: 40 });

        assert.ok(text.includes('40'));
        assert.ok(text.length <= 255, 'harus muat di kolom description (max:255)');
    });

    it('tidak membocorkan angka throttle atau rate limiter', () => {
        // Siswa bisa membaca respons server sendiri. Menyebut angka
        // internal di teks yang juga dilihat siswa hanya memberi tahu
        // ada batas, tanpa menambah informasi yang berguna.
        const text = describeEntry({ type: 'copy', count: 9 });

        assert.ok(!text.includes('3000'));
        assert.ok(!text.includes('30'));
        assert.ok(!text.includes('throttle'));
    });
});

/*
 * Pemeriksa jalan pintas keyboard (1B3c / sub-tahap 1B3a).
 *
 * Dipisah ke `shortcuts.js` supaya bisa diuji di sini: `guard.js`
 * menarik `toast.js` yang menyentuh `document`, jadi tidak bisa
 * di-import oleh Node. Yang diunci test ini bukan kecepatan, tapi
 * PERBATASAN kedua fungsi -- terlalu longgar = pintu curang lolos tanpa
 * jejak, terlalu ketat = siswa yang menulis jawaban uraian kena blokir
 * tanpa tahu kenapa.
 */
describe('shortcuts keyboard guard', () => {
    const key = (overrides) => ({
        key: 'x',
        ctrlKey: false,
        metaKey: false,
        shiftKey: false,
        altKey: false,
        ...overrides,
    });

    it('mengenali F12 dan Ctrl/⌘+Shift+I/J/C sebagai alat pengembang', () => {
        assert.equal(isDevtoolsShortcut(key({ key: 'F12' })), true);
        assert.equal(isDevtoolsShortcut(key({ ctrlKey: true, shiftKey: true, key: 'I' })), true);
        assert.equal(isDevtoolsShortcut(key({ ctrlKey: true, shiftKey: true, key: 'J' })), true);
        assert.equal(isDevtoolsShortcut(key({ ctrlKey: true, shiftKey: true, key: 'C' })), true);
        assert.equal(isDevtoolsShortcut(key({ metaKey: true, shiftKey: true, key: 'I' })), true);
    });

    it('menganggap Ctrl+I/Shift biasa sebagai mengetik biasa, bukan devtools', () => {
        // Ctrl+Shift+C tanpa modifier lain memang devtools (inspeksi
        // elemen), tapi Ctrl+C untuk menyalin jawaban TIDAK boleh
        // terkena: menyalin teks milik sendiri diblokir terpisah oleh
        // listener `copy`, bukan lewat pintasan ini.
        assert.equal(isDevtoolsShortcut(key({ ctrlKey: true, key: 'C' })), false);
        assert.equal(isDevtoolsShortcut(key({ ctrlKey: true, key: 'I' })), false);
        assert.equal(isDevtoolsShortcut(key({ key: 'i' })), false);
        assert.equal(isDevtoolsShortcut(key({ altKey: true, key: 'F12' })), true);
        // F12 tetap devtools walau Alt/Shift ikut menekan: peramban
        // tidak peduli modifier tambahan untuk pintasan itu.
    });

    it('mengenali PrintScreen/Print dan Ctrl/⌘+P sebagai ambil gambar/cetak', () => {
        assert.equal(isCaptureShortcut(key({ key: 'PrintScreen' })), true);
        assert.equal(isCaptureShortcut(key({ key: 'Print' })), true);
        assert.equal(isCaptureShortcut(key({ ctrlKey: true, key: 'p' })), true);
        assert.equal(isCaptureShortcut(key({ ctrlKey: true, key: 'P' })), true);
        assert.equal(isCaptureShortcut(key({ metaKey: true, key: 'p' })), true);
    });

    it('tidak menganggap Ctrl+Shift+P atau Ctrl+Alt+P sebagai cetak', () => {
        // Ctrl+Shift+P = command menu / mode peramban; Ctrl+Alt+P
        // bukan pintasan cetak di peramban mana pun. Keduanya harus
        // lolos tanpa catatan supaya kuota `exam-poll` tidak terbakar
        // oleh kejadian yang bukan upaya mengambil gambar.
        assert.equal(isCaptureShortcut(key({ ctrlKey: true, shiftKey: true, key: 'P' })), false);
        assert.equal(isCaptureShortcut(key({ ctrlKey: true, altKey: true, key: 'p' })), false);
        assert.equal(isCaptureShortcut(key({ key: 'p' })), false);
        // F12 bukan pintasan cetak dan sebaliknya -- dua jalur tidak
        // boleh tumpang tindih, kalau tidak satu kejadian bisa dicatat
        // dua kali dengan bobot berbeda.
        assert.equal(isCaptureShortcut(key({ key: 'F12' })), false);
        assert.equal(isDevtoolsShortcut(key({ key: 'PrintScreen' })), false);
    });
});
