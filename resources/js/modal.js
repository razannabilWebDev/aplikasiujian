/**
 * Driver generik untuk komponen `<x-modal>`.
 *
 * Komponennya sudah ada sejak Fase 0 (`resources/views/components/modal.blade.php`)
 * tapi TIDAK punya handler sama sekali -- tidak ada yang pernah membukanya.
 * File ini menutup kekosongan itu, dan sengaja dibuat generik (bukan
 * khusus ruang ujian) karena pola "modal konfirmasi" ini akan dipakai lagi
 * di bank soal, kelola ujian, dan import Word.
 *
 * Atribut yang dikenali:
 *   data-modal-open="#id"    tombol pemicu
 *   data-modal-close         tombol Batal/tutup (di dalam modal)
 *   data-modal-dismiss       sama seperti `close`, untuk pemanggil yang
 *                            tidak keberatan soal atribut yang lebih netral
 *
 * Yang dikerjakan di sini, dan kenapa:
 *  - Fokus dipindahkan ke dalam modal, dikembalikan ke pemicunya saat
 *    ditutup. Tanpa ini, keyboard akan mulai mengetik ke elemen di
 *    belakang layar -- termasuk ke `textarea` jawaban yang sedang diisi.
 *  - Tab dikurung di dalam modal. Tanpa perangkap fokus, Tab dari
 *    tombol terakhir akan memunculkan kursor di belakang overlay, yang
 *    terlihat seperti bug tapi sebenarnya halaman di belakang masih
 *    bisa diketik.
 *  - Escape menutup modal. Ini perilaku yang diharapkan, dan untuk modal
 *    konfirmasi "Escape = Batal" memang benar.
 *  - Klik pada area gelap menutup; klik pada panel TIDAK. Tanpa
 *    pembeda ini, satu klik tidak sengaja untuk menyorot teks di dalam
 *    modal akan membatalkan seluruh dialog.
 */

const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

/**
 * Modal yang sedang terbuka, untuk perangkap fokus (focus trap) dan
 * supaya `overflow-hidden` di `<body>` tidak dilepas sebelum modal
 * terakhir tertutup.
 *
 * @type {Map<HTMLElement, HTMLElement|null>}
 */
const openModals = new Map();

function panelOf(element) {
    return element.querySelector('[data-modal-panel]') ?? element;
}

function focusableIn(element) {
    return [...element.querySelectorAll(FOCUSABLE)].filter(
        (node) => node.offsetParent !== null || node === document.activeElement,
    );
}

function resolve(selectorOrElement) {
    if (typeof selectorOrElement !== 'string') {
        return selectorOrElement ?? null;
    }

    return document.querySelector(selectorOrElement.startsWith('#')
        ? selectorOrElement
        : `#${selectorOrElement}`);
}

/**
 * Buka satu modal.
 *
 * @param {string|HTMLElement} selectorOrElement
 * @param {{trigger?: HTMLElement}} options
 */
export function openModal(selectorOrElement, options = {}) {
    const element = resolve(selectorOrElement);

    if (!element) {
        return null;
    }

    if (openModals.has(element)) {
        return element;
    }

    const trigger = options.trigger ?? document.activeElement;

    openModals.set(element, trigger instanceof HTMLElement ? trigger : null);

    // `hidden` dan `flex` sengaja DIPAKAI bergantian, bukan disembunyikan
    // lewat `display: none` dari JS: kelas `hidden` di blade adalah
    // utility Tailwind, jadi satu class toggle ini cukup dan tidak
    // bertabrakan dengan urutan utility lain.
    element.classList.remove('hidden');
    element.classList.add('flex');
    element.removeAttribute('aria-hidden');

    document.body.classList.add('overflow-hidden');

    const target = focusableIn(element)[0] ?? panelOf(element);

    target?.focus?.();

    return element;
}

/**
 * Tutup satu modal.
 *
 * @param {string|HTMLElement} selectorOrElement
 */
export function closeModal(selectorOrElement) {
    const element = resolve(selectorOrElement);

    if (!element || !openModals.has(element)) {
        return null;
    }

    const trigger = openModals.get(element);

    openModals.delete(element);

    element.classList.add('hidden');
    element.classList.remove('flex');
    element.setAttribute('aria-hidden', 'true');

    if (openModals.size === 0) {
        document.body.classList.remove('overflow-hidden');
    }

    // Fokus dikembalikan ke pemicu, bukan ke `document.body`: kalau
    // pemicunya adalah tombol Kumpulkan yang sekarang sudah tidak relevan,
    // browser akan mencarinya sendiri, dan yang terjadi adalah fokus
    // melompat ke elemen pertama di halaman.
    if (trigger?.isConnected) {
        trigger.focus();
    }

    return element;
}

function isOpen(element) {
    return openModals.has(element);
}

/**
 * Pasang handler global: Escape, perangkap fokus Tab, dan klik backdrop.
 *
 * Dipasang satu kali untuk seluruh dokumen, bukan per modal, supaya
 * menambah `<x-modal>` baru tidak memerlukan perubahan apa pun.
 */
function bindGlobalHandlers() {
    document.addEventListener('keydown', (event) => {
        const element = [...openModals.keys()].pop();

        if (!element) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            closeModal(element);

            return;
        }

        if (event.key !== 'Tab') {
            return;
        }

        /*
         * Perangkap fokus. Tanpa ini, Tab dari tombol terakhir akan
         * memindahkan kursor ke elemen di belakang overlay -- dan karena
         * overlay hanya menutup secara visual, siswa masih bisa mengetik
         * ke soal yang sedang dijawab di belakang modal.
         */
        const focusable = focusableIn(element);

        if (focusable.length === 0) {
            event.preventDefault();

            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        const active = document.activeElement;

        if (event.shiftKey && (active === first || !element.contains(active))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    });

    document.addEventListener('click', (event) => {
        const element = [...openModals.keys()].pop();

        if (!element) {
            return;
        }

        /*
         * Hanya klik pada area gelap backdrop yang menutup. `event.target`
         * yang sama dengan elemen modal berarti klik jatuh pada latarnya,
         * bukan pada panel di dalamnya. Tanpa pemeriksaan ini, satu klik
         * untuk menyorot teks di dalam modal akan membatalkan dialog --
         * persis kejadian yang harus dihindari di konfirmasi pengumpulan.
         */
        if (event.target === element) {
            closeModal(element);
        }
    });
}

function bindTriggers() {
    document.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const opener = target.closest('[data-modal-open]');

        if (opener) {
            const selector = opener.dataset.modalOpen;

            if (selector) {
                openModal(selector, { trigger: opener });
            }

            return;
        }

        const closer = target.closest('[data-modal-close], [data-modal-dismiss]');

        if (!closer) {
            return;
        }

        /*
         * `data-modal-close` pada tombol di DALAM modal ditutup lewat
         * `closest('[role="dialog"])` -- bukan lewat id, karena pemanggil
         * tidak perlu tahu id-nya. `data-modal-open` di luar modal (misal
         * tombol di header) ditangani cabang di atas.
         */
        const owner = closer.closest('[role="dialog"]');

        if (owner) {
            closeModal(owner);
        }
    });
}

function init() {
    if (document.documentElement.dataset.modalDriver === 'ready') {
        return;
    }

    document.documentElement.dataset.modalDriver = 'ready';

    bindTriggers();
    bindGlobalHandlers();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init, { once: true });
} else {
    init();
}

export { isOpen };
