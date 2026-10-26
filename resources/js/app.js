/**
 * Entry point JavaScript aplikasi.
 *
 * Seluruh modul di bawah ditulis Vanilla JS (ES6+) — tanpa framework,
 * tanpa library pihak ketiga.
 */

import Toast from './toast';
import './theme';
import './sidebar';
import './auth/password-toggle';
import { installRestoreReload } from './navigation';
import { installSubmitGuards, resetBusyState } from './loading';

window.Toast = Toast;

/*
 * Halaman yang dikembalikan dari back/forward cache harus request ulang
 * ke server. Tanpa ini, tombol Back/Forward bisa menampilkan data basi
 * (daftar ujian, laporan, dashboard) dan di ruang ujian malah
 * menghidupkan timer yang sudah di-`stop()` oleh `pagehide`.
 *
 * Dipasang di top-level, bukan DOMContentLoaded: listener harus sudah
 * ada sebelum `pageshow` pertama pada restore bfcache.
 */
installRestoreReload();

/*
 * Loading state untuk POST native (DESIGN_SYSTEM.md § 30).
 *
 * Dipasang di top-level supaya listener `submit` sudah ada sebelum
 * pengguna bisa menekan tombol pertama, dan supaya tidak bergantung
 * pada halaman tertentu memuat modulnya sendiri.
 */
installSubmitGuards();

/*
 * Back/Forward cache bisa mengembalikan tombol yang masih `disabled`
 * dari dokumen sebelumnya. `installRestoreReload()` di atas memang
 * memuat ulang halaman, tetapi reset ini tetap dipasang sebagai jaring
 * pengaman untuk peramban yang tidak memicu reload.
 */
window.addEventListener('pageshow', () => {
    resetBusyState(document);
});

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
        } else if (key === 'warning') {
            Toast.warning(message);
        } else {
            Toast.info(message);
        }
    });
}

document.addEventListener('DOMContentLoaded', renderFlashMessages);

/**
 * Konfirmasi aksi destruktif generik: elemen dengan `data-confirm="pesan"`
 * (tombol submit form DELETE, tautan) menampilkan dialog sebelum dijalankan.
 * Dipakai Bank Soal (hapus soal) dan Kelola Ujian (2B).
 */
document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-confirm]');

    if (!trigger) {
        return;
    }

    const message = trigger.getAttribute('data-confirm');

    if (message && !window.confirm(message)) {
        event.preventDefault();
        event.stopImmediatePropagation?.();
    }
});
