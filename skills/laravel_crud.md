# Skill: Eloquent & CRUD Optimization

**Trigger:** Gunakan saat membuat query database, relasi model, dan operasi CRUD.

## 1. Konteks
Aplikasi digunakan oleh banyak siswa secara bersamaan. Query harus dioptimalkan untuk mencegah *database bottleneck*.

## 2. Aturan Optimasi
- **Eager Loading Wajib:** Selalu gunakan `with()` saat mengambil relasi untuk mencegah *N+1 Query Problem*. Contoh: `Exam::with('subject', 'questions')->get();`.
- **Chunk & Pagination:** Gunakan `paginate()` untuk tabel data. Gunakan `chunk()` jika memproses banyak data di backend (misal: saat export nilai).
- **Mass Assignment:** Tentukan `$fillable` di semua Model. Jangan gunakan `$guarded = []` demi keamanan.
- **Soft Deletes:** Gunakan `SoftDeletes` pada tabel utama seperti `users`, `questions`, dan `exams` agar riwayat data tidak hilang.