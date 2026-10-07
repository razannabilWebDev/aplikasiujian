# Skill: Pengawasan Ujian (Anti-Cheat)

**Trigger:** Gunakan saat merancang fitur keamanan di antarmuka ruang ujian siswa.

## 1. Aturan Keamanan Frontend
- **Page Visibility API:** Gunakan event `visibilitychange`. Jika
  `document.hidden === true`, catat pelanggaran **senyap** (tanpa toast
  baru — Catatan Teknis № 28). `window_blur` ditunda satu macrotask dan
  dide-duplikasi terhadap `tab_switch` (lihat `guard.js`).
- **Fullscreen API (Paksa):** `resources/js/exam/fullscreen.js` menggembosi
  halaman dengan **gerbang** `<dialog>` yang hanya bisa ditutup lewat tombol
  "Masuk Layar Penuh" — `requestFullscreen()` wajib dipicu user gesture.
  Setelah pernah masuk, setiap `fullscreenchange` keluar memunculkan
  **modal paksa kembali** yang TIDAK bisa ditutup lewat Escape/backdrop.
  Peramban tanpa fullscreen API (iPhone/iOS WebView, atau
  `fullscreenEnabled === false`): lewati gerbang & modal, ujian jalan
  normal — deteksi `visibilitychange` + watermark tetap aktif.
- **Blokir Interaksi:** `contextmenu` (klik kanan), `copy`, `cut`, `paste`,
  `selectstart`, serta keyboard F12 / Ctrl+Shift+I/J/C → `preventDefault()`
  + satu toast per sesi + log (bobot 0 untuk blokir, bobot 1 untuk
  DevTools). Pengecualian `textarea` untuk seleksi/copy-paste jawaban
  uraian wajib dipertahankan.
- **Blokir Cetak / Ambil Gambar:** `PrintScreen` dan Ctrl/⌘+P ditahan di
  `guard.js` + dicatat `screenshot_attempt` (bobot 0); `beforeprint`
  (menu peramban) juga dicatat. `resources/css/app.css` mengosongkan
  `body.exam-body` di `@media print`, jadi yang tercetak halaman kosong.
  Header `Permissions-Policy: display-capture=()` (middleware
  `SendSecurityHeaders`) memblokir `getDisplayMedia()`.
- **Watermark identitas:** nama + NIS siswa berulang diagonal di seluruh
  layar ruang ujian (`.exam-watermark` di `resources/css/app.css`) — efek
  jera untuk tangkapan layar yang bocor ke luar.

## 2. Aturan Log Pelanggaran
- Endpoint: `exam.violation` (grup middleware `web`, terlindungi CSRF),
  divalidasi `LogViolationRequest` dengan `Rule::enum(ViolationType::class)`.
  `description` opsional, dibentuk client dari pengulangan kejadian.
- **SEMUA** laporan lewat satu antrean throttle GLOBAL 3000 ms
  (`guard-queue.js`) dan satu `drain()` cap 5 per flush — jangan kirim
  request per-event. Rate limiter `exam-poll` 30/menit dibagi dengan
  heartbeat 3/menit; laporan ceroboh bisa memotong heartbeat, dan
  heartbeat terpotong membuat sub-tahap 1C menutup sesi yang sedang
  dikerjakan dengan benar.
- Pelanggaran **tidak pernah** menutup sesi: auto-submit 3-strike sudah
  dihapus (Catatan Teknis № 19). `violation_count` hanya menggerakkan
  ambang tandai-merah di laporan pengawas (`exams.max_violations`, Fase 3).
- Pemicu penutupan sesi hanya dua: `deadline` habis (middleware
  `exam.active`) dan client diam lebih dari `HEARTBEAT_GRACE_SECONDS`
  (90 detik, Fase 1C).
- Siswa **tidak pernah** diberi tahu angka jatah pelanggaran
  (Catatan Teknis № 25).

## 3. Batas jujur & lapisan PC lab
- Halaman web **tidak bisa** memblokir tangkapan layar level OS
  (PrintScreen sistem, Snipping Tool, kamera HP merekam layar) — tidak
  ada API-nya. Yang bisa dilakukan dari aplikasi: cegah sejauh mungkin
  (keyboard, cetak, `getDisplayMedia`), catat jejaknya, dan pasang
  watermark identitas.
- Lapisan tambahan di level mesin (Chrome kiosk, kebijakan registry
  `DisableScreenshots`/`DeveloperToolsAvailability`, Alt+Tab, risiko
  notifikasi HP) ada di **`skills/pc_lockdown.md`** — baca file itu
  sebelum menjanjikan "screenshot diblokir" ke stakeholder.
