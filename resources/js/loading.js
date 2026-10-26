/**
 * Loading state untuk aksi yang dikirim lewat POST biasa (navigasi
 * penuh), DESIGN_SYSTEM.md § 30.
 *
 * Kenapa modul terpisah, bukan satu blok di `app.js`:
 *
 *  1. **Opt-in.** Atribut `data-loading-label` hanya dipasang pada aksi
 *     yang benar-benar mengerjakan sesuatu di server (simpan, impor,
 *     nilai, masuk). Form filter GET, logout, dan tombol hapus per baris
 *     sengaja TIDAK memakainya -- menonaktifkan tombol hapus selama
 *     navigasi hanya menambah keadaan yang bisa macet.
 *  2. **Satu sumber markup.** Sebelumnya tiap halaman impor mengganti
 *     `innerHTML` tombolnya sendiri dan kehilangan ikon tanpa jalan
 *     pulang. Di sini markup asli disimpan per tombol dan dipulihkan
 *     lewat `endBusy()`, sehingga tidak ada tiga versi perilaku.
 *  3. **Aman untuk form yang ditangani JavaScript.** Listener dipasang
 *     di `document` (fase bubble), jadi `preventDefault()` dari handler
 *     form (form soal inline, `data-confirm`) sudah terlihat lebih dulu
 *     dan tombol tidak pernah dinonaktifkan untuk submit yang dibatalkan.
 *
 * Tanpa JavaScript, seluruh alur tetap berjalan: atribut ini hanya
 * memperkaya tampilan, bukan syarat fungsi.
 */

const BUSY = '1';

/** @type {WeakMap<Element, string>} */
const originalMarkup = new WeakMap();

/** @type {WeakMap<Element, () => void>} */
const installedRoots = new WeakMap();

/**
 * @param {Element|null|undefined} element
 * @returns {Document|null}
 */
function ownerDocumentOf(element) {
    return element?.ownerDocument
        ?? (typeof document === 'undefined' ? null : document);
}

/**
 * @param {unknown} value
 * @returns {string|null}
 */
function normalizeLabel(value) {
    if (typeof value !== 'string') {
        return null;
    }

    const label = value.trim();

    return label === '' ? null : label;
}

/**
 * Tombol submit yang punya `name` akan kehilangan nilainya saat
 * `disabled` diset. Cerminkan nilainya ke input tersembunyi supaya
 * payload POST tidak berubah -- ini syarat agar perilaku loading tidak
 * mengubah data yang diterima server.
 *
 * @param {HTMLButtonElement} button
 */
function mirrorNamedSubmitter(button) {
    const name = button.getAttribute?.('name');

    if (!name) {
        return;
    }

    const form = button.form ?? button.closest?.('form');
    const doc = ownerDocumentOf(button);

    if (!form || !doc?.createElement) {
        return;
    }

    const hidden = doc.createElement('input');

    hidden.type = 'hidden';
    hidden.name = name;
    hidden.value = button.value ?? '';
    hidden.setAttribute('data-loading-mirror', '1');

    form.appendChild(hidden);
}

/**
 * @param {HTMLFormElement|null|undefined} form
 */
function removeMirrors(form) {
    form?.querySelectorAll?.('[data-loading-mirror]').forEach((element) => {
        element.remove?.();
    });
}

/**
 * Ubah tombol menjadi keadaan sibuk: spinner + label, disabled,
 * `aria-busy`. Idempoten -- pemanggilan kedua pada tombol yang sama
 * tidak menumpuk spinner atau input cermin.
 *
 * @param {HTMLButtonElement} button
 * @param {string} [label] Default: `data-loading-label` tombol.
 * @returns {boolean} true kalau keadaan berubah.
 */
export function beginBusy(button, label) {
    if (!button || button.dataset?.busy === BUSY || button.disabled) {
        return false;
    }

    const text = normalizeLabel(label)
        ?? normalizeLabel(button.dataset?.loadingLabel);

    if (!text) {
        return false;
    }

    const doc = ownerDocumentOf(button);

    if (!doc?.createElement) {
        return false;
    }

    const spinner = doc.createElement('span');
    spinner.className = 'spinner';
    spinner.setAttribute('aria-hidden', 'true');

    const labelElement = doc.createElement('span');
    labelElement.textContent = text;

    originalMarkup.set(button, button.innerHTML ?? '');
    mirrorNamedSubmitter(button);

    button.dataset.busy = BUSY;
    button.setAttribute('aria-busy', 'true');
    button.disabled = true;

    if (typeof button.replaceChildren === 'function') {
        button.replaceChildren(spinner, labelElement);
    } else {
        button.textContent = '';
        button.appendChild(spinner);
        button.appendChild(labelElement);
    }

    return true;
}

/**
 * Kembalikan tombol ke markup aslinya.
 *
 * @param {HTMLButtonElement} button
 * @returns {boolean}
 */
export function endBusy(button) {
    if (!button || button.dataset?.busy !== BUSY) {
        return false;
    }

    const markup = originalMarkup.get(button);

    if (typeof markup === 'string') {
        button.innerHTML = markup;
    }

    originalMarkup.delete(button);

    delete button.dataset.busy;
    button.disabled = false;
    button.removeAttribute?.('aria-busy');
    removeMirrors(button.form ?? button.closest?.('form'));

    return true;
}

/**
 * Jaring pengaman untuk Back/Forward cache: dokumen yang dipulihkan
 * browser bisa membawa tombol yang masih `disabled` dari kunjungan
 * sebelumnya. Tanpa ini pengguna melihat tombol mati tanpa sebab dan
 * satu-satunya jalan keluar adalah refresh.
 *
 * @param {ParentNode|null|undefined} root
 */
export function resetBusyState(root) {
    root?.querySelectorAll?.('[data-busy="1"]').forEach((button) => {
        endBusy(button);
    });
}

/**
 * Label ditentukan berurutan: tombol submit -> form. Label di form
 * berguna untuk halaman dengan satu aksi utama, label di tombol dipakai
 * saat satu form punya beberapa aksi (mis. pratinjau impor).
 *
 * @param {HTMLButtonElement|null} submitter
 * @param {HTMLFormElement} form
 * @returns {string|null}
 */
function resolveLabel(submitter, form) {
    return normalizeLabel(submitter?.dataset?.loadingLabel)
        ?? normalizeLabel(submitter?.getAttribute?.('data-loading-label'))
        ?? normalizeLabel(form?.dataset?.loadingLabel)
        ?? null;
}

/**
 * Pasang satu listener `submit` untuk seluruh dokumen.
 *
 * @param {{ root?: EventTarget }} [options]
 * @returns {() => void} Fungsi pelepas (dipakai test).
 */
export function installSubmitGuards(options = {}) {
    const root = options.root
        ?? (typeof document === 'undefined' ? null : document);

    if (!root?.addEventListener) {
        return () => {};
    }

    const existing = installedRoots.get(root);

    if (existing) {
        return existing;
    }

    const handler = (event) => {
        const form = event.target;

        // Submit yang dibatalkan handler lain (validasi inline,
        // `data-confirm`, konfirmasi bawaan) tidak boleh meninggalkan
        // tombol nonaktif.
        if (!form || event.defaultPrevented) {
            return;
        }

        const buttons = typeof form.querySelectorAll === 'function'
            ? form.querySelectorAll('[type="submit"]')
            : [];

        // Tanpa `event.submitter`, hanya form dengan SATU tombol submit
        // yang bisa ditebak dengan aman.
        const submitter = event.submitter
            ?? (buttons.length === 1 ? buttons[0] : null);

        if (!submitter) {
            return;
        }

        const label = resolveLabel(submitter, form);

        if (label) {
            beginBusy(submitter, label);
        }
    };

    root.addEventListener('submit', handler);

    const uninstall = () => {
        root.removeEventListener?.('submit', handler);
        installedRoots.delete(root);
    };

    installedRoots.set(root, uninstall);

    return uninstall;
}
