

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
