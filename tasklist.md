

### 2026-10-25 - Gerbang layar penuh kini benar-benar MENGUNCI area soal sejak kemunculan pertama
- **Bug:** saat siswa pertama kali masuk ruang ujian, gerbang "Masuk Layar Penuh" tampil tetapi area soal TIDAK terkunci. Menekan `ESC` (atau mengklik di belakang dialog) membuat siswa bisa mengerjakan soal tanpa mode layar penuh. Blur/kunci baru bekerja setelah siswa **pernah** masuk fullscreen lalu keluar.
- **Akar masalah:** `lockExamUI()` di `fullscreen.js` hanya dipanggil pada `fullscreenchange` saat `entered === true`. Cabang `!entered` justru memanggil `unlockExamUI()`. `<dialog>` yang terbuka tidak meng-inert-kan latar, jadi tidak ada lapisan lain yang menahan klik.
- **Perbaikan (`fullscreen.js`):**
  - `lockExamUI()` dipanggil **saat gerbang dibuka** dan tetap menyala sampai fullscreen benar-benar aktif; cabang `!entered` membuka ulang gerbang + mengunci, bukan membuka kunci.
  - Dialog yang tertutup tanpa `cancel` (perilaku Esc di sebagian peramban) **segera dibuka kembali** lewat listener `close`; kunci tidak pernah lepas selama fullscreen belum aktif.
  - Saat klik "Masuk Layar Penuh", `requestFullscreen()` yang ditolak peramban TIDAK lagi memicu `unlock`/pindah halaman; gerbang dibuka lagi agar siswa bisa mencoba.
  - Kunci hanya dilepas di tiga jalur: `fullscreenchange` dengan elemen aktif, `stop()` (reload-Back/submit), dan halaman yang dimuat ulang saat fullscreen masih aktif.
  - Jaring pengaman `swapCheckTimer` untuk peramban yang tidak mengirim `fullscreenchange`.
  - Callback baru `onLockChange(bool)` (dipanggil hanya saat status berubah).
- **Perbaikan (`autosave.js`):** method baru `setLocked(bool)`. Selama terkunci, `change`/`input` radio, ragu-ragu, dan uraian DITOLAK. Ini menutup jalur yang tidak tertangani CSS: mengaktifkan `<label>` pembungkus radio lewat keyboard, tombol panah pada grup radio, dan Enter di textarea tetap memicu event pada elemennya. Ketikan uraian yang masih di-debounce saat kunci menyala TIDAK dikirim; nilainya dikembalikan ke draf lokal sehingga isi textarea tetap utuh (tidak hilang) dan terkirim lagi setelah siswa mengetik ulang atau menekan Kumpulkan.
- **Perbaikan (`room.js`):** `onLockChange` dioper ke `installFullscreenGuard`; kunci awal disinkronkan dari `body.exam-fullscreen-locked` setelah `createAutosave()` (karena gerbang muncul sebelum `autosave` ada); `stopEverything()` melepas kunci auto-save.
- **Perbaikan (`app.css`):** aturan `.exam-fullscreen-blocker` dan `body.exam-fullscreen-locked ...` dipindah KELUAR `@layer components`. Di Tailwind v4 aturan tanpa layer selalu mengalahkan aturan ber-layer, jadi `#toast-container` (`z-50`, di luar layer) bisa menutupi overlay `z-index: 9999`. Tidak ada warna/ukuran/komponen baru.
- **Tidak diubah:** backend, database, migration, route, controller, model, validasi, logika pelanggaran server, heartbeat, dan auto-grading. Masuk pertama tetap BUKAN pelanggaran.

**Berkas**

**Diubah:**
`resources/js/exam/fullscreen.js`, `resources/js/exam/autosave.js`,
`resources/js/exam/room.js`, `resources/css/app.css`,
`skills/pc_lockdown.md`, `tasklist.md`.

**Baru:**
`tests/js/fullscreen-gate.test.mjs` (9 test).

**Verifikasi**
`npm test` **47/47 hijau** (38 lama + 9 baru), `php artisan test` **535/535 hijau**
(2109 assertion), `npm run build` sukses, dan aturan overlay terbukti berada
di luar `@layer` pada CSS hasil build (kedalaman kurung 0 tepat sebelum
`.exam-fullscreen-blocker{`).
Verifikasi manual di Chrome tetap disarankan: masuk ujian lewat token, tekan
`ESC` pada gerbang, coba klik nomor soal/radio/textarea, lalu klik "Masuk
Layar Penuh".

### 2026-10-25 - Verifikasi Back di browser sungguhan (Dusk/Chrome)
- **Tujuan:** menutup item verifikasi Back yang sebelumnya masih manual/pending, tanpa mengubah kode produksi.
- **Test baru:** `tests/Browser/BackNavigationTest.php` menjalankan Chrome sungguhan lewat Dusk dan database sqlite Dusk terpisah.
- **Yang dibuktikan:**
  1. Halaman biasa (dashboard -> daftar ujian -> Back) benar-benar memuat ulang dokumen; penanda DOM dari dokumen lama tidak tersisa.
  2. Di ruang ujian, Back tidak membawa siswa keluar. Halaman di-reload, URL tetap `/exam/session/{id}#q2`, soal 2 tetap aktif, soal 1 tetap tersembunyi, dan jawaban PG yang sudah tersimpan masih terpilih.
  3. Setelah submit, Back tidak membuka kembali ruang ujian aktif; siswa berakhir di daftar ujian atau halaman kunci.
- **Catatan:** bfcache tidak bisa dipaksa portabel lewat WebDriver. Test memakai penanda DOM; kalau browser memulihkan dokumen lama tanpa reload, penanda akan tetap ada dan test gagal. Di lingkungan yang tidak memakai bfcache, penanda juga hilang karena navigasi baru -- perilaku produk tetap benar. Pemeriksaan visual manual di Chrome dan simulasi 40 siswa tetap menjadi langkah berikutnya.
- **Tidak diubah:** tidak ada perubahan pada backend, database, route, controller, model, validasi, tampilan, atau CSS.

**Berkas**

**Baru:**
`tests/Browser/BackNavigationTest.php`.

**Diverifikasi:**
`php artisan dusk` **16/16 hijau** (97 assertion; termasuk `BackNavigationTest` **3/3**,
`StudentExamFlowTest` **2/2**, `SmokeTest` **2/2**), `php artisan test` **535/535 hijau**
(2109 assertion), `npm test` **38/38 hijau**, `php -l` dan `pint --test` bersih.
Log/screenshot debug sementara sudah dihapus.

### 2026-10-25 - Hardening Tahap A: proxy HTTPS/IP, fail-fast produksi, backup, rotasi log, test Enum
- **HTTPS:** `deploy/nginx/default.conf` sekarang meneruskan `X-Forwarded-Proto` dari Caddy lewat `map $http_x_forwarded_proto` dan menetapkan `X-Forwarded-Port: 443`; tidak lagi memakai `$scheme` yang selalu `http` untuk koneksi internal Caddy->nginx. Ini mencegah `route()`/redirect dan endpoint autosave memakai `http://` (mixed content). Komentar `bootstrap/app.php` dan `deploy/README.md` dikoreksi; README menambah verifikasi `curl`.
- **IP klien:** nginx memakai `real_ip` (`X-Forwarded-For` dari Caddy) sehingga `$remote_addr`/`HTTP_X_FORWARDED_FOR` berisi IP siswa, bukan IP container Caddy. Berlaku untuk audit `exam_sessions`/`violations`, throttle login, dan access log.
- **Fail-fast produksi:** `deploy/php/entrypoint.sh` berhenti bila proses layanan (`php-fpm`/`schedule:work`) berjalan di `APP_ENV=production` dengan `APP_KEY` kosong atau `APP_DEBUG=true`. Perintah satu kali seperti `php artisan key:generate --show` tetap boleh jalan sebelum key diisi; fallback generate key hanya untuk non-produksi.
- **Backup:** script baru `deploy/backup.sh` (mysqldump di container db, gzip, uji integritas, retensi 14 hari, permission 600) + dokumentasi cron, uji restore ke database scratch, dan backup `app-storage` di `deploy/README.md`.
- **Log:** `compose.yaml` memakai anchor json-file `max-size: 10m`, `max-file: 3` untuk semua service.
- **Test:** `tests/Unit/EnumTest.php` menambahkan `visibility_exit` ke daftar berbobot 1 dan `countedValues()`; 2 kegagalan lama hilang.
- **Tidak diubah:** worker FPM/Redis/heartbeat throttle belum disentuh (Tahap B/C menunggu spek VPS), skema DB, controller, route, tampilan.

**Berkas**

**Diubah:**
`deploy/nginx/default.conf`, `bootstrap/app.php`, `deploy/php/entrypoint.sh`,
`compose.yaml`, `deploy/README.md`, `Dockerfile`, `tests/Unit/EnumTest.php`,
`.gitignore`, `.dockerignore`, `tasklist.md`.

**Baru:**
`deploy/backup.sh`.

**Verifikasi**
`php artisan test` **535/535 hijau** (2109 assertion), `npm test` **38/38 hijau**,
`npm run build` sukses, `php artisan view:cache` sukses, `php -l` bersih,
`bash -n` untuk `entrypoint.sh` + `backup.sh` bersih, `pint --test` bersih.
Guard entrypoint diuji: produksi tanpa `APP_KEY` (php-fpm & scheduler) -> exit 1,
`APP_DEBUG=true` -> exit 1, `php artisan key:generate --show` -> lolos.
`docker compose config --quiet` sukses (hanya parsing; daemon Docker sedang mati,
jadi `nginx -t` belum dijalankan). Verifikasi browser Back sudah dijalankan
terpisah lewat Dusk/Chrome (lihat entri paling atas); pemeriksaan visual manual
di Chrome tetap disarankan dan tidak terkait perubahan Tahap A ini.

### 2026-10-25 - Kembali lewat Back selalu memuat ulang halaman + ruang ujian tidak bisa ditinggalkan lewat Back
- **Reload saat kembali:** `resources/js/navigation.js` mendengarkan `pageshow` dan memanggil `location.reload()` HANYA ketika `event.persisted === true` (dokumen dipulihkan dari back/forward cache). Dipasang dari `app.js`, jadi berlaku di semua halaman (dashboard, bank soal, laporan, daftar ujian, login, ruang ujian, halaman kunci). Load biasa tidak di-reload sehingga tidak ada loop.
- **Ruang ujian:** `resources/js/exam/back-guard.js` menahan tombol Back dengan satu entry history penjaga, lalu `room.js` memuat ulang halaman. Back beruntun tetap tertahan karena penjaga dipasang ulang secara sinkron di `popstate`; entry tidak menumpuk karena `replaceState` di `bindNavigation()` sekarang mempertahankan `history.state`.
- **Reload aman:** sebelum reload, jawaban yang masih di-debounce di-flush (maks 1,5 detik) dan draf disimpan bila flush gagal; antrean pelanggaran dikuras (`guard.flushNow()`); `guard` dan `fullscreen` dimatikan lebih dulu supaya reload yang disengaja tidak tercatat sebagai `fullscreen_exit`/`tab_switch`. Setelah sesi final/terkunci (`final`), penjaga dilepas sehingga Back boleh keluar. Hash `#qN` soal yang sedang dibuka dipertahankan saat reload.
- **Dokumentasi layout:** komentar `meta http-equiv="Cache-Control"` di layout `app` dan `exam` diperbarui: meta itu bukan penjaga utama karena Chrome tetap memakai bfcache untuk respons `no-store`; penjaganya ada di `navigation.js`.
- **Tidak diubah:** Tidak ada perubahan backend, database, migration, route, controller, model, validasi, maupun tampilan/CSS.

**Berkas**

**Diubah:**
`resources/js/app.js`, `resources/js/exam/guard.js`, `resources/js/exam/room.js`,
`resources/views/components/layouts/app.blade.php`,
`resources/views/components/layouts/exam.blade.php`, `tasklist.md`.

**Baru:**
`resources/js/navigation.js`, `resources/js/exam/back-guard.js`,
`tests/js/back-guard.test.mjs`, `tests/js/navigation.test.mjs`.

**Verifikasi**
`npm test` **38 hijau** (10 test baru: 6 penjaga Back + 4 pemaksa reload), `npm run build` sukses,
`php artisan view:cache` sukses. `php artisan test` **533/535 hijau**; 2 kegagalan ada di
`Tests\Unit\EnumTest` (`visibility_exit` belum masuk daftar hardcoded di test) dan sudah ada sejak
commit `02fe09d` -- tidak terkait perubahan ini. Verifikasi browser sungguhan sudah
dijalankan lewat Dusk/Chrome (lihat entri 2026-10-25 di atas); pengecekan visual
manual di Chrome dan simulasi 40 siswa tetap disarankan.

### 2026-10-23 - Bank Soal: dikelompokkan per mapel + edit cepat di panel
- **Perubahan tampilan:** Kolom "Soal" diganti menjadi tata letak per **Mapel**. Setiap baris mapel bisa dibuka menjadi panel berisi soal-soal yang lolos filter, lengkap dengan ringkasan (jenis, kategori, poin, kelas) dan aksi Ubah/Hapus.
- **Edit cepat inline:** Tombol "Ubah" memuat form di bawah ringkasan secara **lazy** (AJAX) memakai partial yang sama dengan halaman ubah penuh. Form **rich text**, opsi jawaban, kelas, poin, dan gambar tetap berfungsi. Mapel dikunci di form cepat (pindah mapel lewat halaman ubah penuh). Bisa membuka beberapa form bersamaan.
- **Simpan:** Simpan per soal via AJAX (tanpa reload) + tombol **Simpan Semua** per mapel yang menyimpan seluruh form terbuka dan berubah satu per satu (fan-out ke endpoint yang sama, tanpa endpoint bulk). Validasi 422 ditampilkan per field.
- **Fitur lama utuh:** Filter, impor Word, tambah/hapus soal, halaman ubah penuh, soft delete, sanitasi HTML, dan penandaan kelas tetap bekerja. Tanpa JavaScript, panel tetap terbaca dan "Ubah" mengarah ke halaman ubah penuh.
- **Backend:** Pengelompokan mapel di `QuestionController@index`, route `GET questions/{question}/inline-form`, respons JSON pada `PUT questions/{question}` saat AJAX. Tidak ada perubahan skema/validasi/model/policy.
- **Komponen:** `resources/views/components/class-picker.blade.php` menerima `id` opsional agar ID input tidak duplikat di banyak form inline.
- **Build:** `@vite('resources/js/questions/index.js')` ditambahkan ke Vite; modul baru `resources/js/questions/index.js`.

**Berkas**

**Diubah:**
`app/Http/Controllers/QuestionController.php`, `routes/web.php`,
`resources/views/questions/index.blade.php`, `resources/views/questions/form.blade.php`,
`resources/views/components/class-picker.blade.php`, `resources/js/questions/form.js`,
`vite.config.js`, `tasklist.md`.

**Baru:**
`resources/views/questions/partials/isi-soal.blade.php`,
`resources/views/questions/partials/opsi-jawaban.blade.php`,
`resources/views/questions/partials/pengaturan.blade.php`,
`resources/views/questions/partials/question-summary.blade.php`,
`resources/views/questions/inline-form.blade.php`,
`resources/js/questions/index.js`,
`tests/Feature/Question/QuestionInlineEditTest.php`.

**Verifikasi**
`php artisan view:cache` sukses, `npm run build` sukses,
`php artisan test` **535 hijau / 2108 assertion** (5 test baru), tidak ada test lama yang rusak.
`vendor/bin/pint --test app/Http/Controllers/QuestionController.php tests/Feature/Question/QuestionInlineEditTest.php` bersih.
