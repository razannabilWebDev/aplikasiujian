/**
 * Bank Soal — panel per mapel + edit cepat (Vanilla JS, ES6+).
 *
 * Tanggung jawab modul ini:
 *  1. Buka/tutup panel mapel (accordion) tanpa reload.
 *  2. Muat form ubah soal secara lazy saat tombol "Ubah" diklik, lalu
 *     inisialisasi editor rich-text lewat `initQuestionForm()` yang sama
 *     dengan halaman Ubah penuh (tidak ada logika form kedua).
 *  3. Simpan satu soal via fetch() tanpa reload; ringkasan kartu diganti
 *     dengan HTML yang dirender server (format badge/kelas tidak
 *     diduplikasi di JS).
 *  4. "Simpan Semua": menyimpan seluruh form yang terbuka DAN berubah
 *     (dirty) satu per satu. Sengaja TIDAK memakai endpoint bulk supaya
 *     validasi tetap satu sumber (`UpdateQuestionRequest`) dan soal yang
 *     valid tidak ikut gagal saat satu soal lain tidak valid.
 *
 * Progressive enhancement: tanpa JS tombol "Ubah" adalah tautan biasa ke
 * halaman edit, dan seluruh panel ditampilkan lewat aturan <noscript>.
 */

import { initQuestionForm } from './form';

const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/**
 * @param {Element} root Wadah `[data-question-groups]`.
 */
function bindBankSoal(root) {
    root.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const toggle = target.closest('[data-subject-toggle]');

        if (toggle) {
            event.preventDefault();
            toggleSubject(toggle);
            return;
        }

        /*
         * Hapus grup impor: tombolnya ada DI DALAM <summary>, dan klik di
         * summary memicu toggle <details> sebagai default action.
         * preventDefault + stopPropagation membuat klik itu HANYA menjalankan
         * konfirmasi + submit form. Konfirmasi dijalankan manual di sini —
         * listener global `data-confirm` (app.js) tidak akan tereksekusi
         * karena propagasinya dihentikan di wadah ini.
         */
        const batchDelete = target.closest('[data-batch-delete]');

        if (batchDelete instanceof HTMLButtonElement) {
            event.preventDefault();
            event.stopPropagation();

            if (window.confirm(batchDelete.getAttribute('data-confirm') ?? '')) {
                batchDelete.closest('form')?.submit();
            }

            return;
        }

        const editLink = target.closest('[data-inline-edit]');

        if (editLink instanceof HTMLAnchorElement) {
            event.preventDefault();
            openInlineForm(editLink);
            return;
        }

        const cancel = target.closest('[data-inline-cancel]');

        if (cancel) {
            const form = cancel.closest('[data-inline-question-form]');
            closeInlineForm(form?.closest('[data-question-item]'));
            return;
        }

        const saveAllButton = target.closest('[data-inline-save-all]');

        if (saveAllButton instanceof HTMLButtonElement) {
            event.preventDefault();
            saveAll(saveAllButton);
        }
    });

    // Submit form inline ditangani di sini, bukan lewat submit native.
    // Listener `submit` milik form.js berjalan lebih dulu (target phase)
    // sehingga textarea sudah tersinkron dari editor.
    root.addEventListener('submit', (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-inline-question-form]')) {
            return;
        }

        event.preventDefault();
        saveForm(form);
    });

    // Tandai form berubah supaya "Simpan Semua" hanya menyentuh soal yang
    // benar-benar diedit. `input` menangkap editor rich-text, `change`
    // menangkap select/radio/file.
    const markDirtyFromEvent = (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const form = target.closest('[data-inline-question-form]');

        if (form) {
            markDirty(form);
        }
    };

    root.addEventListener('input', markDirtyFromEvent);
    root.addEventListener('change', markDirtyFromEvent);
}

/**
 * @param {Element} toggle Tombol mapel (nama atau tombol "Buka").
 */
function toggleSubject(toggle) {
    const group = toggle.closest('[data-subject-group]');
    const panel = group?.querySelector('[data-subject-panel]');

    if (!group || !panel) {
        return;
    }

    const willOpen = panel.hidden;
    panel.hidden = !willOpen;

    group.querySelectorAll('[data-subject-toggle]').forEach((button) => {
        button.setAttribute('aria-expanded', String(willOpen));
    });

    const label = group.querySelector('[data-subject-action-label]');

    if (label) {
        label.textContent = willOpen ? 'Tutup' : 'Buka';
    }

    group.querySelector('[data-subject-chevron]')?.classList.toggle('rotate-90', willOpen);
}

/**
 * Placeholder sementara saat form inline dimuat.
 *
 * Ruangnya sengaja dipesan (bukan halaman kosong) supaya tinggi daftar
 * tidak melompat saat markup server tiba, dan tombol "Ubah" tidak
 * terlihat tidak merespons sama sekali.
 *
 * @param {HTMLElement|null} slot
 */
function showInlineLoading(slot) {
    if (!slot) {
        return;
    }

    const wrapper = document.createElement('p');
    wrapper.className = 'inline-loading';
    wrapper.setAttribute('role', 'status');

    const spinner = document.createElement('span');
    spinner.className = 'spinner';
    spinner.setAttribute('aria-hidden', 'true');

    wrapper.append(spinner, document.createTextNode('Memuat form…'));

    slot.replaceChildren(wrapper);
    slot.hidden = false;
}

/**
 * @param {HTMLAnchorElement} link Tautan "Ubah" pada ringkasan soal.
 */
async function openInlineForm(link) {
    const item = link.closest('[data-question-item]');
    const slot = item?.querySelector('[data-inline-form-slot]');

    if (!item || !slot) {
        return;
    }

    // Klik kedua = tutup (tanpa membuang perubahan? perubahan memang
    // dibuang; tombol Batal melakukan hal yang sama dengan label jelas).
    if (!slot.hidden) {
        closeInlineForm(item);
        return;
    }

    if (slot.dataset.loaded === '1') {
        slot.hidden = false;
        link.setAttribute('aria-expanded', 'true');
        return;
    }

    if (link.dataset.loading === '1') {
        return;
    }

    link.dataset.loading = '1';
    link.setAttribute('aria-busy', 'true');
    link.classList.add('is-loading');

    showInlineLoading(slot);

    try {
        const response = await fetch(link.dataset.inlineEdit, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        slot.innerHTML = await response.text();

        const form = slot.querySelector('[data-inline-question-form]');

        if (form) {
            // Toolbar editor + perilaku opsi dipasang setelah markup masuk;
            // form.js hanya memindai form yang ada saat DOMContentLoaded.
            initQuestionForm(form);
        }

        slot.dataset.loaded = '1';
        slot.hidden = false;
        link.setAttribute('aria-expanded', 'true');
        form?.scrollIntoView({ block: 'nearest' });
    } catch {
        // Jangan tinggalkan placeholder "Memuat form…" yang berbohong:
        // kalau gagal, area dikosongkan lagi dan toast yang menjelaskan.
        slot.replaceChildren();
        slot.hidden = true;
        window.Toast?.danger('Gagal memuat form soal. Periksa koneksi lalu coba lagi.');
    } finally {
        delete link.dataset.loading;
        link.removeAttribute('aria-busy');
        link.classList.remove('is-loading');
    }
}

/**
 * @param {Element|null} item Kartu soal.
 * @param {{ force?: boolean }} options `force` = tutup tanpa konfirmasi
 *        (dipakai setelah penyimpanan sukses).
 */
function closeInlineForm(item, { force = false } = {}) {
    if (!item) {
        return;
    }

    const slot = item.querySelector('[data-inline-form-slot]');

    if (!slot) {
        return;
    }

    const form = slot.querySelector('[data-inline-question-form]');

    // Jangan buang editan tanpa peringatan. Setelah simpan sukses,
    // `data-dirty` sudah dihapus sehingga konfirmasi ini tidak muncul.
    if (!force && form?.dataset.dirty === '1'
        && !window.confirm('Tutup form ini? Perubahan yang belum disimpan akan hilang.')) {
        return;
    }

    slot.hidden = true;
    slot.innerHTML = '';
    slot.dataset.loaded = '0';
    item.querySelector('[data-inline-edit]')?.setAttribute('aria-expanded', 'false');
    updateSaveAll(item.closest('[data-subject-group]'));
}

/**
 * @param {HTMLFormElement} form
 */
function markDirty(form) {
    if (form.dataset.dirty !== '1') {
        form.dataset.dirty = '1';
    }

    updateSaveAll(form.closest('[data-subject-group]'));
}

/**
 * Sinkronkan visibilitas + label tombol "Simpan Semua" dengan jumlah form
 * yang terbuka dan berubah.
 *
 * @param {Element|null} group
 */
function updateSaveAll(group) {
    const button = group?.querySelector('[data-inline-save-all]');

    if (!button) {
        return;
    }

    const dirty = group.querySelectorAll('[data-inline-question-form][data-dirty="1"]').length;

    button.hidden = dirty === 0;
    button.disabled = dirty === 0 || button.dataset.saving === '1';

    if (button.dataset.saving !== '1') {
        button.textContent = dirty > 0 ? `Simpan Semua (${dirty})` : 'Simpan Semua';
    }
}

/**
 * @param {HTMLFormElement} form
 * @param {{ quiet?: boolean }} options `quiet` = jangan toast sukses per soal
 *        (dipakai "Simpan Semua" yang menampilkan satu ringkasan).
 * @returns {Promise<boolean>}
 */
async function saveForm(form, { quiet = false } = {}) {
    // Pastikan isi contenteditable sudah masuk ke <textarea name="text">.
    form.syncRte?.();

    clearErrors(form);

    const submit = form.querySelector('[data-inline-submit]');
    const submitLabel = submit?.textContent ?? '';

    if (submit) {
        submit.disabled = true;
        submit.textContent = 'Menyimpan…';
    }

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrfToken,
            },
        });

        const payload = await response.json().catch(() => ({}));

        if (response.status === 422) {
            showErrors(form, payload.errors ?? {});

            if (!quiet) {
                window.Toast?.danger('Periksa kembali isian soal.');
            }

            return false;
        }

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        applySummary(form, payload.summary_html);
        delete form.dataset.dirty;
        closeInlineForm(form.closest('[data-question-item]'));

        if (!quiet) {
            window.Toast?.success(payload.message ?? 'Soal berhasil diperbarui.');
        }

        return true;
    } catch {
        if (!quiet) {
            window.Toast?.danger('Gagal menyimpan soal. Periksa koneksi lalu coba lagi.');
        }

        return false;
    } finally {
        if (submit) {
            submit.disabled = false;
            submit.textContent = submitLabel;
        }
    }
}

/**
 * @param {HTMLButtonElement} button
 */
async function saveAll(button) {
    const group = button.closest('[data-subject-group]');

    if (!group) {
        return;
    }

    const forms = [...group.querySelectorAll('[data-inline-question-form][data-dirty="1"]')];

    if (forms.length === 0) {
        window.Toast?.info('Belum ada perubahan yang perlu disimpan.');
        return;
    }

    button.dataset.saving = '1';
    button.disabled = true;

    let saved = 0;
    let failed = 0;

    for (const [index, form] of forms.entries()) {
        button.textContent = `Menyimpan ${index + 1}/${forms.length}…`;

        if (await saveForm(form, { quiet: true })) {
            saved += 1;
        } else {
            failed += 1;
        }
    }

    delete button.dataset.saving;

    // `form` yang sukses sudah dilepas dari DOM oleh closeInlineForm(),
    // jadi hitungan dirty di sini hanya menyisakan form yang gagal.
    updateSaveAll(group);

    if (saved > 0) {
        window.Toast?.success(`${saved} soal berhasil disimpan.`);
    }

    if (failed > 0) {
        window.Toast?.danger(`${failed} soal gagal disimpan. Periksa pesan error pada form terkait.`);
    }
}

/**
 * Ganti ringkasan kartu dengan HTML yang dirender server.
 *
 * @param {HTMLFormElement} form
 * @param {string} html
 */
function applySummary(form, html) {
    if (typeof html !== 'string' || html.trim() === '') {
        return;
    }

    const item = form.closest('[data-question-item]');
    const current = item?.querySelector('[data-question-summary]');

    if (!item || !current) {
        return;
    }

    const template = document.createElement('template');
    template.innerHTML = html.trim();

    const next = template.content.firstElementChild;

    if (!next) {
        return;
    }

    current.replaceWith(next);
    refreshGroupCounts(item.closest('[data-subject-group]'));
}

/**
 * Hitung ulang "Jumlah Soal" / "Komposisi" setelah jenis soal berubah.
 *
 * @param {Element|null} group
 */
function refreshGroupCounts(group) {
    if (!group) {
        return;
    }

    const total = group.querySelectorAll('[data-question-item]').length;
    const multipleChoice = group.querySelectorAll('[data-question-type="multiple_choice"]').length;
    const essay = group.querySelectorAll('[data-question-type="essay"]').length;

    const totalEl = group.querySelector('[data-subject-count="total"]');
    const pgEl = group.querySelector('[data-subject-count="pg"]');
    const essayEl = group.querySelector('[data-subject-count="essay"]');

    if (totalEl) {
        totalEl.textContent = `${total} soal`;
    }

    if (pgEl) {
        pgEl.textContent = `PG ${multipleChoice}`;
    }

    if (essayEl) {
        essayEl.textContent = `Uraian ${essay}`;
    }
}

/**
 * Hapus penanda error dari percobaan simpan sebelumnya.
 *
 * @param {HTMLFormElement} form
 */
function clearErrors(form) {
    form.querySelectorAll('[data-inline-error]').forEach((node) => node.remove());
    form.querySelector('[data-inline-error-summary]')?.remove();

    form.querySelectorAll('[aria-invalid="true"]').forEach((node) => {
        node.removeAttribute('aria-invalid');
        node.classList.remove('border-danger');
    });
}

/**
 * Tampilkan error validasi 422: ringkasan di atas form + tanda di field.
 *
 * @param {HTMLFormElement} form
 * @param {Record<string, string|string[]>} errors
 */
function showErrors(form, errors) {
    const entries = Object.entries(errors ?? {});

    if (entries.length === 0) {
        return;
    }

    const summary = document.createElement('div');
    summary.setAttribute('data-inline-error-summary', '');
    summary.setAttribute('role', 'alert');
    summary.className = 'mb-4 rounded-md border border-danger/40 bg-danger/10 px-3 py-2.5 text-caption text-danger';

    const title = document.createElement('p');
    title.className = 'font-medium';
    title.textContent = 'Periksa kembali isian soal:';
    summary.appendChild(title);

    const list = document.createElement('ul');
    list.className = 'mt-1 list-disc space-y-0.5 pl-4';

    entries.forEach(([field, messages]) => {
        const message = Array.isArray(messages) ? messages[0] : String(messages);
        const item = document.createElement('li');
        item.textContent = message;
        list.appendChild(item);

        // Nama field di DOM memakai bracket (`options[A]`) sedangkan kunci
        // error Laravel memakai dot (`options.A`).
        const domName = field.replace(/\.([A-Z])$/, '[$1]');
        const input = [...form.querySelectorAll('[name]')].find(
            (candidate) => candidate.name === field || candidate.name === domName,
        );

        if (!input || input.type === 'hidden') {
            return;
        }

        input.setAttribute('aria-invalid', 'true');
        input.classList.add('border-danger');

        if (input.parentElement.querySelector('[data-inline-error]')) {
            return;
        }

        const note = document.createElement('p');
        note.setAttribute('data-inline-error', '');
        note.className = 'mt-1 text-caption text-danger';
        note.textContent = message;
        input.insertAdjacentElement('afterend', note);
    });

    summary.appendChild(list);
    form.prepend(summary);
}

function init() {
    document.querySelectorAll('[data-question-groups]').forEach(bindBankSoal);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}
