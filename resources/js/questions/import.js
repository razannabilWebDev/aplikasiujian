/**
 * Import Soal dari Word (.docx) — PRD § 2C.
 * Progressive enhancement: tanpa JS, form tetap bekerja penuh (server yang
 * menangani unggah, pratinjau, dan validasi).
 */
(function () {
    'use strict';

    const form = document.querySelector('[data-import-form]');

    if (form) {
        const fileInput = form.querySelector('[data-import-file]');
        const dropZone = form.querySelector('[data-import-drop]');
        const label = form.querySelector('[data-import-label]');
        const submit = form.querySelector('[data-import-submit]');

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

        // --- Status unggah: tombol dinonaktifkan + teks diganti. ---
        if (submit && fileInput) {
            form.addEventListener('submit', () => {
                if (!fileInput.files.length) {
                    return;
                }
                submit.disabled = true;
                submit.classList.add('pointer-events-none');
                submit.innerHTML = 'Membaca dokumen…';
            });
        }
    }

    const previewForm = document.querySelector('[data-import-preview-form]');

    if (previewForm) {
        const save = previewForm.querySelector('[data-import-save]');

        if (save) {
            // Teks tombol menyesuaikan jumlah butir yang dipertahankan.
            const updateLabel = () => {
                const checked = previewForm.querySelectorAll(
                    'input[name$="[keep]"]:checked',
                ).length;
                save.innerHTML = `Simpan ${checked} Soal ke Bank Soal`;
            };

            previewForm
                .querySelectorAll('input[name$="[keep]"]')
                .forEach((checkbox) => checkbox.addEventListener('change', updateLabel));
            updateLabel();

            previewForm.addEventListener('submit', () => {
                save.disabled = true;
                save.classList.add('pointer-events-none');
            });
        }
    }
})();