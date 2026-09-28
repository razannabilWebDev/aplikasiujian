/**
 * Drawer navigasi mobile — DESIGN_SYSTEM.md § 23 (Mobile / sidebar jadi
 * collapsible) dan § 24 (keyboard-accessible).
 *
 * Di layar `lg`+ sidebar adalah elemen statis biasa; di bawahnya sidebar
 * menjadi drawer yang tersembunyi ke kiri (`-translate-x-full`) dan
 * dibuka lewat tombol hamburger di desktop-baru (mobile header).
 *
 * Tombol hamburger ada di `partials/topbar.blade.php`, ditambah backdrop
 * transparan di sini. Kedua kelas transform di-toggle HANYA satu yang
 * hadir dalam satu waktu — kalau dua-duanya nempel, pemenangnya
 * bergantung pada urutan utility di CSS hasil build dan bisa salah.
 */

function createOverlay(sidebar, onClose) {
    const overlay = document.createElement('div');

    overlay.className = 'fixed inset-0 z-40 hidden bg-brand/40 lg:hidden';
    overlay.setAttribute('data-sidebar-overlay', '');
    overlay.addEventListener('click', onClose);

    document.body.appendChild(overlay);

    return overlay;
}

document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const sidebar = document.querySelector('[data-sidebar]');

    if (!toggle || !sidebar) {
        return;
    }

    const setOpen = (open) => {
        sidebar.classList.toggle('-translate-x-full', !open);
        sidebar.classList.toggle('translate-x-0', open);
        toggle.setAttribute('aria-expanded', String(open));
        overlay.classList.toggle('hidden', !open);
        document.body.classList.toggle('overflow-hidden', open);
    };

    const overlay = createOverlay(sidebar, () => setOpen(false));

    toggle.addEventListener('click', () => {
        setOpen(sidebar.classList.contains('-translate-x-full'));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !sidebar.classList.contains('-translate-x-full')) {
            setOpen(false);
        }
    });
});