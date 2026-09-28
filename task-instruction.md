# Task Instruction untuk OpenCode

**Proyek:** Ujian Digital Aman (Computer Based Test)

Saya telah menyimpan:

- Spesifikasi lengkap proyek → `prd.md`
- Panduan Design & UI/UX → `DESIGN_SYSTEM.md` (versi lama `design.md` diarsipkan sebagai `design.legacy.md`)

## Instruksi Utama

1. **Selalu baca dan ikuti** kedua file `prd.md` dan `DESIGN_SYSTEM.md` sebelum mengerjakan apapun.
2. Ikuti panduan design di `DESIGN_SYSTEM.md` secara ketat untuk semua hal yang berhubungan dengan UI/UX, warna, layout, dan komponen (khususnya untuk Ruang Ujian Siswa yang harus fokus dan minimalis).
3. Kerjakan task secara bertahap dan rapi sesuai urutan checklist.

---

## Struktur Task Checklist

Gunakan struktur kategori berikut untuk menyusun rincian tugas di `.agents/tasklist.md`:

### 1. Project Setup & Configuration
- Instalasi Laravel 11, TailwindCSS, dan konfigurasi environment.
- Setup scaffolding autentikasi dasar.

### 2. Database & Migration
- Pembuatan tabel sesuai skema: `users`, `subjects`, `questions`, `exams`, `exam_questions`, `exam_sessions`, `student_answers`, dan `violations`.

### 3. Models & Relationships
- Definisi relasi Eloquent (One-to-Many, Many-to-Many) antar model.
- Setup mass assignment (fillable) dan cast (misal: JSON untuk `options_json`).

### 4. Backend Logic & API
- Pembuatan controller untuk manajemen Bank Soal dan Kelola Ujian.
- Implementasi logika ekstraksi dan import soal dari file Microsoft Word.
- Pembuatan endpoint API (AJAX) untuk auto-save jawaban dan kalkulasi nilai otomatis.

### 5. Security & Anti-Cheat (Middleware & Validasi)
- Proteksi route berdasarkan Role (Admin, Guru, Siswa).
- Middleware pengecekan validitas token ujian dan sisa waktu ujian di sisi server.
- Endpoint pencatatan log pelanggaran (pindah tab/keluar mode aman).

### 6. Frontend & Blade Views (Ikuti DESIGN_SYSTEM.md)
- Layout Dashboard untuk Admin dan Guru (Kelola soal, ujian, rekap nilai).
- Layout khusus "Ruang Ujian Siswa" yang bebas distraksi.
- Halaman pratinjau hasil ekstraksi soal Word.

### 7. JavaScript & Interaktivitas Ujian
- Implementasi Timer Ujian sinkronisasi server.
- Integrasi Page Visibility API (deteksi pindah tab) dan Fullscreen API (mode layar penuh).
- Pencegahan klik kanan, copy, dan paste pada area soal ujian.
- AJAX interaktif untuk tombol "Simpan Jawaban", "Ragu-ragu", dan indikator navigasi soal.

### 8. Additional Features (Export, Notifikasi, Mass Import)
- Integrasi SweetAlert/Toast untuk notifikasi keberhasilan atau peringatan pelanggaran.
- Fitur ekspor laporan nilai dan pelanggaran ke Excel/CSV.
- Fitur impor data akun siswa/guru masal.

### 9. System Automation & Enforcement
- Logika paksa kumpul (auto-submit) jika siswa mencapai batas maksimal pelanggaran atau waktu habis.
- Pembersihan format tersembunyi (sanitasi teks) saat import dari Word.

### 10. Final Polish & Bug Fixes
- Pengujian End-to-End (E2E) dari pembuatan soal hingga siswa ujian dan nilai keluar.
- Pengecekan responsivitas antarmuka.

---

## Aturan Wajib Update Tasklist (PENTING!)

Setiap kali selesai mengerjakan **satu task** atau **satu grup task**, kamu **WAJIB** melakukan langkah berikut **sebelum** melapor ke saya:

1. Update file `.agents/tasklist.md`
2. Tandai task yang selesai dengan `[x]`
3. Tambahkan emoji ✅ di depan task
4. Update progress keseluruhan proyek (contoh: `Progress: 35%`)
5. Tambahkan catatan singkat di bawah task yang selesai (file apa yang dibuat/diubah)

**Contoh format:**

```markdown
- [x] ✅ Task 2.3 - Membuat Exam Session Migration `[Mudah]` (Selesai)
  > *File yang diubah:* `database/migrations/xxxx_create_exam_sessions_table.php`