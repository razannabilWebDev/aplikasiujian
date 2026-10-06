/**
 * Perilaku form Kelola Pengguna — Vanilla JS, tanpa library.
 *
 * Satu hal yang dikerjakan: sembunyikan field "Kelas" saat peran yang
 * dipilih bukan Siswa. Guru & Admin tidak punya kelas, dan `users.class_name`
 * untuk mereka selalu disimpan `null` oleh `UserManagementService`.
 *
 * Tanpa JS halaman tetap berfungsi: field Kelas selalu tampil, dan server
 * tetap menolak/mengosongkan kelas untuk peran non-siswa.
 */

function initUserForm(form) {
    const roleSelect = form.querySelector('[data-user-role]');
    const classField = form.querySelector('[data-user-class]');

    if (!roleSelect || !classField) {
        return;
    }

    function sync() {
        const isSiswa = roleSelect.value === 'siswa';

        classField.classList.toggle('hidden', !isSiswa);

        // Field yang disembunyikan tetap dikirim browser kalau tidak
        // dinonaktifkan. Menonaktifkannya mencegah kelas guru ikut terkirim,
        // sekaligus membuat `required_if` server tidak pernah menyala untuk
        // peran non-siswa.
        classField.querySelectorAll('input, select').forEach((field) => {
            field.disabled = !isSiswa;
        });
    }

    roleSelect.addEventListener('change', sync);
    sync();
}

document.querySelectorAll('[data-user-form]').forEach(initUserForm);
