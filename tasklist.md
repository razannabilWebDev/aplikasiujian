

### 2026-11-15 - Grup Impor Bank Soal ("folder import" di dalam folder mapel)
- **Masalah:** Soal hasil Import Word menumpuk tanpa keterlacakan — guru tidak tahu soal mana datang dari berkas yang mana, dan salah impor 50 butir harus dihapus satu per satu.
- **Keputusan (disepakati via diskusi):** bentuk = **header grup yang bisa dilipat di dalam panel mapel** (bukan navigasi folder bertingkat yang menambah klik), soal non-impor = grup **"Soal dibuat manual"**, dan tersedia **hapus grup utuh dengan guard pemakaian**. Ketiganya dipilih lewat opsi yang direkomendasikan.
- **Migration (`question_batches` + kolom `questions.batch_id`):** tabel grup (subject_id cascade, created_by nullOnDelete, `source` default `import`, `file_name`) + FK nullable `batch_id` `nullOnDelete` + index. **Tanpa backfill data**: soal lama & soal manual (`batch_id` null) otomatis masuk grup "manual". `nullOnDelete` dipilih (bukan cascade) karena penghapusan grup HANYA terjadi setelah soal-soalnya soft-delete dulu — FK menetral `batch_id` baris trashed sebagai jaring pengaman.
- **Model & policy:** `QuestionBatch` (const `SOURCE_IMPORT`, `label()` nama berkas + fallback, `hasUsage()` pola `Subject::hasUsage()` dengan atribut `used_questions_count` dari `withCount` — fallback WAJIB query, bukan `?? 0`, scope `latestFirst`), relasi `Question::batch()` + `Question::exams()` (pivot `exam_questions`), `QuestionBatchPolicy::delete` = admin/pemilik **DAN** tidak ada satu pun soalnya yang terpasang ujian — preseden `SubjectPolicy::delete`. Policy didaftarkan eksplisit di `AppServiceProvider` (proyek ini tidak memakai auto-discovery).
- **Import (`QuestionImportController::store`):** ID soal yang tersimpan dikumpulkan dulu; batch dibuat SETELAH loop (hanya kalau ada soal) lalu satu mass-update `batch_id` — batch kosong tidak pernah tercipta saat semua butir dilewati.
- **Controller (`QuestionController`):** `index()` eager load `batch` + membangun `$batchesBySubject` per mapel (`withCount(['questions as used_questions_count' => whereHas('exams')])` — guard di header tanpa query per grup; `latestFirst`). Method baru `destroyBatch()` — authorize lalu delegasi service (preseden `SubjectController::destroy`).
- **Service (`QuestionBankService`):** `create()` diberi parameter `?int $batchId`; `deleteBatch()` = guard `hasUsage` lagi (defense in depth) + transaksi (soft-delete soal lalu hapus baris grup — mati di tengah tidak meninggalkan grup yatim). Ditolaknya lewat policy berupa 403, konsisten dengan hapus mapel terpakai.
- **Route:** `DELETE questions/batches/{batch}` (`questions.batches.destroy`) didaftarkan SEBELUM rute `{question}` (konvensi literal-dulu).
- **View (`questions/index`):** di dalam panel mapel, soal dikelompokkan per batch — header `<details>/<summary>` native (lipat/buka tanpa JS; grup teratas/impor terbaru terbuka), ikon `file-word`/`edit`, label nama berkas + waktu + jumlah soal TERFILTER di grup; grup hanya dirender bila punya soal terfilter; grup `batch_id` null = "Soal dibuat manual" di paling bawah; nomor urut soal berlanjut antar grup; kartu soal memakai partial `question-summary` yang sama (edit inline & AJAX & "Simpan Semua" tidak berubah — tombol tetap SATU per panel). Tombol hapus grup dengan `@can('delete', $batch)` + `data-confirm`; klik tombol di dalam `<summary>` dijaga handler JS (`preventDefault` + `stopPropagation` + confirm manual) supaya tidak ikut melipat grup dan tidak dobel konfirmasi. Grup tanpa tombol hapus: grup manual (bukan entitas batch).
- **Tidak berubah:** filter kata kunci/kategori/kelas, angka baris mapel (`withCount` yang dikunci tes lama tetap konsisten dengan isi panel), picker soal di form ujian, alur parse/pratinjau import, dan seluruh alur ujian siswa.
- **Dokumentasi:** `prd.md` § 2C (Grup Impor) & § 2D (grup manual + hapus grup utuh) diperbarui.

**Berkas**

**Baru:**
`database/migrations/2026_11_15_000001_create_question_batches_table.php`,
`app/Models/QuestionBatch.php`,
`app/Policies/QuestionBatchPolicy.php`,
`tests/Feature/Question/QuestionBatchTest.php` (11 tes).

**Diubah:**
`app/Models/Question.php`,
`app/Providers/AppServiceProvider.php`,
`app/Services/QuestionBankService.php`,
`app/Http/Controllers/QuestionImportController.php`,
`app/Http/Controllers/QuestionController.php`,
`routes/web.php`,
`resources/views/questions/index.blade.php`,
`resources/js/questions/index.js`,
`prd.md`, `tasklist.md`.

**Verifikasi**
`php artisan test` penuh **584/584 hijau** (2453 assertion) — baseline 573 + 11 tes baru. `vendor/bin/pint` pada 10 berkas PHP yang diubah: lolos. Migration fitur ini (dan fitur "Guru Pengampu Mapel") menunggu `php artisan migrate` saat MySQL dev aktif.

### 2026-11-15 - Bugfix Import Word: soal ber-paragraf multibaris (Shift+Enter) tidak terdeteksi sebagai soal baru
- **Masalah (laporan uji coba pengguna):** dokumen uji coba 30 butir (`Soal_Bahasa_Indonesia_30_Butir.docx`) terbaca hanya 16, dan komposisinya kacau — teks soal berikutnya menempel ke butir sebelumnya, opsi/kunci/skor soal lain menempel ke butir yang salah, dan soal PG "berubah" campur uraian.
- **Analisis (didokumentasikan agar tak diulang):** dokumen yang dilaporkan NORMAL — 30 penomoran literal "1."–"30.", opsi "A."–"D.", kunci & skor lengkap; `extractBlocks()` memproduksi 185 blok tanpa yang hilang. Akar bug di `matchQuestionStart()`: regex `'/^(\d{1,3})\s*([.)\]:]|[-–—])(\s*)(.*)$/u'` memakai `$` **tanpa flag /m** — `$` hanya cocok di akhir string dan `.` tidak melewati `\n`, sehingga paragraf soal ber-*soft line break* (Shift+Enter: "Bacalah pantun berikut!" + baris pantunnya DI DALAM paragraf yang sama — pola sangat umum dokumen soal Indonesia) GAGAL cocok dan tidak pernah dianggap soal baru. Semua soal yang "hilang" (7, 16–23, 25, 26–29) ber-kutipan multibaris; yang selamat semuanya paragraf satu-baris. Efek berantai: butir 14 menelan 36 opsi (milik soal 15–23), opsi D butir 15 menampung teks soal 26–29 utuh, kunci/skor tukar target. Tes lama & template baku tidak pernah menangkapnya karena template memakai break sebagai paragraf TERPISAH, bukan break di dalam paragraf soal.
- **Perbaikan (`WordQuestionParser::matchQuestionStart`):** deteksi awal soal hanya melihat **baris pertama** blok (potong di `\n` pertama); sisa baris tetap milik blok dan ikut diserap sebagai teks soal — `absorbBlock`/`stripPrefix` memotong prefix dari awal blok sehingga penanda "7. " tetap terbuang benar. Dua pola di dalamnya (label eksplisit "Soal 1." dan nomor polos) sama-sama dijalankan pada baris pertama; guard "1.2 bukan nomor soal" tetap utuh. Nol perubahan skema/route/logika penilaian.
- **Verifikasi langsung ke dokumen pelapor:** parser kembali membaca **30/30 butir** — soal 1–25 PG dengan opsi & kunci masing-masing (kunci soal 6 = C kembali benar, pantun soal 7 utuh), soal 26–30 uraian skor 8.
- **Tes:** `QuestionImportTest` +1 regresi (`test_parser_mengenali_soal_berparagraf_multibaris_sebagai_soal_baru`) — docx dibangun dengan paragraf ber-Shift+Enter via helper baru `['run' => [...]]` pada `docxUpload()` (PhpWord `TextRun` + `addTextBreak()`, satu-satunya cara membuat pola ini di data-provider); asersi butir multibaris tetap butir tersendiri, semua barisnya ikut, dan kunci/skor butir lain tidak terkontaminasi.

**Berkas**

**Diubah:**
`app/Services/WordQuestionParser.php`,
`tests/Feature/Question/QuestionImportTest.php`,
`tasklist.md`.

**Verifikasi**
`php artisan test` penuh **585/585 hijau** (2466 assertion) — baseline 584 + 1 tes regresi. `vendor/bin/pint` pada 2 berkas yang diubah: lolos.

### 2026-11-15 - Import Word: skor/poin per soal di template dokumen (blok `Skor:`/`Poin:` + inline)
- **Masalah:** Skor per soal sudah didukung penuh di sistem (Bank Soal `default_points` → pivot `exam_questions.points` → grading), tetapi di jalur import Word guru harus mengisi skor manual satu per satu di pratinjau (bawaan 10). Dokumen `.docx` tidak bisa membawa skor.
- **Keputusan (disepakati via diskusi):** guru dapat menuliskan skor langsung di dokumen Word dengan label **`Skor`/`Poin` saja** (varian `Skor Soal`/`Poin Soal` setara). Label **`Nilai` sengaja ditolak** — kata itu terlalu sering muncul di kalimat biasa. Skor inline di dalam blok soal ikut didukung. Prioritas mengikuti kunci jawaban: **inline > global bernomor > global urut**; skor inline tidak menggeser daftar urut.
- **Parser (`WordQuestionParser`):** alur `parse()` kini memetik baris skor PALING AWAL (`collectGlobalScores()`, sebelum `collectGlobalAnswerKeys()`) karena isi blok skor (`1. 10`) memakai pola nomor yang sama dengan awal soal — tanpa itu baris itu menjadi soal hantu. Bentuk diterima: inline `Skor: 25` (menempel soal berjalan bila masih ada soal berikutnya; di akhir dokumen = global), daftar bernomor `Skor: 1. 10, 2. 5` (→ nomor soal ASLI, aman nomor tidak berurutan), daftar urut `Skor: 10, 5` (→ soal yang belum punya skor), dan blok `SKOR`/`Poin Soal` berisi `1. 10`. `parseScorePayload()` meniru `parseAnswerKeyPayload()`: pasangan nomor–skor menuntut sisa teks tanpa huruf DAN tanpa angka (menolak "Skor: soal 1-10 mudah" dan "10 5 25" yang ambigu); daftar urut sengaja tidak menerima pemisah spasi. Setiap skor wajib **1–100** (selaras validasi `points` import/ujian); SATU entri tidak sah membuat seluruh baris diperlakukan teks biasa — tidak diambil sebagian, agar daftar urut tidak bergeser diam-diam. Output `parse()` bertambah `points: ?int`; segmentasi menandai `points` per butir, dan baris berlabel skor yang gagal diparse tetap teks **soal** (bukan lanjutan opsi terakhir).
- **Template & UI:** `buildTemplate()` menambah butir panduan skor, contoh skor inline `Skor: 25` pada soal uraian 3 & 4, dan daftar bernomor `Skor: 1. 10, 2. 10, 5. 10, 6. 10` (template tetap round-trip valid). Pratinjau import: field "Poin" di-seed dari skor dokumen (`$row['points'] ?? 10`, sebelumnya hardcoded 10) dan tetap bisa diedit guru. Kartu panduan halaman unggah menambah butir "Skor per soal (opsional)".
- **Backend simpan tidak diubah:** `ImportStoreRequest` (`questions.*.points` min:1 max:100 → `default_points`), controller, DB, route, dan logika grading semuanya sudah ada — nol perubahan skema/route/logika bisnis.
- **Dokumentasi:** `skills/docx_question_import.md` — aturan skor (label, bentuk, 1–100, batasan spasi, prioritas, catatan pemetaan paling awal).
- **Tes:** `tests/Feature/Question/QuestionImportTest.php` +7: skor bernomor ke nomor asli (non-sekuensial), daftar urut + label `Poin`, blok `SKOR` & skor inline (isi blok tidak menjadi soal hantu), inline menang atas global bernomor, skor tidak sah → baris jadi teks soal (tidak diambil sebagian), kalimat berlabel skor ("Skor maksimal ujian ini adalah 100.") tetap teks, dan pratinjau mengisi Poin dari skor dokumen (25 vs bawaan 10). Tes round-trip template baku diperluas dengan asersi poin per butir.

**Berkas**

**Diubah:**
`app/Services/WordQuestionParser.php`,
`resources/views/questions/import-preview.blade.php`,
`resources/views/questions/import.blade.php`,
`skills/docx_question_import.md`,
`tests/Feature/Question/QuestionImportTest.php`,
`tasklist.md`.

**Verifikasi**
`php artisan test` penuh **571/571 hijau** (2359 assertion) — baseline 564 + 7 tes baru. `vendor/bin/pint` pada 3 berkas PHP yang diubah: lolos.

### 2026-11-15 - Menu "Salin Ujian" dipisah dari daftar Kelola Ujian
- **Masalah (revisi atas fitur 2026-11-14):** Ujian milik guru se-mapel bercampur dengan ujian milik sendiri di satu daftar Kelola Ujian. Guru meminta pemisahan: ujian buatan guru lain harus masuk **menu khusus yang berbeda** dari menu ujian yang dia buat sendiri.
- **Keputusan (disepakati via diskusi):** label menu baru **"Salin Ujian"** (ikon `copy` yang sudah ada — tidak ada ikon baru), ditempatkan di blok MANAJEMEN sidebar, khusus guru.
- **Controller (`ExamController`):** `index()` kembali scope `created_by` saja (ujian rekan tidak lagi ikut; eager load `creator` dihapus karena tidak dipakai). Method baru `shared()` — query `whereIn('subject_id', mapel diampu)` + `where('created_by', '!=', user)` TANPA guard `when`: guard membuat query tanpa batas saat daftar pengampu kosong (guru akan melihat ujian SELURUH guru — kebocoran); `whereIn` daftar kosong = `where 0 = 1` = nol baris, tepat pesannya. Filter status & kelas dipakai ulang dari helper yang ada.
- **Route:** `GET exams/shared` (`exams.shared`) didaftarkan SEBELUM rute `{exam}` (konvensi literal-sebelum-parameter di codebase ini) dengan middleware `role:guru` — admin 403 (dia sudah melihat semuanya di Kelola), siswa 403. `POST exams/{exam}/duplicate` tetap di tempatnya.
- **View:** `exams/index` — badge "dari: Nama Guru" & tombol Salin dihapus, penghitung kembali "… yang Anda buat". View baru `exams/shared.blade.php` — tabel ujian rekan (kolom: Ujian + "dari: Nama", Jadwal, Durasi, Soal, Kelas, Status, Aksi Salin). Kolom Token SENGAJA tidak ada: token rekan bukan urusan penyalin, salinan selalu ber-token baru. Empty state menjelaskan daftar terisi setelah Admin menetapkan pengampu. Policy `duplicate` tetap diverifikasi per tombol.
- **Sidebar:** entri "Salin Ujian" dalam `@role('guru')`. Active state dihitung berpasangan sesuai lesson yang terdokumentasi di file itu: `Kelola Ujian` menyala di `exams.*` **kecuali** `exams.shared`, entri baru hanya di `exams.shared` — mencegah dua menu menyala bersamaan.
- **Tidak berubah:** `ExamPolicy::duplicate`, `ExamManagementService::duplicate`, alur salin (token baru, jadwal netral, pivot soal dirujuk bersama, class tags ikut), kunci `view`/`update`/`delete`/`manageLock`, dan seluruh alur ujian siswa.
- **Dokumentasi:** `prd.md` § Fase 4.H diperbarui — sharing lewat menu terpisah "Salin Ujian", daftar Kelola hanya ujian sendiri.
- **Tes:** `ExamSharingTest` 10 → 12: visibilitas dipindah ke `exams.shared` (guru se-mapel melihat + tombol salin; pemilik TIDAK melihat ujian sendiri di sana; guru non-se-mapel & tanpa penetapan kosong di kedua halaman), plus 2 tes baru admin & siswa 403 di `exams.shared`. Catatan: jumlah tes tereksekusi naik 564 → 573 antar hari karena kasus data-provider yang mengembang mengikuti tanggal — `--list-tests` menegaskan ~574; tidak ada tes yang hilang.

**Berkas**

**Baru:**
`resources/views/exams/shared.blade.php`.

**Diubah:**
`app/Http/Controllers/ExamController.php`, `routes/web.php`,
`resources/views/exams/index.blade.php`, `resources/views/partials/sidebar.blade.php`,
`prd.md`, `tests/Feature/Exam/ExamSharingTest.php`, `tasklist.md`.

**Verifikasi**
`php artisan test` penuh **573/573 hijau** (2367 assertion). `vendor/bin/pint` pada 3 berkas PHP yang diubah: lolos. Migration `teacher_subjects` dari fitur sebelumnya masih menunggu `php artisan migrate` saat MySQL dev aktif.

### 2026-11-14 - Sharing ujian antar guru se-mapel (Guru Pengampu Mapel)
- **Masalah:** Skenario beberapa guru mengampu mapel yang sama — ujian buatan guru A tidak bisa dipakai guru B tanpa mengimpor soal lagi. RBAC lama berbasis kepemilikan `created_by` murni; komentar `QuestionPolicy` bahkan mencatat keputusan lama "tanpa pivot `teacher_subjects`".
- **Keputusan (disepakati via diskusi):** (1) bentuk sharing = **SALIN ujian**, bukan pakai-bersama satu ujian — laporan nilai, kunci sesi, dan penghapusan tetap eksklusif milik ujian asal; (2) pengampu mapel ditetapkan **Admin secara eksplisit** lewat pivot baru; (3) Bank Soal tetap milik sendiri — soal rekan hanya **bisa dipakai** di picker form ujian, tidak tampil/diubah di halaman Bank Soal. `ExamPolicy::view` sengaja TIDAK dilonggarkan supaya `ReportController` (rekap nilai & pelanggaran) tidak ikut terbuka; salin bekerja lewat ability baru `duplicate` yang membaca data internal di service.
- **DB:** migration baru `teacher_subjects` (pivot many-to-many `user_id`×`subject_id`, `unique` gabungan, cascadeOnDelete dua arah, index `subject_id`). Tidak ada perubahan skema tabel lama — soal dirujuk bersama lewat `exam_questions` yang sudah ada.
- **Model:** `User::subjects()` + `User::teachesSubject()`; `Subject::teachers()`. Relasi hanya sumber "guru se-mapel", bukan hak kelola.
- **Otorisasi:** `ExamPolicy::duplicate()` — admin, pemilik, atau guru se-mapel; daftar ID mapel diampu di-memo `once()` per request supaya `@can('duplicate')` per baris daftar ujian tetap satu query pivot. `update`/`delete`/`view`/`manageLock` tidak berubah.
- **Service:** `ExamManagementService::duplicate()` — salin metadata + pivot soal utuh (position + points) + class tags (kosong = "semua kelas", jadi wajib ikut disalin, bukan dikosongkan); token baru via `generateUniqueToken()` (kolom `unique`); `created_by` = penyalin; **jadwal dinetralkan ke masa lampau** sehingga status efektif "Selesai" — salinan mustahil dimasuki siswa sebelum guru menyimpan jadwal baru (status ujian diturunkan dari jadwal, bukan kolom; tidak ada case Draft di enum — keputusan `ExamStatus`).
- **Controller:** `ExamController::duplicate()` (guard ujian tanpa soal → redirect warning); `index()` memuat ujian se-mapel (`creator:id,name` di-eager-load untuk badge "dari: …"); `form()` memperluas picker soal ke guru se-mapel. Pivot kosong = perilaku lama persis (hanya milik sendiri).
- **Validasi:** `Store/UpdateSubjectRequest` menerima `teacher_ids` (array, ≤50, `exists users`) + `after()` menolak ID bukan guru/nonaktif; `SubjectService::syncTeachers()` menyaring LAGI (defense in depth) dan `sync` pivot — `null` (field tak dikirim) tidak menyentuh pivot. Ujian baru memakai soal rekan lolos validasi `StoreExamRequest` yang sudah ada (soal satu mapel dengan ujian).
- **UI:** daftar ujian: badge "dari: Nama Guru" + tombol ikon `copy` "Salin" (hanya ujian rekan, `data-confirm` generik); picker soal: caption "dari: Nama" untuk soal rekan; Manajemen Mapel: kartu "Guru Pengampu" (checkbox bergaya `class-picker` § 17, hanya mode ubah — mapel baru belum punya id pivot) + kolom "Pengampu" di daftar (angka via `withCount`, nol query tambahan). Ikon `copy` baru digambar inline gaya stroke 1.7 yang sama (§ 22, nol library).
- **Dokumentasi:** `prd.md` § Fase 4.H diperbarui: Guru Pengampu Mapel + Sharing Ujian Se-Mapel, dan skema `teacher_subjects` ditambah ke daftar tabel.
- **Tes:** `tests/Feature/Exam/ExamSharingTest.php` (10 tes: visibilitas daftar se-mapel & non-se-mapel & pivot kosong, alur salin lengkap [token baru, jadwal netral, pivot utuh, soal tidak digandakan, class tags ikut], salinan dijadwalkan ulang jadi milik penuh, 403 non-se-mapel, guard tanpa soal, rekap `view`/`update`/`delete` tetap terkunci, picker + pemakaian soal rekan) dan `tests/Feature/Subject/SubjectTeacherAssignmentTest.php` (6 tes: assign/release/many-to-many/field tak dikirim tidak melepas, form edit, ID siswa & guru nonaktif ditolak, pivot anti-duplikat, jumlah pengampu di daftar).

**Berkas**

**Baru:**
`database/migrations/2026_11_14_000001_create_teacher_subjects_table.php`,
`tests/Feature/Exam/ExamSharingTest.php`,
`tests/Feature/Subject/SubjectTeacherAssignmentTest.php`.

**Diubah:**
`prd.md`, `app/Models/User.php`, `app/Models/Subject.php`,
`app/Policies/ExamPolicy.php`, `app/Services/ExamManagementService.php`,
`app/Services/SubjectService.php`, `app/Http/Controllers/ExamController.php`,
`app/Http/Controllers/SubjectController.php`,
`app/Http/Requests/Subject/StoreSubjectRequest.php`,
`app/Http/Requests/Subject/UpdateSubjectRequest.php`, `routes/web.php`,
`resources/views/components/icon.blade.php`,
`resources/views/exams/index.blade.php`, `resources/views/exams/form.blade.php`,
`resources/views/subjects/index.blade.php`, `resources/views/subjects/form.blade.php`,
`tasklist.md`.

**Verifikasi**
`php artisan test` penuh **564/564 hijau** (2328 assertion) — baseline 548 + 16 tes baru. `vendor/bin/pint` pada 12 berkas PHP yang diubah: lolos. `php artisan migrate` menunggu MySQL dev yang sedang tidak menyala (service tidak terpasang saat sesi ini) — jalankan `php artisan migrate` saat DB aktif; tes otomatis memakai SQLite in-memory jadi tidak terpengaruh.

### 2026-10-26 - Ikon tab browser (favicon) dari mark EduLock
- **Masalah:** `public/favicon.ico` berukuran 0 byte dan tidak ada `<link rel="icon">` di layout mana pun, sehingga tab browser menampilkan ikon default (bukan logo).
- **Aset (dibuat sekali, bukan runtime):** mark `public/images/EduLock-without-text.svg` dirender 1024x1024 via Chrome headless (latar transparan), lalu di-crop ke kotak konten + padding 6% dan di-resample dengan GD menjadi `favicon-16.png`, `favicon-32.png`, `apple-touch-icon.png` (180x180, latar **putih** karena iOS merender transparan sebagai hitam), serta `public/favicon.ico` berisi PNG 16/32/48 (mengganti file 0 byte). Tidak ada library baru; GD sudah jadi requirement composer.
- **Markup:** partial baru `resources/views/partials/head-icons.blade.php` memuat `<link rel="icon">` 32px & 16px, `favicon.ico` (`sizes="any"`), dan `apple-touch-icon` 180px. Di-`@include` sekali di `<head>` ketiga layout (`components/layouts/app`, `exam`, `guest`) supaya tidak ada markup terduplikasi.
- **Dokumentasi:** `DESIGN_SYSTEM.md` § 2.1 mendapat subbagian **Logo & Favicon** — satu sumber mark, daftar berkas ikon, alasan latar putih pada apple-touch, dan aturan "regenerate semua ukuran dari SVG, jangan menggambar favicon terpisah".
- **Tes:** `tests/Feature/FaviconTest.php` memeriksa link ikon pada halaman masuk (guest), dasbor (app), dan layout ruang ujian (exam via `Blade::render`), plus validitas aset: `favicon.ico` bukan 0 byte dan ber-signature ICO dengan 3 entri, ketiga PNG valid dan berukuran tepat.
- **Tidak diubah:** DB, migration, model, controller, route, validasi, dan logika bisnis. Tidak ada manifest PWA (sesuai keputusan: favicon + apple-touch saja).

**Berkas**

**Baru:**
`public/favicon.ico`,
`public/images/favicon-16.png`,
`public/images/favicon-32.png`,
`public/images/apple-touch-icon.png`,
`resources/views/partials/head-icons.blade.php`,
`tests/Feature/FaviconTest.php`.

**Diubah:**
`resources/views/components/layouts/app.blade.php`,
`resources/views/components/layouts/exam.blade.php`,
`resources/views/components/layouts/guest.blade.php`,
`DESIGN_SYSTEM.md`, `tasklist.md`.

**Verifikasi**
`php artisan test --filter=FaviconTest` **4/4 hijau** (36 assertion). `php artisan test` penuh **548/548 hijau** (2244 assertion) — baseline 544 + 4 tes favicon. `vendor/bin/pint --test tests/Feature/FaviconTest.php`: lolos.

**Catatan operasional:** favicon di-cache agresif oleh browser. Setelah deploy, buka tab baru atau hard refresh (Ctrl+F5) untuk melihat ikon; file lama 0 byte bisa tersimpan di cache sampai cache dibersihkan.

### 2026-10-26 - Import Word: dukungan daftar otomatis Word (Numbering) + contoh opsi berdaftar di template
- **Masalah:** nomor/huruf daftar otomatis Word tidak pernah masuk teks paragraf — hanya tersimpan sebagai `w:numPr`. PhpWord membacanya sebagai `ListItemRun`/`ListItem`; parser lama meratakan elemen itu sebagai paragraf biasa sehingga metadata daftar hilang dan opsi seperti "Jakarta" (tanpa `A.`) tidak terdeteksi.
- **Ekstraksi (`walkContainer()`, `listMetadata()`):** `ListItem` (teks dari `getTextObject()`) dan `ListItemRun` menjadi blok dengan metadata `list` = `style` (`getStyle()->getNumStyle()`, identitas instance daftar), `depth` (`getDepth()`), `format` dan `start` (level dari registry `Style`). `getNumId()` tidak dipakai karena tidak stabil. Blok non-daftar tetap `list => null`.
- **Klasifikasi (`classifyListBlock()`, `countListRun()`):** format `upperLetter`/`lowerLetter` → opsi (label berurutan A–E per soal, reset tiap soal baru, bukan mengikuti counter Word yang terus berjalan); format `decimal…` → nomor soal; `bullet`/format lain → teks biasa. Opsi bernomor memakai heuristik ketat: daftar baru, soal aktif **belum punya opsi maupun kunci**, panjang 2–5 butir berurutan, dan teks ≤ 300 karakter. (Aturan diperketat dari rencana awal "<5 opsi" menjadi "belum punya opsi" agar opsi manual A–D tidak bercampur dengan daftar angka.)
- **Penomoran (`nextListNumber()`):** counter per `style|depth` dengan reset level dalam; daftar baru yang muncul saat soal sudah ada dilanjutkan dari nomor soal terakhir (mengantisipasi `numId` baru saat guru memulai daftar ulang, karena `w:lvlOverride/startOverride` tidak dibaca PhpWord).
- **Kunci:** `blockStartsQuestion()` membuat butir daftar angka juga dihitung "awal soal" saat memetik kunci global, sehingga `Kunci Jawaban: B` di antara soal berdaftar tetap diperlakukan sebagai kunci inline.
- **Template (`buildTemplate()`):** tambah contoh soal ke-6 dengan opsi memakai daftar huruf otomatis Word (`Style::addNumberingStyle()` + `addListItem()`), kunci global diperbarui menjadi `Kunci Jawaban: 1. B, 2. C, 5. C, 6. D`, dan instruksi template menyebut dukungan daftar otomatis.
- **Halaman import & pesan:** kartu panduan menambah butir "Daftar otomatis Word (Format > Numbering)" (penomoran butir sesudahnya digeser); pesan "tidak ada soal terdeteksi" menyebut daftar otomatis.
- **Dokumentasi:** `skills/docx_question_import.md` memuat aturan daftar otomatis, heuristik opsi bernomor, serta batasan (`startOverride`, penomoran via paragraph style, daftar di dalam sel tabel).
- **Tidak diubah:** DB, migration, model, route, validasi, alur simpan, dan `import-preview.blade.php`. Batas opsi A–E tetap.

**Berkas**

**Diubah:**
`app/Services/WordQuestionParser.php`,
`app/Http/Controllers/QuestionImportController.php`,
`resources/views/questions/import.blade.php`,
`tests/Feature/Question/QuestionImportTest.php`,
`skills/docx_question_import.md`, `tasklist.md`.

**Verifikasi**
`php artisan test` **544/544 hijau** (2208 assertion) — termasuk 5 tes baru: soal+opsi daftar otomatis (label opsi reset per soal, kunci bernomor cocok), daftar bertingkat `1.` → `a.`, heuristik opsi bernomor, daftar angka 6 butir tidak dianggap opsi, dan bullet tetap teks. Round-trip template kini 6 soal (soal ke-6 opsinya daftar huruf otomatis, kunci D). `vendor/bin/pint --test` pada berkas PHP yang diubah: lolos.

### 2026-10-26 - Import Word lebih fleksibel (toleransi inti) + contoh soal tabel di template
- **Ruang lingkup yang disepakati:** hanya toleransi inti di lapisan parser. Opsi tetap A–E, tipe tetap PG/Uraian, batas 100 soal/5 MB. Tidak ada perubahan DB, migration, model, route, atau aturan validasi simpan; UI pratinjau tidak diubah.
- **Penomoran soal (`WordQuestionParser::matchQuestionStart()`):** menerima `1.`, `1)`, `1.Teks`, `1)Teks`, `1 - Teks`, `Soal 1.`, `Nomor 1)`, `No. 1`, `Q1.`, penanda nomor di baris sendiri (teks menyusul), dan nomor tidak berurutan. Desimal `3.14`/`1.2` tidak dianggap soal.
- **Opsi (`matchOptionStart()`):** `A.`, `A)`, `(A)`, `A:`, `A -`, `a.`/`a)` (dinormalkan ke huruf besar — sekaligus memperbaiki kunci huruf kecil yang dulu tidak ketemu), `A.Teks` tanpa spasi, bullet `• A.`, dan sel tabel `A   Teks`.
- **Kunci (`collectGlobalAnswerKeys()`, `parseAnswerKeyPayload()`, `matchInlineAnswerKey()`):** inline `Kunci Jawaban: B`, `Kunci: b`, `Jawaban: (B)`, `Jawaban Benar: B`, `Answer: B`, `Kunci Jawaban: B. 96`; penanda di baris opsi `(kunci)` / `*` / `✓` (penanda dibuang dari teks opsi); global urut `B, C, D`; global bernomor `1. B, 2. C` / `1-B; 2-C` / blok `KUNCI JAWABAN` berisi `1. B` — dipetakan ke **nomor soal asli**, bukan urutan. Kunci bernomor/inline tidak menggeser daftar kunci urut. Kunci berlabel tunggal di akhir dokumen tetap diperlakukan sebagai daftar global agar dokumen lama tidak berubah hasilnya.
- **Ketahanan:** NBSP (`\u{00A0}`/`\u{202F}`) disamakan dengan spasi biasa; prefix penanda tetap terpotong meski blok punya spasi awal; baris daftar kunci tidak salah dihitung sebagai awal soal. Tidak ada penghapusan baris tabel secara umum — isi tabel tetap menjadi bagian teks soal.
- **Template (`buildTemplate()`):** instruksi diubah menjadi "template hanya contoh, variasi berikut juga diterima"; ditambah **soal ke-5 bertabel** (tabel data No/Barang/Harga + opsi berbentuk tabel 2 kolom huruf|teks, kunci C) dan baris kunci global bernomor `Kunci Jawaban: 1. B, 2. C, 5. C`.
- **Halaman import (`questions/import.blade.php`):** subtitle, caption drop-zone, dan kartu panduan menjadi "Format yang Dikenali (Fleksibel)" — memakai komponen `x-card`/`code`/`x-badge` yang sudah ada, tanpa warna/layout baru. Pesan "tidak ada soal terdeteksi" di controller menyebut contoh nomor/opsi yang diterima.
- **Dokumentasi:** `skills/docx_question_import.md` memuat daftar format fleksibel, batas keras, dan titik rawan (jangan ubah DB/validasi; jangan hapus baris tabel).

**Berkas**

**Diubah:**
`app/Services/WordQuestionParser.php`,
`app/Http/Controllers/QuestionImportController.php`,
`resources/views/questions/import.blade.php`,
`tests/Feature/Question/QuestionImportTest.php`,
`skills/docx_question_import.md`, `tasklist.md`.

**Verifikasi**
`php artisan test` **539/539 hijau** (2170 assertion), termasuk round-trip template 5 soal (Q5 tabel, opsi tabel, kunci C), variasi penomoran/opsi, kunci inline + penanda opsi, kunci global bernomor dengan nomor tidak berurutan, dan blok/daftar `KUNCI JAWABAN`. Regresi sanitasi XSS, gambar, XML rusak, dan alur simpan penuh tetap hijau.

### 2026-10-26 - Umpan balik loading fungsional (Tier 1 + Tier 2), bukan animasi dekoratif
- **Ruang lingkup yang disepakati:** hanya umpan balik fungsional ("klik saya diproses?"). Tidak ada skeleton, progress bar global, animasi transisi halaman, splash overlay, atau angka berhitung naik — sesuai aturan UI fokus tanpa distraksi.
- **Dokumen dulu (`DESIGN_SYSTEM.md`):** bagian baru **§ 30 Loading & Feedback** (pola yang diizinkan: tombol sibuk, placeholder tunggu inline, status simpan senyap; spesifikasi spinner 16px/12px, aturan larangan, `aria-busy`/`role=status` + throttle pengumuman, dan `prefers-reduced-motion`). § 30 lama "Important Source Notes" digeser menjadi **§ 31**.
- **Komponen (`app.css`):** `.spinner`, `.spinner-sm`, `.inline-loading`, `.is-loading`, `@keyframes edu-spin`, dan blok `prefers-reduced-motion` (spinner jadi cincin statis). Ditulis sebagai komponen, bukan utility yang dipasang dari JS, supaya tidak ter-purge saat build.
- **Modul baru (`loading.js`):** `installSubmitGuards()` satu listener `submit` di `document` untuk semua form ber-`data-loading-label`; `beginBusy()`/`endBusy()` menyimpan markup asli tombol sehingga ikon kembali utuh; `resetBusyState()` untuk Back/Forward cache. Tombol ber-`name` dicerminkan ke input tersembunyi sebelum `disabled` supaya payload POST tidak berubah. Submit yang dibatalkan handler lain (`event.defaultPrevented`, `data-confirm`, validasi inline) tidak menyentuh tombol.
- **Tier 1 — form POST native:** label sibuk di login, masuk token (index + locked), ganti kata sandi (akun & admin), form pengguna/mapel/ujian/soal, buat token & "Tolak & Nilai Sekarang" serta "Simpan Nilai" di laporan sesi, impor pengguna (unggah + pratinjau), impor soal (unggah + pratinjau). Unggah impor memakai spinner indeterminate + label jujur (POST biasa tidak bisa melaporkan progres unggahan nyata). Tombol pratinjau impor memakai label dinamis jumlah baris/soal.
- **Tier 1 — cegah klik ganda:** tombol submit dinonaktifkan selama navigasi, dengan jaring pengaman `pageshow` agar tombol tidak tertinggal mati.
- **Tier 2 — ruang ujian:** status simpan senyap di baris progres (`Tersimpan otomatis` → `Menyimpan…` → `Tersimpan`, `Gagal menyimpan — dicoba ulang otomatis`). Logika murni di `save-status.js`; "Tersimpan" hanya muncul dari konfirmasi server, bukan dari niat menyimpan di browser. `aria-live` dipisah dan di-throttle 3 detik supaya ketikan uraian (request tiap 500 ms) tidak menenggelamkan soal. Balasan basi tetap melepas indikator "Menyimpan…" agar status tidak menggantung.
- **Tier 2 — placeholder inline:** saat form soal dibuka lewat `fetch()`, area form memesan ruang dan menampilkan spinner + "Memuat form…"; tautan "Ubah" diberi `aria-busy` + `.is-loading`. Jika gagal, placeholder dibuang dan toast yang menjelaskan.
- **Tidak diubah:** backend, database, migration, route, controller, model, validasi, serta desain visual lain. Tidak ada perubahan `.env`, tidak ada migrate/seed.

**Berkas**

**Baru:**
`resources/js/loading.js`, `resources/js/exam/save-status.js`,
`tests/js/loading.test.mjs`, `tests/js/save-status.test.mjs`.

**Diubah:**
`DESIGN_SYSTEM.md`, `resources/css/app.css`, `resources/js/app.js`,
`resources/js/exam/autosave.js`, `resources/js/questions/index.js`,
`resources/js/questions/import.js`, `resources/js/users/import.js`,
`resources/views/auth/login.blade.php`, `resources/views/exam/index.blade.php`,
`resources/views/exam/locked.blade.php`, `resources/views/exam/room.blade.php`,
`resources/views/account/password.blade.php`, `resources/views/users/password.blade.php`,
`resources/views/users/form.blade.php`, `resources/views/users/import.blade.php`,
`resources/views/users/import-preview.blade.php`, `resources/views/subjects/form.blade.php`,
`resources/views/exams/form.blade.php`, `resources/views/questions/form.blade.php`,
`resources/views/questions/import.blade.php`, `resources/views/questions/import-preview.blade.php`,
`resources/views/reports/session.blade.php`, `tasklist.md`.

**Verifikasi**
`npm test` **79/79 hijau** (56 lama + 23 baru: 16 modul loading, 7 status simpan),
`npm run build` sukses (`.spinner`, `edu-spin`, `.spinner-sm`, `.inline-loading`,
`.is-loading`, `prefers-reduced-motion` terkonfirmasi ada di CSS hasil build),
`php artisan view:cache` sukses, `php artisan test` **535/535 hijau** (2109 assertion).
Uji manual yang disarankan: unggah impor Word/CSV (tombol berubah jadi spinner + label,
tidak bisa diklik dua kali), simpan form soal lalu tekan Back (tombol tidak tertinggal mati),
dan di ruang ujian ketik uraian → status bergerak ke `Menyimpan…` lalu `Tersimpan`.

### 2026-10-26 - Auto-resync orientasi + tombol "Putar ke Portrait" saat fullscreen Android macet landscape
- **Bug:** saat testing lewat link tunnel di HP (Android Chrome), keluar fullscreen lalu masuk lagi membuat SELURUH layar HP tetap landscape meski dipegang portrait. Refresh halaman tidak memulihkan.
- **Akar masalah:** bukan layout/CSS dan bukan tunnel. Chrome Android mempertahankan orientasi terakhir setelah keluar fullscreen (WHATWG Fullscreen #202); lock berada di level Activity browser, jadi dokumen baru pun tetap landscape. Kode aplikasi tidak pernah memanggil `screen.orientation.lock()`, sehingga tidak ada lock milik aplikasi yang bisa dilepas.
- **Perbaikan (`fullscreen.js`):**
  - helper `unlockOrientation()` best-effort (`screen.orientation.unlock()` dibungkus `try/catch`, aman untuk iOS/desktop).
  - Auto-resync: `unlock()` dipanggil setelah `requestFullscreen()` berhasil, saat `fullscreenchange` mendeteksi keluar (termasuk jalur `swapCheck`) , saat `stop()`, dan saat fallback visibility kembali terlihat. Tidak memaksa portrait; kendali kembali ke sensor perangkat.
  - Tombol pemulihan `[data-exam-orientation-fix]`: tampil hanya di perangkat sentuh (`pointer: coarse`) yang sedang landscape dan mendukung `screen.orientation.lock`. Klik → `requestFullscreen()` bila belum fullscreen → `lock('portrait')` → `unlock()` setelah 500 ms (bukan penguncian permanen).
  - `shouldOfferOrientationFix()` diekspor sebagai keputusan murni agar bisa diuji tanpa DOM.
  - `onOrientationDenied` dipanggil bila perangkat menolak `lock()`.
- **Perbaikan (`room.blade.php`):** tombol "Putar ke Portrait" (ikon `refresh` + label, aria-label deskriptif) di header dekat kontrol ukuran teks. Default `hidden`; tidak ada warna/komponen baru dan tidak mengubah gerbang/modal/overlay keamanan. Selama locked, tombol tetap di belakang overlay sehingga tidak bisa dipakai membobol kunci.
- **Perbaikan (`room.js`):** `onOrientationDenied` menampilkan `Toast.warning` berisi arahan manual (aktifkan auto-rotate lalu putar HP) — batas jujur bila OS menolak.
- **Tidak diubah:** backend, database, migration, route, controller, model, validasi, serta desain visual lain.

**Berkas**

**Diubah:**
`resources/js/exam/fullscreen.js`, `resources/js/exam/room.js`,
`resources/views/exam/room.blade.php`, `tests/js/fullscreen-gate.test.mjs`,
`skills/pc_lockdown.md`, `tasklist.md`.

**Verifikasi**
`npm test` **56/56 hijau** (47 lama + 9 baru: 1 keputusan murni, 3 auto-resync,
5 tombol orientasi), `npm run build` sukses, `php artisan view:cache` sukses,
`php artisan test` **535/535 hijau** (2109 assertion).
Verifikasi manual di Android Chrome tetap disarankan: masuk ujian → fullscreen →
putar ke landscape → keluar → masuk fullscreen lagi (auto-resync), lalu uji tombol
"Putar ke Portrait" saat landscape.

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
