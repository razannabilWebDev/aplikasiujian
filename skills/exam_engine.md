# Skill: Core Exam Engine & Auto-Save

**Trigger:** Gunakan saat merancang ruang pengerjaan ujian siswa dan logika penyimpanan jawaban.

## 1. Konteks
Ruang ujian adalah *core* aplikasi. Harus tahan terhadap koneksi tidak stabil dan tidak boleh me-reload halaman.

## 2. Aturan Frontend (JavaScript)
- **Single Page Feel:** Navigasi antar nomor soal hanya menyembunyikan/menampilkan div soal, bukan pindah URL (hindari full reload).
- **AJAX Auto-Save:** Setiap `onchange` pada radio button opsi jawaban, tembak AJAX `POST` ke server secara asinkron (Gunakan *silent retry* jika gagal).
- **Timer Sinkron:** Countdown timer di sisi JS mengambil sisa detik dari server saat *page load*, lalu dihitung mundur secara lokal. Validasi ulang waktu setiap kali ada interaksi AJAX.

## 3. Aturan Backend
- **Endpoint Aman:** Endpoint submit jawaban `/api/exam/answer` wajib memvalidasi apakah waktu `exam_session` masih berlaku. Jika waktu habis, tolak dengan status 403.