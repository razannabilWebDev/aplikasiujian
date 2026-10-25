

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
commit `02fe09d` -- tidak terkait perubahan ini. Verifikasi manual di Chrome (Back/Forward, submit,
logout) belum dijalankan karena Chrome/ChromeDriver tidak tersedia di lingkungan ini.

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
