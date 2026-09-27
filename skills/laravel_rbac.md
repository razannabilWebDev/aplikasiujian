# Skill: Role-Based Access Control (RBAC)

**Trigger:** Gunakan saat mengatur hak akses halaman, membatasi aksi user, atau membuat middleware autentikasi.

## 1. Konteks
Aplikasi memiliki 3 role: Admin, Guru, dan Siswa. Masing-masing memiliki area dan wewenang yang terisolasi.

## 2. Aturan RBAC
- **Admin:** Bisa mengakses semua fitur, termasuk manajemen Guru dan Siswa.
- **Guru:** Hanya bisa mengelola soal dan ujian milik mata pelajaran yang diampunya (jika ada pembatasan) atau soal yang dibuatnya sendiri. Bisa melihat nilai.
- **Siswa:** Akses sangat dibatasi. Hanya bisa melihat daftar ujian aktif, masuk ke ruang ujian via Token, dan melihat nilai (jika diizinkan).
- **Implementasi:** Gunakan Middleware sederhana berdasarkan kolom `role` di tabel `users` atau gunakan Gate/Policy Laravel (misal: `ExamPolicy`). Dilarang melakukan pengecekan `$user->role == 'admin'` langsung di dalam view blade secara berlebihan (gunakan `@can`).