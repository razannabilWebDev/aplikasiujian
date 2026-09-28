/**
 * Perilaku form Kelola Ujian (tambah/ubah) — Vanilla JS, tanpa library.
 *
 * Menangani:
 *  1. Filter soal per mata pelajaran: baris yang bukan mapel terpilih
 *     disembunyikan lalu input-nya dinonaktifkan agar tidak ikut terkirim.
 *  2. Ringkasan "N soal terpilih · total M poin" yang dihitung live.
 *  3. Saat berpindah mapel, soal tercentang dari mapel lain di-uncheck
 *     (server menolak soal lintas mapel, jadi mencegah lebih baik daripada
 *     dibiarkan gagal di validasi).
 *
 * Tanpa JS halaman tetap berfungsi: semua soal tampil, checkbox + poin
 * terkirim apa adanya, dan server memvalidasi bentuknya.
 */

function initExamForm(form) {
    const subjectSelect = form.querySelector('[data-exam-subject]');
    const rows = [...form.querySelectorAll('[data-question-row]')];
    const countEl = form.querySelector('[data-selected-count]');
    const totalEl = form.querySelector('[data-selected-total]');

    if (!subjectSelect || rows.length === 0) {
        return;
    }

    function currentSubject() {
        return Number(subjectSelect.value) || 0;
    }

    function refreshVisibility() {
        const subjectId = currentSubject();

        rows.forEach((row) => {
            const show = Number(row.dataset.subject) === subjectId;
            row.hidden = !show;

            // Input baris tersembunyi tidak boleh ikut ter-submit maupun
            // memengaruhi ringkasan.
            row.querySelectorAll('input').forEach((input) => {
                input.disabled = !show;
            });
        });
    }

    function refreshSummary() {
        let count = 0;
        let total = 0;

        rows.forEach((row) => {
            const check = row.querySelector('[data-question-check]');
            if (!check || !check.checked || check.disabled) {
                return;
            }

            const points = row.querySelector('[data-question-points]');
            count += 1;
            total += Number(points?.value) || 0;
        });

        if (countEl) {
            countEl.textContent = String(count);
        }

        if (totalEl) {
            totalEl.textContent = String(total);
        }
    }

    function deselectOtherSubjects() {
        const subjectId = currentSubject();
        let dropped = 0;

        rows.forEach((row) => {
            const check = row.querySelector('[data-question-check]');
            if (check && Number(row.dataset.subject) !== subjectId && check.checked) {
                check.checked = false;
                dropped += 1;
            }
        });

        if (dropped > 0 && window.Toast) {
            window.Toast.warning(`${dropped} soal dari mapel lain dihapus dari pilihan.`);
        }
    }

    subjectSelect.addEventListener('change', () => {
        deselectOtherSubjects();
        refreshVisibility();
        refreshSummary();
    });

    // Satu delegasi untuk checkbox dan input poin; ringkasan cukup dihitung
    // ulang menyeluruh — jumlah barisnya kecil.
    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-question-check], [data-question-points]')) {
            refreshSummary();
        }
    });

    refreshVisibility();
    refreshSummary();
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-exam-form]').forEach(initExamForm);
});

export { initExamForm };