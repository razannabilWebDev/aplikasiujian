/**
 * Toast notifikasi — Vanilla JS ES6, tanpa SweetAlert2 (batasan library).
 *
 * Semua teks ditulis lewat `textContent`, bukan `innerHTML`, supaya pesan
 * dari server tidak bisa menjadi vektor XSS.
 *
 * Palet warna mengikuti DESIGN_SYSTEM.md § 18: hijau = sukses, amber =
 * perhatian, merah = kritis, biru = informasional.
 */

const TONES = {
    info: {
        accent: 'border-info/30',
        bar: 'bg-info',
        title: 'text-primary',
    },
    success: {
        accent: 'border-success/30',
        bar: 'bg-success',
        title: 'text-success',
    },
    warning: {
        accent: 'border-warning/30',
        bar: 'bg-warning',
        title: 'text-warning',
    },
    danger: {
        accent: 'border-danger/30',
        bar: 'bg-danger',
        title: 'text-danger',
    },
};

const DEFAULT_DURATION = 4000;

/**
 * @param {{ type?: keyof TONES, title?: string, message?: string, duration?: number }} options
 */
function showToast(options = {}) {
    const { type = 'info', title = '', message = '', duration = DEFAULT_DURATION } = options;
    const container = document.getElementById('toast-container');

    if (!container) {
        return null;
    }

    const tone = TONES[type] ?? TONES.info;

    const toast = document.createElement('div');
    // DESIGN_SYSTEM.md § 21 — toast yang melayang di atas konten memakai
    // `shadow-md`, satu level lebih tinggi dari `shadow-sm` yang dipakai kartu.
    toast.className = [
        'pointer-events-auto flex w-full gap-3 overflow-hidden rounded-md border bg-neutral',
        'p-4 text-sm shadow-md',
        'animate-[toast-in_150ms_ease-out]',
        tone.accent,
    ].join(' ');

    const bar = document.createElement('span');
    bar.className = `w-1 shrink-0 rounded-full ${tone.bar}`;
    toast.appendChild(bar);

    const body = document.createElement('div');
    body.className = 'min-w-0 flex-1';

    if (title) {
        const heading = document.createElement('p');
        heading.className = `font-semibold ${tone.title}`;
        heading.textContent = title;
        body.appendChild(heading);
    }

    if (message) {
        const text = document.createElement('p');
        text.className = title ? 'mt-1 text-secondary' : 'text-secondary';
        text.textContent = message;
        body.appendChild(text);
    }

    toast.appendChild(body);

    const close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', 'Tutup notifikasi');
    close.className = 'shrink-0 self-start text-secondary transition-colors hover:text-primary';
    close.textContent = '×';
    close.addEventListener('click', () => dismiss(toast));
    toast.appendChild(close);

    container.appendChild(toast);

    // Auto-dismiss. Di ruang ujian siswa, notifikasi pelanggaran TIDAK boleh
    // hilang sendiri karena siswa bisa melewatkannya — pakai duration 0.
    if (duration > 0) {
        setTimeout(() => dismiss(toast), duration);
    }

    return toast;
}

function dismiss(toast) {
    if (!toast?.isConnected) {
        return;
    }

    toast.style.transition = 'opacity 150ms ease-out';
    toast.style.opacity = '0';
    setTimeout(() => toast.remove(), 150);
}

/**
 * Shorthand per tipe notifikasi.
 */
const Toast = {
    show: showToast,
    info: (message, title = 'Informasi') => showToast({ type: 'info', title, message }),
    success: (message, title = 'Berhasil') => showToast({ type: 'success', title, message }),
    warning: (message, title = 'Perhatian') => showToast({ type: 'warning', title, message }),
    danger: (message, title = 'Gagal') => showToast({ type: 'danger', title, message }),

    /**
     * Notifikasi lengket untuk pelanggaran di ruang ujian.
     */
    sticky: (type, message, title = 'Pelanggaran') => showToast({ type, title, message, duration: 0 }),
};

export default Toast;
