# Skill: Pengawasan Ujian (Anti-Cheat)

**Trigger:** Gunakan saat merancang fitur keamanan di antarmuka ruang ujian siswa.

## 1. Aturan Keamanan Frontend
- **Page Visibility API:** Gunakan event `visibilitychange`. Jika `document.hidden === true`, catat pelanggaran dan tampilkan modal peringatan.
- **Fullscreen API:** Wajibkan siswa menekan tombol "Mulai Ujian" yang memicu `element.requestFullscreen()`. Jika event `fullscreenchange` mendeteksi keluar dari layar penuh, catat pelanggaran.
- **Blokir Interaksi:** Pasang event listener untuk `contextmenu` (klik kanan), `copy`, `paste`, dan tombol keyboard `F12`, `Ctrl+C`, `Ctrl+V` (e.preventDefault()).

## 2. Aturan Log Pelanggaran
- Setiap deteksi kecurangan menembak endpoint `/api/exam/violation`.
- Jika jumlah pelanggaran (diakumulasi di backend) melebihi batas (misal: 3x), ubah status ujian menjadi "force_submit" dan redirect paksa siswa ke halaman selesai.