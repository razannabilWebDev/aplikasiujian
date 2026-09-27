# Skill: CBT Domain Knowledge

**Trigger:** Gunakan saat merancang alur bisnis utama aplikasi Ujian Digital (CBT), relasi antar entitas, atau validasi logika bisnis.

## 1. Konteks Bisnis
Sistem CBT bertujuan memfasilitasi ujian online secara aman. Tidak boleh ada kehilangan data, tidak boleh ada kebocoran soal, dan waktu ujian harus sangat presisi.

## 2. Entitas Utama & Relasi
- **User:** Memiliki Role (Admin, Guru, Siswa).
- **Subject (Mata Pelajaran):** Dimiliki oleh sistem, digunakan di Question dan Exam.
- **Question (Bank Soal):** Terikat pada Subject. Berisi teks, gambar, JSON opsi, dan kunci jawaban.
- **Exam (Sesi Ujian Utama):** Dibuat oleh Guru/Admin. Memiliki token, durasi, jadwal, dan aturan acak.
- **Exam Session (Sesi Siswa):** Terbuat saat siswa memasukkan token. Menyimpan `start_time`, `end_time` (start_time + durasi), dan status (ongoing, finished).
- **Student Answer:** Relasi antara Exam Session dan Question.

## 3. Aturan Bisnis Wajib
- **Immutability Soal:** Soal yang sudah ditarik ke `Exam` dan sedang dikerjakan tidak boleh diubah/dihapus dari `Question` master.
- **Waktu Tersentralisasi:** Sisa waktu ujian selalu dihitung berdasarkan `now()` di server dikurangi `end_time` pada `Exam Session`. Jangan pernah percaya waktu lokal browser.