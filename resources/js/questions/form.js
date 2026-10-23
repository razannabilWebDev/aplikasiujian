/**
 * Perilaku form Bank Soal (tambah/ubah) — Vanilla JS, tanpa library.
 *
 * Menangani:
 *  1. Editor rich-text (toolbar + sinkronisasi ke <textarea name="text">).
 *  2. Toggle jenis soal: Pilihan Ganda menunjukkan panel opsi, Uraian
 *     menyembunyikan & menonaktifkannya (input disabled tidak ikut di-submit).
 *  3. Opsi A–E dinamis: tambah/hapus baris (min 2, max 5), radio kunci
 *     selalu berpindah ke baris yang masih terlihat.
 *  4. Pratinjau gambar sebelum diunggah.
 *
 * Tanpa JS, halaman tetap berfungsi: textarea terlihat untuk diisi manual,
 * dan server menyaring HTML lewat App\Support\HtmlSanitizer.
 */

import { initRichEditor } from './editor';

const LETTERS = ['A', 'B', 'C', 'D', 'E'];
const MIN_OPTIONS = 2;

function initQuestionForm(form) {
    const typeSelect = form.querySelector('[data-type-select]');
    const optionsCard = form.querySelector('[data-options-card]');
    const addButton = optionsCard?.querySelector('[data-option-add]');
    const rows = [...(optionsCard?.querySelectorAll('[data-option-row]') ?? [])];
    const editor = form.querySelector('[data-rte-editor]');
    const textarea = form.querySelector('textarea[name="text"]');

    if (editor && textarea) {
        // Isi editor dari textarea (nilai lama saat validasi gagal).
        editor.innerHTML = textarea.value;
        editor.hidden = false;
        textarea.hidden = true;
        const rte = initRichEditor(editor, textarea);

        // Sinkronisasi terakhir saat submit (jaga-jaga event `input` terlewat).
        form.addEventListener('submit', rte.sync);

        /*
         * Form inline disimpan lewat fetch() (bukan submit native), jadi
         * `resources/js/questions/index.js` perlu memanggil sinkronisasi ini
         * secara eksplisit sebelum FormData dibaca.
         */
        form.syncRte = rte.sync;
    }

    /** Bacaan tunggal: baris mana yang sedang terlihat. */
    function visibleLetters() {
        return rows.filter((row) => !row.hidden).map((row) => row.dataset.optionRow);
    }

    /** Rapikan UI opsi sesuai kondisi sekarang (idempotent). */
    function refreshOptions() {
        if (!optionsCard) {
            return;
        }

        const isPg = typeSelect?.value === 'multiple_choice';
        optionsCard.hidden = !isPg;

        const visible = visibleLetters();

        rows.forEach((row) => {
            const letter = row.dataset.optionRow;
            const keep = isPg && visible.includes(letter);
            row.hidden = !keep;

            // Baris tersembunyi TIDAK boleh ikut ter-submit (kalau ikut,
            // payload bisa berisi opsi kosong/label ganda). Disabled input
            // tidak dikirimkan oleh browser.
            row.querySelectorAll('input').forEach((input) => {
                input.disabled = !keep;
            });

            // Tombol hapus hanya untuk baris yang terlihat, dan minimal 2
            // baris harus selalu tersisa.
            const remove = row.querySelector('[data-option-remove]');
            if (remove) {
                remove.hidden = !keep || visible.length <= MIN_OPTIONS;
            }
        });

        // Radio kunci tidak boleh mengarah ke baris yang hilang.
        const checked = form.querySelector('input[name="correct_answer"]:checked');
        if (checked && (checked.disabled || checked.closest('[data-option-row]').hidden)) {
            const firstVisible = rows.find((row) => row.dataset.optionRow === visible[0]);
            firstVisible?.querySelector('input[name="correct_answer"]')?.click();
        }
    }

    // Tambah opsi: baris berikutnya (E setelah D). Maksimal 5 baris.
    addButton?.addEventListener('click', () => {
        const next = LETTERS[visibleLetters().length];
        if (next) {
            const row = rows.find((candidate) => candidate.dataset.optionRow === next);
            if (row) {
                row.hidden = false;
                refreshOptions();
            }
        }
    });

    // Hapus opsi dari baris tertentu.
    rows.forEach((row) => {
        row.querySelector('[data-option-remove]')?.addEventListener('click', () => {
            row.hidden = true;
            refreshOptions();
        });
    });

    // Ganti jenis soal -> panel opsi ikut tampil/sembunyi.
    typeSelect?.addEventListener('change', refreshOptions);

    // Pratinjau gambar sebelum disimpan.
    const imageInput = form.querySelector('[data-image-input]');
    const imagePreview = form.querySelector('[data-image-preview]');
    const imageCurrent = form.querySelector('[data-image-current]');

    imageInput?.addEventListener('change', () => {
        const [file] = imageInput.files ?? [];
        if (!file || !imagePreview) {
            return;
        }

        const reader = new FileReader();
        reader.addEventListener('load', () => {
            imagePreview.src = String(reader.result);
            imagePreview.hidden = false;
            if (imageCurrent) {
                imageCurrent.hidden = true;
            }
        });
        reader.readAsDataURL(file);
    });

    refreshOptions();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-question-form]').forEach(initQuestionForm);
});

export { initQuestionForm };