/**
 * Entry point JavaScript aplikasi.
 *
 * Seluruh modul di bawah ditulis Vanilla JS (ES6+) — tanpa framework,
 * tanpa library pihak ketiga.
 */

import Toast from './toast';
import './theme';

window.Toast = Toast;

/**
 * Terjemahkan flash message dari server (Laravel session) menjadi toast.
 * Flash yang sudah di-escape Blade; teks tetap dipasang lewat textContent
 * di dalam Toast sehingga aman dari XSS.
 */
function renderFlashMessages() {
    const payload = document.getElementById('cbt-flash');

    if (!payload) {
        return;
    }

    let flash = {};

    try {
        flash = JSON.parse(payload.textContent || '{}');
    } catch {
        return;
    }

    Object.entries(flash).forEach(([key, message]) => {
        if (!message) {
            return;
        }

        if (key === 'success') {
            Toast.success(message);
        } else if (key === 'error') {
            Toast.danger(message);
        } else {
            Toast.info(message);
        }
    });
}

document.addEventListener('DOMContentLoaded', renderFlashMessages);
