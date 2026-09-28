/**
 * Toggle mode gelap — DESIGN_SYSTEM.md § dark mode ("Dark Mode Inversion").
 *
 * Tema disimpan di localStorage. Skrip yang menerapkan class `.dark` sudah
 * di-inline di <head> tiap layout supaya tidak ada flash warna putih.
 */

const STORAGE_KEY = 'theme';

function apply(theme) {
    document.documentElement.classList.toggle('dark', theme === 'dark');
    localStorage.setItem(STORAGE_KEY, theme);
}

function current() {
    return document.documentElement.classList.contains('dark') ? 'dark' : 'light';
}

function syncIcons() {
    const isDark = current() === 'dark';

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.querySelector('[data-icon="light"]')?.classList.toggle('hidden', isDark);
        button.querySelector('[data-icon="dark"]')?.classList.toggle('hidden', !isDark);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            apply(current() === 'dark' ? 'light' : 'dark');
            syncIcons();
        });
    });

    syncIcons();
});

export { apply as setTheme, current as currentTheme };
