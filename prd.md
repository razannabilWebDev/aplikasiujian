# Product Requirements Document (PRD) - Ujian Digital Aman

## 1. Ringkasan Proyek
* **Nama Proyek:** Ujian Digital Aman (Computer Based Test)
* **Tech Stack:** Laravel 13 + PHP 8.3 + MySQL + TailwindCSS + Vanilla JavaScript
* **Konsep Aplikasi:** Platform ujian online berbasis web yang aman, responsif, dan anti-curang. Sistem memiliki 3 peran utama (Admin, Guru, Siswa), mendukung pembuatan soal interaktif termasuk import dari file Word, serta dilengkapi dengan pengawasan ujian ketat menggunakan integrasi JavaScript (deteksi tab, fullscreen) untuk mencegah kecurangan.

---

## 2. Fase Pengembangan & Fitur MVP

### Fase 1: Pelaksanaan & Pengawasan Ujian
**A. Ruang Ujian Siswa**
*   **Tampilan Soal & Jawaban:** Antarmuka responsif dengan opsi penyesuaian ukuran teks (aksesibilitas).
*   **Navigasi Nomor Soal:** Berbentuk grid interaktif dengan indikator warna (Terjawab: Hijau, Belum: Putih, Ragu-ragu: Kuning).
*   **Timer Ujian Real-time:** Hitung mundur yang tersinkronisasi secara langsung dengan *server time*.
*   **Tandai Ragu-Ragu:** Fitur bagi siswa untuk menandai nomor soal jika kurang yakin dengan jawabannya.
*   **Penyimpanan Otomatis (Auto-Save):** Menyimpan jawaban siswa ke database di latar belakang menggunakan AJAX tiap kali mengubah jawaban.
*   **Selesai Ujian:** Tombol akhiri ujian dengan modal konfirmasi ganda (mencegah klik tak sengaja).

**B. Pengawasan Ujian (Anti-Cheat)**
*   **Deteksi Pindah Tab:** Memanfaatkan *Page Visibility API* untuk menampilkan peringatan langsung jika siswa membuka tab lain.
*   **Mode Layar Penuh Paksa:** Menggunakan *Fullscreen API* selama ujian. Siswa wajib menekan tombol "Masuk Layar Penuh" lewat gerbang saat ruang ujian dimuat; jika keluar dari layar penuh, sistem menampilkan modal pemblokir yang hanya bisa ditutup dengan kembali ke layar penuh. Perangkat tanpa *Fullscreen API* (mis. iPhone) menjalankan ujian tanpa gerbang — deteksi pindah tab dan watermark tetap aktif.
*   **Watermark Identitas:** Nama dan NIS siswa ditampilkan berulang secara diagonal di seluruh area ruang ujian sebagai efek jera — setiap tangkapan layar yang bocor ke luar membawa identitas pemiliknya.
*   **Blokir Cetak & Rekam Layar:** *Shortcut* PrintScreen dan Ctrl+P ditahan serta dicatat sebagai pelanggaran, isi ruang ujian dikosongkan saat halaman dicetak, dan header `Permissions-Policy` memblokir `getDisplayMedia()`. Tangkapan layar level OS tidak bisa diblokir dari web — pengerasan PC lab (kiosk, registry) terdokumentasi di `skills/pc_lockdown.md`.
*   **Blokir Akses Curang:** Menonaktifkan klik kanan (*context menu*), *copy*, *paste*, serta *shortcut keyboard* (Ctrl+C, Ctrl+V, F12).
*   **Auto-Submit Paksa:** Sistem otomatis mengumpulkan ujian jika batas maksimal pelanggaran (misal: 3x pindah tab) tercapai.

### Fase 2: Manajemen Soal & Ujian
**C. Import Soal Word**
*   **Template Word Resmi:** Tombol unduh template format `.docx` terstandarisasi untuk guru.
*   **Ekstraksi Otomatis:** Fitur unggah file yang otomatis membaca teks, pilihan ganda, dan kunci jawaban.
*   **Pratinjau Hasil:** Halaman *preview* bagi guru sebelum menyimpan data ke database.
*   **Sanitasi Karakter:** Pembersihan kode/style tersembunyi bawaan Word agar tampilan rapi di website.
*   **Grup Impor:** Setiap proses simpan dari pratinjau membungkus soal-soalnya dalam satu **grup impor** (tabel `question_batches`: mapel, pembuat, nama berkas asal). Di Bank Soal, grup ini tampil sebagai "folder import" di dalam panel mapel — nama berkas + waktu unggah + jumlah soal, dapat dilipat/buka, impor terbaru terbuka.

**D. Bank Soal**
*   **Manajemen Soal (CRUD):** Editor teks kaya (*Rich Text Editor*) untuk merombak butir soal secara manual.
*   **Media & Rumus:** Dukungan untuk menyisipkan gambar (JPG/PNG) dan *equation editor* (rumus matematika).
*   **Kategorisasi:** Fitur pencarian dan pengelompokan berdasarkan Mata Pelajaran, Kelas, atau Bab.
*   **Grup "Soal dibuat manual":** Soal yang dibuat satu-satu (bukan impor) berkumpul di grup khusus di bagian bawah panel mapel — termasuk seluruh data sebelum fitur grup impor.
*   **Hapus Grup Utuh:** Guru dapat menghapus satu grup impor sekaligus (soft-delete seluruh soalnya + baris grupnya, dalam satu transaksi). Grup yang **minimal satu soalnya terpasang di ujian tidak boleh dihapus** — melindungi rekap nilai; aksinya khusus pemilik grup (atau admin).

**E. Kelola Ujian**
*   **Pengaturan Sesi Ujian:** Form pembuatan ujian (Nama, Deskripsi, Jadwal Mulai, Batas Akhir, Durasi dalam menit).
*   **Pilih & Acak Soal:** Menarik soal dari bank soal, dilengkapi fitur *randomisasi* urutan soal dan posisi pilihan ganda (A/B/C/D) per siswa.
*   **Token Dinamis:** Generate kode PIN acak 6 karakter sebagai syarat akses masuk siswa.

### Fase 3: Penilaian & Pelaporan
**F. Hasil & Rekap Nilai**
*   **Auto-Grading:** Perhitungan nilai otomatis saat ujian berakhir (berjalan efisien di *backend*).
*   **Detail Jawaban Siswa:** Tabel riwayat pengerjaan, menampilkan jawaban benar, salah, dan kosong.
*   **Visibilitas Nilai:** Opsi bagi guru untuk langsung memperlihatkan atau menyembunyikan nilai dari dashboard siswa.
*   **Ekspor Data:** Fitur unduh rekapitulasi nilai kelas ke format Excel/CSV.

**G. Laporan Pelanggaran**
*   **Daftar Indisipliner:** Tabel yang berisi daftar siswa yang terdeteksi melanggar.
*   **Log Historis:** Pencatatan waktu (*timestamp*) spesifik dan jenis pelanggaran (misal: "08:15:02 - Tab kehilangan fokus").
*   **Visualisasi:** Dashboard analitik tingkat kecurangan per sesi ujian.

### Fase 4: Administrasi Sistem
**H. Akun & Hak Akses**
*   **Autentikasi & RBAC:** Sistem login aman dengan *Role-Based Access Control* (Admin, Guru, Siswa).
*   **Guru Pengampu Mapel:** Admin menetapkan eksplisit guru-guru pengampu suatu mata pelajaran (relasi *many-to-many* `teacher_subjects` — satu guru boleh mengampu beberapa mapel, satu mapel boleh diampu beberapa guru).
*   **Sharing Ujian Se-Mapel:** Guru dapat menyalin ujian milik guru pengampu lain pada mapel yang sama melalui **menu terpisah "Salin Ujian"** (daftar Kelola Ujian hanya memuat ujian milik guru sendiri). Tombol **Salin** membuat ujian miliknya sendiri — paket soal dirujuk bersama lewat `exam_questions` (tidak menggandakan data soal), token PIN dibuat baru, jadwal wajib diatur ulang (salinan berstatus *Selesai* sampai jadwal baru disimpan). Edit, hapus, rekap nilai, dan kunci sesi tetap eksklusif milik ujian asal.
*   **Kelola Pengguna:** Dasbor admin untuk menambah, mengedit, atau me-reset kata sandi pengguna.
*   **Ganti Kata Sandi & Pemulihan Akun:** Setiap pengguna bisa mengganti kata sandinya sendiri. Akun yang sandinya ditetapkan orang lain (hasil impor masal atau reset admin) **wajib** menggantinya sebelum halaman mana pun terbuka. Halaman "lupa kata sandi" menjelaskan jalur pemulihan resmi (wali kelas / admin) tanpa tautan email — kolom email tidak selalu terisi dan sistem tidak mengirim email.
*   **Impor Masal:** Fitur unggah ribuan data akun siswa sekaligus menggunakan file Excel/CSV.

---

## 3. Struktur Database (Skema Inti)
*   `users`: id, name, username/nis, email, password, role, timestamps
*   `teacher_subjects`: user_id, subject_id (pivot guru pengampu mapel — relasi many-to-many)
*   `subjects`: id, name, timestamps
*   `questions`: id, subject_id, text, image, options_json, correct_answer, timestamps
*   `exams`: id, title, subject_id, duration_minutes, start_time, end_time, token, random_questions, random_options, timestamps
*   `exam_questions`: id, exam_id, question_id
*   `exam_sessions`: id, exam_id, user_id, start_time, end_time, status, score, timestamps
*   `student_answers`: id, session_id, question_id, answer, is_doubtful, timestamps
*   `violations`: id, session_id, violation_type, timestamp, description

---

## 4. Arsitektur & Logika Sistem

*   **Validasi Waktu Server:** Sisa durasi ujian dikalkulasi dari *backend* (`start_time` di `exam_sessions` ditambah `duration_minutes`). Sistem *countdown* JavaScript di *frontend* harus melakukan sinkronisasi dengan server secara berkala untuk mencegah manipulasi waktu via *Inspect Element*.
*   **API & Middleware:** 
    *   Middleware khusus mengecek token ujian dan jendela waktu pengerjaan.
    *   Semua endpoint API ujian (auto-save, log pelanggaran) dilindungi CSRF dan Rate Limiting.
*   **Logika Auto-Save:** Aplikasi menggunakan *Axios/Fetch* untuk mengirimkan jawaban tiap kali ada perubahan (*on-change event*). 
*   **UI/UX:** Menggunakan *TailwindCSS* dipadukan dengan *SweetAlert2* atau komponen *Toast* bawaan untuk notifikasi aksi tanpa mengganggu fokus ujian siswa.

---

## 5. Instruksi Penyiapan Lingkungan (Deployment)

Setelah kode siap, jalankan aplikasi secara lokal dengan perintah berikut:

```bash
# 1. Install dependencies backend dan frontend
composer install
npm install && npm run build

# 2. Setup Environment
cp .env.example .env
php artisan key:generate

# 3. Konfigurasi Database di file .env, lalu jalankan Migrasi
php artisan migrate

# 4. Jalankan Seeder (Buat akun Admin default & Subject contoh)
php artisan db:seed

# 5. Link direktori storage untuk penyimpanan gambar soal
php artisan storage:link

# 6. Jalankan Local Server
php artisan serve