# Skill: Penguncian PC Lab & Batas Jujur Screenshot

**Trigger:** Gunakan saat stakeholder menuntut "screenshot harus diblokir",
saat menyiapkan ruang komputer untuk ujian, atau saat ada yang menanyakan
kenapa aplikasi "hanya" memblokir Ctrl+P tetapi PrintScreen masih jalan.

> File ini pelengkap `skills/anti_cheat.md`. Prinsipnya: aplikasi memblokir
> sejauh yang bisa dicapai dari halaman web, meng-catat sisanya, dan
> memasang watermark identitas — pemblokiran TOTAL di level mesin hanya
> mungkin dengan pengerasan di bawah, bukan di kode aplikasi.

## 1. Batas jujur (baca sebelum menjanjikan apa pun)

| Aksi siswa | Bisa diblokir web? | Lapisan |
| --- | --- | --- |
| Ctrl+P / cetak halaman | ✅ Ya | `guard.js` `preventDefault` + `@media print` kosong + policy `PrintingEnabled` |
| Ekstensi perekam / `getDisplayMedia()` | ✅ Ya | Header `Permissions-Policy: display-capture=()` (middleware `SendSecurityHeaders`) |
| Inspect Element (F12, Ctrl+Shift+I/J/C) | ⚠️ Sebagian | Diblokir di app; menu & shortcut sisa diblokir policy `DeveloperToolsAvailability` |
| PrintScreen OS, Snipping Tool, Win+Shift+S | ❌ Tidak dari web | Hanya pengerasan OS (§ 3–4) — tidak ada API peramban untuk ini (Chromium tidak menyediakannya; `screenshot_attempt` hanya catatan jejak) |
| Kamera HP merekam layar komputer/siswa | ❌ Tidak | Pengawasan fisik petugas |
| Alt+Tab / buka aplikasi lain | ❌ Tidak dari web | Guard mencatat `tab_switch`/`window_blur` (bobot 1) saat kembali |
| Keluar fullscreen | ❌ Selalu bisa (Esc = kebijakan peramban) | Modal paksa kembali `fullscreen.js` + catatan `fullscreen_exit` |

Yang dijanjikan aplikasi ke stakeholder: **mencegah sejauh mungkin,
meninggalkan jejak bila lolos, dan menandai identitas pemilik screenshot** —
bukan "screenshot mati total".

## 2. Chrome kiosk (lapisan utama untuk lab PC)

Buat pintasan Windows dengan target (sesuaikan URL):

```text
"C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk --app=http://cbt.sekolah.local --user-data-dir=%LOCALAPPDATA%\CBTKiosk
```

- `--app=` menghilangkan address bar, tab, dan menu bookmark; siswa tidak
  punya "jalan pulang" ke situs lain selama sesi.
- `--kiosk` mengunci layar penuh. Tekan Esc akan keluar dari mode kiosk
  (Chrome meminta konfirmasi) — pasangkan dengan gerbang fullscreen
  aplikasi agar siswa harus kembali lewat tombol "Kembali ke Layar Penuh".
- `--user-data-dir` terpisah: profil kiosk tidak pernah berisi login guru
  atau sesi yang sudah masuk sebelumnya.
- Keluar kiosk (petugas): `Esc` dua kali / Task Manager, atau pintasan
  khusus yang disimpan panitia — JANGAN menempelkannya di meja siswa.

## 3. Registry / Group Policy Windows (Chrome & Edge)

Lokasi kebijakan (Chrome):

```text
HKEY_LOCAL_MACHINE\SOFTWARE\Policies\Google\Chrome
```

Edge memakai `...\Policies\Microsoft\Edge` dengan nama yang sama.

| Nilai | Dampak |
| --- | --- |
| `DeveloperToolsAvailability` = `1` (DWORD) | DevTools & Inspect total mati, termasuk lewat menu |
| `TaskManagerAllowed` = `0` (DWORD) | Task Manager peramban (Shift+Esc) mati |
| `PrintingEnabled` = `0` (DWORD) | Dialog cetak tidak bisa dibuka sama sekali (lapisan di atas `@media print`) |
| `ExtensionInstallBlocklist` = `*` (SZ) | Semua ekstensi diblokir — termasuk perekam/tangkap layar |

Contoh penerapan via terminal (jalankan sebagai administrator):

```bat
reg add "HKLM\SOFTWARE\Policies\Google\Chrome" /v DeveloperToolsAvailability /t REG_DWORD /d 1 /f
reg add "HKLM\SOFTWARE\Policies\Google\Chrome" /v TaskManagerAllowed /t REG_DWORD /d 0 /f
reg add "HKLM\SOFTWARE\Policies\Google\Chrome" /v PrintingEnabled /t REG_DWORD /d 0 /f
reg add "HKLM\SOFTWARE\Policies\Google\Chrome" /v ExtensionInstallBlocklist /t REG_SZ /d "*" /f
gpupdate /force
```

**Catatan jujur `DisableScreenshots`:** kebijakan Chrome dengan nama itu
hanya berlaku di **ChromeOS/Android**, tidak di Windows — menambahkannya di
Windows tidak menghalangi PrintScreen sedikit pun. Jangan menjadikannya
janji di Windows.

## 4. Windows: Snipping Tool & Alt+Tab

- **Print Screen:** Settings → Accessibility → Keyboard → matikan "Use the
  Print Screen key to open screen capture" (Windows 11). Ini mengurangi
  kasus "tanpa sengaja menekan PrintScreen", tapi bukan pengaman — cara
  lain ke Snipping Tool tetap ada.
- **Snipping Tool:** bisa dihapus per akun
  (`Get-AppxPackage Microsoft.ScreenSketch | Remove-AppxPackage`) sebagai
  upaya terbaik; keputusan hapus/apakah ada di mesin ujian ada di panitia,
  bukan di aplikasi. Windows selalu punya cara tangkap layar lain
  (Win+Shift+S, alt+PrtScn, Snip & Sketch) — itulah kenapa watermark
  identitas (`.exam-watermark`) ada di aplikasi: screenshot yang lolos
  tetap membawa nama + NIS pemiliknya.
- **Alt+Tab / Alt+F4:** tidak ada kebijakan peramban yang mematikannya.
  Kalau lab membutuhkannya, gunakan **Assigned Access** Windows
  (Settings → Accounts → Assigned access) untuk mengunci mesin ke satu
  aplikasi — di luar cakupan aplikasi CBT.

## 5. HP (mobile): risiko yang harus disampaikan ke guru

- **Notifikasi, panggilan, dan pemberitahuan sistem** memicu
  `visibilitychange` → `tab_switch` tercatat (bobot 1). Itu memang
  diinginkan: siswa yang memunculkan aplikasi lain meninggalkan jejak.
- **Keluar aplikasi lebih dari 90 detik** (`HEARTBEAT_GRACE_SECONDS`)
  membuat sesi ditutup sebagai *client diam* (Fase 1C) — siswa
  **kehilangan sesi ujian**, bukan cuma kena catatan. Panduan operasional
  wajib: minta siswa mengaktifkan **Mode Pesawat + Jangan Ganggu** sebelum
  memasukkan token, lalu menonaktifkannya kembali setelah selesai.
- **iPhone / iOS WebView:** tidak punya Fullscreen API
  (`document.fullscreenEnabled === false`). Gerbang dan modal layar
  penuh otomatis dilewati tanpa peringatan — keputusan produk: mengizinkan
  ujian berjalan, karena siswa tidak bisa mengubah batasan perangkatnya.
  Watermark, deteksi pindah tab, dan blokir cetak tetap berjalan penuh.
- **Android Chrome — layar macet landscape setelah fullscreen:** keluar lalu
  masuk fullscreen sambil memutar perangkat bisa membuat Chrome/Android
  mempertahankan orientasi landscape (WHATWG Fullscreen #202). `fullscreen.js`
  melakukan auto-resync (`screen.orientation.unlock()`) setiap masuk/keluar
  fullscreen. Bila masih macet, tombol **"Putar ke Portrait"** muncul di header
  saat perangkat landscape; tombol ini meminta fullscreen (syarat `lock()`),
  memaksa portrait sekali, lalu melepas lock lagi. Kalau perangkat menolak,
  siswa diarahkan mengaktifkan auto-rotate dan memutar HP secara manual —
  aplikasi tidak bisa menjamin pemulihan penuh pada semua OEM.
- **Kamera HP merekam layar komputer lain:** tidak terdeteksi apa pun.
  Ini kewajiban pengawasan fisik — sesuaikan jumlah pengawas dengan
  ruangan.

## 6. Checklist verifikasi sebelum hari-H

1. [ ] Chrome kiosk berjalan di seluruh mesin ujian dan URL benar.
2. [ ] Registry § 3 sudah ditekan (`gpupdate /force` + cek DevTools F12).
3. [ ] `Permissions-Policy: display-capture=(), fullscreen=(self)` muncul
      di tab Network (bisa dites dari DevTools panitia sebelum kunci).
4. [ ] Gerbang "Masuk Layar Penuh" muncul saat masuk ruang ujian **dan
      area soal terkunci** (ter-blur, tidak bisa diklik); Esc tidak
      membuka akses soal. Setelah masuk fullscreen lalu Esc, modal paksa
      kembali muncul dan soal tetap terkunci sampai tombolnya ditekan.
5. [ ] Ctrl+P tidak membuka dialog cetak; menu Cetak → halaman kosong.
6. [ ] PrintScreen masih bisa (diharapkan!) — periksa `screenshot_attempt`
      muncul di laporan pelanggaran guru.
7. [ ] Siswa dicek HP-nya: Mode Pesawat + Jangan Ganggu.
8. [ ] Ada pengawas fisik untuk kamera/HP kedua.
