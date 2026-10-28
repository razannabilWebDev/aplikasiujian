/**
 * Interaksi pratinjau impor massal pengguna (tasklist 8.3, perluasan kapasitas).
 *
 * Vanilla JS, tanpa dependensi baru (aturan stack).
 *
 * Tiga tanggung jawab:
 *
 *  1. **Seleksi lintas halaman.** Pratinjau dipaginasi (100 baris/halaman),
 *     jadi checkbox di halaman 1 hilang begitu admin pindah ke halaman 2.
 *     Seleksi disimpan di `sessionStorage` dengan kunci token pratinjau, dan
 *     dipulihkan setiap kali halaman dirender. Saat submit, seluruh seleksi
 *     diserialisasi menjadi satu string rentang (`"2-4,10,12-15"`) ke field
 *     `rows_compact` — satu variabel POST, berapa pun barisnya.
 *  2. **Pilih semua.** Checkbox "pilih semua" memilih SEMUA baris valid di
 *     seluruh pratinjau (daftarnya disisipkan server sebagai
 *     `data-import-valid-lines`), bukan hanya halaman yang sedang tampil.
 *     Baris bermasalah tidak punya checkbox sama sekali di markup.
 *  3. **Penghitung total.** Angka "N dari M baris valid akan disimpan"
 *     menghitung SEMUA baris terpilih lintas halaman, bukan halaman aktif.
 *
 * Tanpa JavaScript, formulir tetap berfungsi sebagian: checkbox halaman aktif
 * terkirim sebagai `rows[]` dan digabung server dengan `rows_compact`. Ini
 * peningkatan bertahap, bukan penggantian.
 */

import { beginBusy } from '../loading';

(function () {
    'use strict';

    const form = document.querySelector('[data-import-store]');

    if (!form) {
        return;
    }

    const compact = form.querySelector('[data-import-compact]');
    const selectAll = form.querySelector('[data-select-all]');
    const counter = form.querySelector('[data-import-selected]');

    const token = form.getAttribute('data-import-token') || '';
    let validLines = [];

    try {
        const parsed = JSON.parse(form.getAttribute('data-import-valid-lines') || '[]');
        if (Array.isArray(parsed)) {
            validLines = parsed.map(String);
        }
    } catch (err) {
        validLines = [];
    }

    const totalValid = validLines.length;
    const storageKey = token ? 'usimp:' + token : null;

    // Seleksi disimpan sebagai Set string nomor baris.
    let selection = new Set();

    /**
     * Muat seleksi dari `sessionStorage`.
     *
     * @returns {void}
     */
    function fromStorage() {
        if (!storageKey) {
            return;
        }

        try {
            const raw = JSON.parse(sessionStorage.getItem(storageKey) || '[]');

            if (Array.isArray(raw)) {
                selection = new Set(raw.map(String));
            }
        } catch (err) {
            selection = new Set();
        }
    }

    /**
     * Simpan seleksi ke `sessionStorage`.
     *
     * @returns {void}
     */
    function toStorage() {
        if (!storageKey) {
            return;
        }

        try {
            sessionStorage.setItem(storageKey, JSON.stringify(Array.from(selection)));
        } catch (err) {
            // Penyimpanan penuh / diblokir — seleksi lintas halaman hilang,
            // tapi halaman ini tetap bisa disimpan lewat checkbox-nya.
        }
    }

    /**
     * Buang nomor baris yang sudah tidak valid dari seleksi.
     *
     * Pratinjau bisa berubah di antara dua kunjungan? Tidak — token baru untuk
     * pratinjau baru. Tapi pertahanan ini murah dan menjaga konsistensi.
     *
     * @returns {void}
     */
    function pruneToValid() {
        const validSet = new Set(validLines);
        let changed = false;

        for (const line of Array.from(selection)) {
            if (!validSet.has(line)) {
                selection.delete(line);
                changed = true;
            }
        }

        if (changed) {
            toStorage();
        }
    }

    /**
     * Cocokkan checkbox halaman ini dengan seleksi tersimpan.
     *
     * @returns {void}
     */
    function refreshCheckboxes() {
        form.querySelectorAll('[data-import-select]').forEach(function (box) {
            box.checked = selection.has(String(box.value));
        });
    }

    /**
     * Perbarui angka "N dari M" dan status checkbox "pilih semua".
     *
     * @returns {void}
     */
    function refresh() {
        const checked = selection.size;

        if (counter) {
            counter.textContent = String(checked);
        }

        if (selectAll && totalValid > 0) {
            const all = checked === totalValid;

            // `indeterminate` harus diset eksplisit. Tanpa itu, checkbox
            // menampilkan "terpilih semua" padahal sebagian baris belum —
            // status yang lebih merusak daripada tidak menampilkan apa-apa.
            selectAll.checked = all;
            selectAll.indeterminate = !all && checked > 0;
        }
    }

    // Delegasi: checkbox bertambah/berkurang setiap pindah halaman, jadi
    // pasang satu listener di form, bukan satu per checkbox.
    form.addEventListener('change', function (event) {
        const box = event.target.closest('[data-import-select]');

        if (!box) {
            return;
        }

        if (box.checked) {
            selection.add(String(box.value));
        } else {
            selection.delete(String(box.value));
        }

        toStorage();
        refresh();
    });

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            if (selectAll.checked) {
                validLines.forEach(function (line) {
                    selection.add(String(line));
                });
            } else {
                selection = new Set();
            }

            toStorage();
            refreshCheckboxes();
            refresh();
        });
    }

    /**
     * Ubah seleksi menjadi string rentang yang ringkas: {2,3,4,10,12,13,14,15}
     * menjadi "2-4,10,12-15".
     *
     * @returns {string}
     */
    function serializeRanges() {
        const sorted = Array.from(selection)
            .map(function (value) {
                return parseInt(value, 10);
            })
            .filter(function (number) {
                return Number.isInteger(number) && number >= 2;
            })
            .sort(function (a, b) {
                return a - b;
            });

        const parts = [];
        let start = null;
        let previous = null;

        sorted.forEach(function (number) {
            if (start === null) {
                start = number;
                previous = number;

                return;
            }

            if (number === previous + 1) {
                previous = number;

                return;
            }

            parts.push(start === previous ? String(start) : start + '-' + previous);
            start = number;
            previous = number;
        });

        if (start !== null) {
            parts.push(start === previous ? String(start) : start + '-' + previous);
        }

        return parts.join(',');
    }

    form.addEventListener('submit', function (event) {
        if (compact) {
            compact.value = serializeRanges();
        }

        /*
         * Label dinamis dari jumlah baris terpilih. Angka ini satu-satunya
         * umpan balik yang berguna saat admin menunggu: penyimpanan
         * menjalankan bcrypt per baris, jadi 200 baris bisa terasa lama.
         * Form ini juga membawa `data-loading-label` sebagai jaring
         * pengaman kalau modul ini gagal dimuat.
         */
        const submit = event.submitter ?? form.querySelector('[data-import-submit]');
        const count = selection.size;

        beginBusy(
            submit,
            count > 0 ? `Menyimpan ${count} baris…` : 'Menyimpan baris terpilih…',
        );
    });

    fromStorage();
    pruneToValid();
    refreshCheckboxes();
    refresh();
})();