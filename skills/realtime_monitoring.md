# Skill: Dashboard Monitoring Pengawas

**Trigger:** Gunakan saat membuat fitur pemantauan ujian secara langsung (live dashboard) untuk Guru.

## 1. Konteks
Guru perlu melihat siapa saja siswa yang sedang aktif ujian, siapa yang sudah selesai, dan siapa yang baru saja melakukan pelanggaran.

## 2. Aturan Implementasi
- **Metode MVP:** Karena ini spesifikasi MVP, hindari setup WebSockets yang rumit (seperti Laravel Reverb/Pusher) kecuali diminta. Gunakan teknik **AJAX Polling** setiap 10-15 detik dari halaman dashboard guru ke endpoint `/api/exam/{id}/monitor`.
- **Data yang Direturn:** Endpoint mengembalikan array siswa, status pengerjaan (jumlah soal terjawab vs total soal), dan jumlah pelanggaran.
- **UI Indikator:** Gunakan *badge* warna: Hijau (Sedang Aktif), Abu-abu (Offline/Terputus > 30 detik), Merah (Melakukan Pelanggaran).