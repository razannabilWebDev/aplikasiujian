/**
 * Import Soal dari Word (.docx) — PRD § 2C.
 *
 * Progressive enhancement: tanpa JS, form tetap bekerja penuh (server yang
 * menangani unggah, pratinjau, dan validasi).
 *
 * Status tunggu tombol unggah TIDAK ditangani di sini: tombolnya memakai
 * `data-loading-label` dan `resources/js/loading.js` yang memasangnya
 * untuk semua form. Hanya pratinjau yang butuh label dinamis (jumlah soal
 * terpilih), jadi hanya bagian itu yang memanggil `beginBusy()` langsung.
 */

import { beginBusy } from '../loading';

(function () {
    'use strict';

    const form = document.querySelector('[data-import-form]');

    if (form) {
        const fileInput = form.querySelector('[data-import-file]');
        const dropZone = form.querySelector('[data-import-drop]');
        const label = form.querySelector('[data-import-label]');

        // --- Drag & drop: seret berkas ke area unggah. ---
        if (fileInput && dropZone) {
            const highlight = (on) => {
                if (on) {
                    dropZone.setAttribute('data-dragover', 'true');
                } else {
                    dropZone.removeAttribute('data-dragover');
                }
            };

            ['dragenter', 'dragover'].forEach((type) => {
                dropZone.addEventListener(type, (event) => {
                    event.preventDefault();
                    highlight(true);
                });
            });

            ['dragleave', 'drop'].forEach((type) => {
                dropZone.addEventListener(type, (event) => {
                    event.preventDefault();
                    highlight(false);
                });
            });

            dropZone.addEventListener('drop', (event) => {
                const files = event.dataTransfer?.files ?? [];
                if (files.length > 0) {
                    const transfer = new DataTransfer();
                    transfer.items.add(files[0]);
                    fileInput.files = transfer.files;
                    fileInput.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });

            fileInput.addEventListener('change', () => {
                if (fileInput.files.length > 0 && label) {
                    const name = fileInput.files[0].name;
                    label.textContent = name;
                }
            });
        }

        // --- Status unggah: lihat `data-loading-label` + loading.js. ---
    }

    const previewForm = document.querySelector('[data-import-preview-form]');

    if (previewForm) {
        const save = previewForm.querySelector('[data-import-save]');
        const saveLabel = previewForm.querySelector('[data-import-save-label]');

        if (save) {
            // Teks tombol menyesuaikan jumlah butir yang dipertahankan.
            // Yang diubah hanya isi span label, bukan `innerHTML` tombol:
            // mengganti seluruh isi tombol akan membuang ikon dari Blade.
            const countSelected = () => previewForm.querySelectorAll(
                'input[name$="[keep]"]:checked',
            ).length;

            const updateLabel = () => {
                if (!saveLabel) {
                    return;
                }

                saveLabel.textContent = `Simpan ${countSelected()} Soal ke Bank Soal`;
            };

            previewForm
                .querySelectorAll('input[name$="[keep]"]')
                .forEach((checkbox) => checkbox.addEventListener('change', updateLabel));
            updateLabel();

            previewForm.addEventListener('submit', () => {
                beginBusy(save, `Menyimpan ${countSelected()} soal…`);
            });
        }
    }
})();