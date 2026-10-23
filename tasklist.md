# Tasklist — Ujian Digital Aman (CBT)

> Sumber kebenaran fitur: `prd.md` · Referensi UI/UX: `DESIGN_SYSTEM.md` · Aturan agent: `AGENTS.md`
> (`design.md` lama diarsipkan sebagai `design.legacy.md` — lihat Catatan Teknis № 27)
>
> **Progress: 58 dari 59 item selesai (98%)** — Fase 0 tuntas, dan Fase 1 (PRD)
> tuntas seluruhnya: backend 1A, masuk token + halaman ruang ujian (1B1),
> auto-save + heartbeat + tombol Kumpulkan (1B2), sub-tahap 1B0 (migrasi UI ke
> DESIGN_SYSTEM.md/EduLock Navy), anti-cheat client **1B3a (blokir ringan)** +
> **1B3b (deteksi bobot 1)**, dan enforcement client-diam **1C**. Fase 2 sudah
> berjalan: sub-tahap **2A Bank Soal (4.1) selesai** — CRUD soal, filter,
> editor rich-text vanilla, unggah gambar, soft delete, sanitizer HTML bersama;
> lalu **2B Kelola Ujian (4.2) selesai** — CRUD ujian + token PIN, sinkronisasi
> paket soal (position/poin), kunci jadwal untuk ujian berjalan, seeder demo
> terpisah per mapel.
> **2C Import Word (6.7 + 9.2) selesai** — unggah .docx → ekstraksi PG/uraian +
> kunci → pratinjau/edit per butir → simpan ke Bank Soal, sanitasi menyeluruh
> (9.2), template baku, pembersihan gambar butir yang dilewati, dan **perbaikan
> 2026-10-02**: dokumen .docx dengan `word/document.xml` rusak kini diselamatkan
> (salvage) alih-alih 500, plus penandaan outline merah pada bagian yang
> terdampak error (lihat sub-tahap 2C di bawah).
> Fase 2 tuntas. \*\*Fase 3 berjalan: 3A Auto-grading (4.4) dan 3B Rekap Nilai
>
> - Ekspor (8.1) selesai** — nilai dihitung otomatis SEKALI saat sesi menjadi
>   final; tombol Kumpulkan, waktu habis, dan client-diam sama-sama lewat satu
>   titik (`submit()` → `grade()`), bobot memakai pivot `exam_questions.points`,
>   uraian menunggu penilaian manual. Rekap per ujian (rata-rata/tertinggi/
>   terendah/peserta, benar-salah-kosong, nilai, status KKM), ekspor CSV, dan
>   halaman detail jawaban per siswa sudah hidup di `/reports`. **10.6 E2E
>   (Dusk) selesai** — alur siswa dari login form sampai nilai di rekap guru
>   kini dieksekusi browser sungguhan, sekaligus eksekusi pertama 74 KB JS
>   ruang ujian. **Fase 4 tuntas: 8.4 Kelola Pengguna + 8.5 CRUD Mata Pelajaran
> - 10.7 responsivitas (halaman siswa)** —
>   pengguna: daftar dengan pencarian (nama/NIS) + filter peran & status,
>   tambah/ubah, reset kata sandi oleh admin, dan "hapus" sebagai NONAKTIFKAN
>   (`users.is_active`) agar riwayat nilai & pelanggaran tetap utuh. Mata
>   pelajaran: daftar + pencarian (nama/kode), tambah/ubah, hapus hanya kalau
>   belum dipakai soal/ujian — tanpa migrasi, `routes/web.php` tidak lagi
>   menunjuk `coming-soon`. Impor massal: **8.3 TUNTAS (CSV + `.xlsx`)\*\* — 4
>   langkah (unggah → pratinjau + validasi per baris → pilih baris → simpan),
>   admin-saja, tanpa kolom kata sandi, dan spreadsheet boleh punya baris judul
>   di atas header. Responsivitas: tiga halaman siswa (dasbor, daftar ujian, ruang
>   ujian) diukur sungguhan lewat Dusk di 375/768/1440px — dan menemukan satu
>   bug nyata (header ruang ujian tidak sticky, timer ikut ter-scroll keluar
>   layar) yang sudah diperbaiki.
>
> **Penyelesaian 2026-10-06 — 8.3 Tahap 2 (`.xlsx`) + Fase 4 menjadi 56/57.**
> `phpoffice/phpspreadsheet` ^5.10 dipasang sebagai pengecualian aturan stack
> yang disetujui, `ext-gd` diaktifkan di `php.ini` mesin ini, dan 25 test
> `.xlsx` baru membuktikan alurnya ujung-ke-ujung — termasuk menemukan bahwa
> parser sempat gagal total karena satu blok `use` kehilangan awalan `PhpOffice\`
> (tidak akan pernah ketahuan tanpa test). Lihat **Catatan Teknis № 59**.
>
> **Perbaikan 2026-10-06 — penargetan kelas untuk siswa.** Ujian bertag XI-A
> sebelumnya tampil untuk siswa kelas X, karena `scopeOpenForStudent()`
> menyaring jadwal saja dan `exam_classes` tidak pernah dipakai di jalur
> siswa. Ini membatalkan keputusan 2D yang tercatat (kelas = metadata guru
> saja); sekarang ditegakkan di daftar siswa, di gerbang token, dan di angka
> dasbor. Lihat **Catatan Teknis № 58**.
>
> **Penyelesaian 2026-10-06 — 8.6 Ganti Kata Sandi & Pemulihan Akun + Fase 4 menjadi 57/58.**
> Setelah impor massal, 500 siswa berbagi satu kata sandi dan tidak punya
> cara menggantinya sendiri; kini ada: form **Ganti Kata Sandi** untuk semua
> peran (`/account/password`), penanda `users.must_change_password` +
> middleware `password.changed` yang menahan seluruh halaman sampai sandi
> diganti sendiri, serta halaman **Lupa Kata Sandi?** yang menjelaskan jalur
> resmi tanpa form apa pun (anti account-enumeration — `MAIL_MAILER=log` dan
> kolom email memang kosong). Lihat **Catatan Teknis № 60**.
>
> **Perluasan 2026-10-06 — Kapasitas impor massal 8.3: 500 → 5.000 baris.**
> Batas 500 baris/2 MB menolak berkas sekolah yang sah. Kini
> `BulkUserParser::MAX_ROWS` = 5000 dan `MAX_KILOBYTES` = 4096, pratinjau
> terpaginasi (100 baris/halaman) + filter status/pencarian, pilihan lintas
> halaman dikirim sebagai **satu** field POST `rows_compact="2-4,10,12-15"`
> (bebas `max_input_vars`), dan **hash kata sandi dijalankan ONCE per batch**
> (per-baris = ±50 menit untuk 5.000 baris di `BCRYPT_ROUNDS=12`). Dua jebakan
> tersembunyi ditemukan & diperbaiki: validasi per baris menyalin array
> identifier **per baris** (O(n²) memori — ledak di 5.000 baris), dan pembaca
> `.xlsx` memuat seluruh workbook ke memori (kini dua-pass `ChunkReadFilter` +
> `readDataOnly`, ter-bounded di `header + MAX_ROWS + 1`). Lihat
> **Catatan Teknis № 61**.
>
> **Penyelesaian 2026-10-07 — 1B3c Paksa Layar Penuh + Watermark + Blokir
> Cetak/Gambar, Fase 1 menjadi 58/59.** Gerbang fullscreen `<dialog>` +
> modal paksa kembali (`fullscreen.js`), watermark identitas nama+NIS
> diagonal, blokir PrintScreen/Ctrl+P + `@media print` kosong + header
> `Permissions-Policy: display-capture=(), fullscreen=(self)` (middleware
> baru `SendSecurityHeaders`), enum baru `screenshot_attempt` (bobot 0,
> tanpa migrasi), dan panduan penguncian PC lab `skills/pc_lockdown.md`.
> Ini **membatalkan sebagian Catatan Teknis № 28b** (fullscreen kini
> DIPAKSA — lihat item 7.8 dan **Catatan Teknis № 63**).

## Dua Sumbu Penomoran (baca sebelum kerja)

Ada **dua penomoran berbeda** di proyek ini dan keduanya dipakai berdampingan. Jangan dicampur.

| Sumbu             | Sumber                                            | Dipakai untuk                                                                                                                  |
| ----------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ |
| **Kategori 1–10** | `task-instruction.md` § "Struktur Task Checklist" | _Urutan implementasi_ per lapisan teknis (setup → DB → model → backend → security → frontend → JS → fitur → otomasi → polish). |
| **Fase 0–4**      | `prd.md` § 2 "Fase Pengembangan & Fitur MVP"      | _Bundel produk_ yang didemokan ke stakeholder.                                                                                 |

### Pemetaan Fase → Kategori

| Label      | Judul                          | Bundel PRD                                                   | Nomor item di tasklist ini                                                        | Status                                                                                                                                                                  |
| ---------- | ------------------------------ | ------------------------------------------------------------ | --------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Fase 0** | Fondasi Teknis                 | — _(tidak ada di PRD)_                                       | 1.1–1.5 · 2.1–2.8 · 3.1–3.4 · 4.5 · 5.1–5.3 · 6.1–6.6 · 7.1–7.3 · 9.3 · 10.1–10.5 | ✅ Selesai (36 item)                                                                                                                                                    |
| **Fase 1** | Pelaksanaan & Pengawasan Ujian | § 2 **A** Ruang Ujian · **B** Anti-Cheat                     | 4.3 · 5.4–5.6 · 7.4–7.8 · 9.1                                                     | 🟢 Tuntas (5.6 = 1B3a + 1B3b selesai 2026-10-03; 7.8 = 1B3c paksa-layar-penuh + watermark + blokir cetak selesai 2026-10-07)                                            |
| **Fase 2** | Manajemen Soal & Ujian         | § 2 **C** Import Word · **D** Bank Soal · **E** Kelola Ujian | 4.1 · 4.2 · 6.7 · 9.2                                                             | ✅ Selesai (4 item)                                                                                                                                                     |
| **Fase 3** | Penilaian & Pelaporan          | § 2 **F** Hasil & Rekap Nilai · **G** Laporan Pelanggaran    | 4.4 · 8.1 · 8.2 · 10.6                                                            | ✅ Selesai (3C penilaian manual uraian + 8.1 ekspor + 8.2 laporan pelanggaran + 10.6 E2E Dusk)                                                                          |
| **Fase 4** | Administrasi Sistem            | § 2 **H** Akun & Hak Akses                                   | 8.3 · 8.4 · 8.5 · 10.7                                                            | ✅ Selesai (8.4 kelola pengguna, 8.5 CRUD mapel, **8.3 impor massal CSV + `.xlsx`**, 10.7 responsivitas halaman siswa — lihat Catatan Teknis № 49, 51, 52, 53, 57 & 59) |

> Item Fase 0 sengaja **tidak diberi tag satu per satu** — semuanya sudah `[x] ✅`.
> Tabel pemetaan di atas adalah sumber kebenaran tunggal; jangan diduplikasi di tiap baris.
>
> **Fase 1 dipecah menjadi enam sub-tahap** (lihat "Pembagian Fase 1" di bawah):
> 1A = kontrak backend (selesai), 1B1 = masuk token + halaman ruang ujian
> (selesai), 1B2 = auto-save + heartbeat + tombol Kumpulkan (selesai),
> 1B3a = blokir ringan berbobot 0, 1B3b = deteksi berat berbobot 1, 1C =
> enforcement client diam.

### Kenapa ada Fase 0 yang tidak ada di PRD

PRD § 2 adalah _roadmap produk_, bukan urutan implementasi — kalau dibaca mentah ada ketergantungan melingkar:

- **PRD Fase 1** (Ruang Ujian) butuh tabel `exams`, `questions`, `exam_sessions`, `student_answers` — yang secara nominal termasuk **PRD Fase 2** (Manajemen Soal & Ujian).
- **PRD Fase 4** memuat Autentikasi & RBAC — tapi tanpa itu tidak ada yang bisa login sama sekali.

Maka satu lapisan fondasi teknis harus dibangun lebih dulu. Diberi label **Fase 0** supaya jelas itu _prasyarat teknis_, bukan deliverable produk dan bukan fase PRD. Lihat Catatan Teknis № 9.

## Ringkasan Status

| Fase        | Isi                                                        | Status                                                                                                                                                                |
| ----------- | ---------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **0**       | Project Setup, Database, Models, Auth + RBAC, Layout, Test | ✅ Selesai                                                                                                                                                            |
| **1 (PRD)** | Ruang Ujian Siswa & Anti-Cheat                             | 🟢 Fase 1 tuntas (1A · 1B1 · 1B2 · 1B3a · 1B3b · 1B3c · 1C)                                                                                                           |
| **2 (PRD)** | Bank Soal, Kelola Ujian, Import Word                       | ✅ Selesai (2A Bank Soal + 2B Kelola Ujian + 2C Import Word)                                                                                                          |
| **3 (PRD)** | Auto-Grading, Rekap Nilai, Laporan Pelanggaran             | ✅ 3A auto-grading + 3B rekap/ekspor + 3C penilaian manual uraian + 3E visibilitas nilai + **8.2 laporan pelanggaran** + **10.6 E2E Dusk** selesai                    |
| **4 (PRD)** | Manajemen Pengguna, Impor Masal, Polish                    | ✅ Selesai — 8.4 Kelola Pengguna, 8.5 CRUD Mapel, **8.3 impor massal CSV + `.xlsx`**, **8.6 ganti kata sandi & pemulihan akun**, **10.7 responsivitas halaman siswa** |

## Konvensi

- `[x] ✅` selesai · `[ ]` belum · `[~]` sedang dikerjakan
- Setiap task selesai dicatat file yang dibuat/diubah di bawahnya
- Tag fase memakai format `*Fase N (PRD)*`; `*Fase 0*` berarti prasyarat teknis di luar PRD

## Pembagian Fase 1 (PRD) menjadi tujuh sub-tahap

Fase 1 punya 10 item dengan empat sifat yang sangat berbeda: kontrak server yang
_dapat dibuktikan lewat test_, halaman yang _dapat dibuktikan lewat HTTP nyata_,
perilaku browser yang _tidak bisa dibuktikan_, dan politiknya _keputusan
produk yang tidak boleh dibiarkan tergerus oleh implementasi_. Mencampur
semuanya dalam satu putaran membuat verifikasi jadi setengah-setengah.

| Sub-tahap | Isi                                                                                                                                                     | Item                  | Status     |
| --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------- | ---------- |
| **1A**    | Kontrak backend: sesi, auto-save, log pelanggaran, gerbang middleware, rate limit                                                                       | 4.3 · 5.4 · 5.5 · 9.1 | ✅ Selesai |
| **1B1**   | Masuk token + halaman ruang ujian: daftar ujian, verifikasi token, render soal, grid navigasi, timer, ukuran teks                                       | 5.4 · 7.4 · 7.7       | ✅ Selesai |
| **1B2**   | Auto-save + heartbeat + Kumpulkan: simpan jawaban, sinkronkan ulang timer, penanganan 401/403/409/419/422/429                                           | pelunasan 7.4 · 7.7   | ✅ Selesai |
| **1B3a**  | Blokir ringan berbobot 0: klik kanan / copy / paste / selectstart                                                                                       | 5.6 · 7.5 · 7.6       | ✅ Selesai |
| **1B3b**  | Deteksi berat berbobot 1: Page Visibility · fullscreen · blur · DevTools                                                                                | 5.6 · 7.5             | ✅ Selesai |
| **1B3c**  | Penegakan layar penuh + pengawasan bukti: gerbang fullscreen, modal paksa kembali, watermark identitas, blokir cetak/ambil gambar, `Permissions-Policy` | 7.8                   | ✅ Selesai |
| **1C**    | Enforcement: auto-submit saat client diam & polish                                                                                                      | pelunasan 9.1         | ✅ Selesai |

> 1B1 sengaja **tidak** menyertakan tombol Kumpulkan yang sudah bisa diklik.
> Auto-save baru ada di 1B2, jadi tombol yang bisa diklik di 1B1 akan membuang
> seluruh jawaban yang sudah diketik siswa. Tombolnya ada tapi `disabled` — lihat
> Catatan Teknis № 18.

> 1B3 dipecah dua karena bobotnya berbeda total. Blokir ringan dicegah
> **total** (tidak pernah menutup sesi, tidak pernah menambah counter) —
> "toleransi nol" lewat pemblokiran, bukan lewat penghitungan. Deteksi berat
> menambah counter dan berubah peran menjadi ambang tanda di laporan pengawas
> (Fase 3). Mencampur keduanya dalam satu sub-tahap pasti menghasilkan angka
> yang tidak bisa ditafsirkan.

**Model anti-cheat yang dipakai: "klaim + bukti server".** Pelanggaran dari browser
tetap dihitung, tapi tidak pernah jadi satu-satunya bukti — karena JS bisa dimatikan
total. Yang benar-benar bisa dipercayai server hanya dua hal: (a) `deadline` yang
dikunci di server, dan (b) **request masih datang atau tidak** (`last_heartbeat_at`).
Kombinasi keduanya hasilnya jauh lebih kuat daripada violation counter saja.

## Kontrak UI Ruang Ujian (hasil 1B1)

| Rute   | Nama                      | Middleware                                | Isi                                                                                                |
| ------ | ------------------------- | ----------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `GET`  | `/student/exams`          | `auth` · `role:siswa`                     | Kartu masuk token + daftar ujian terbuka (**informatif, tanpa tombol Mulai**) + riwayat sesi siswa |
| `POST` | `/student/exams/start`    | `auth` · `role:siswa` · `throttle:10,1`   | Verifikasi token → `ExamSessionService::start()` → redirect ke ruang ujian                         |
| `GET`  | `/exam/session/{session}` | `auth` · `role:siswa` · **`exam.active`** | Halaman ruang ujian                                                                                |

Tiga keputusan yang tidak perlu diulang di 1B2/1B3:

1. **Daftar ujian tidak punya tombol "Mulai".** Kalau ada, token berhenti jadi
   syarat akses dan PRD § 2E kehilangan makna. Diuji dengan assert string.
2. **`exam.active` menjawab dengan dua bentuk.** `api/*` → JSON dengan kode status
   yang sudah ada; HTML → `redirect` ke `student.exams` + flash (dirender jadi
   toast). Satu gerbang untuk dua jenis request, supaya tidak ada halaman ruang
   ujian yang bisa dibuka untuk sesi milik orang lain / sudah final / lewat waktu.
3. **Kunci jawaban tidak pernah dirender.** Opsi di-_expand_ di server lewat
   `StudentAnswer::displayOptions()`; `correct_answer`, `is_correct`, `score`,
   `option_map`, `ip_address`, dan `user_agent` tidak ikut ke HTML. Diuji dengan
   sentinel pada `questions.category` supaya view yang bocor sampai menyertakan
   seluruh atribut model langsung ketahuan.

### Atribut DOM ruang ujian (kontrak 1B1 + 1B2)

`resources/js/exam/room.js` (entry Vite terpisah, tidak ikut terunduh oleh
dashboard Admin/Guru) memakai atribut-atribut berikut. Kolom terakhir
menandai atribut mana yang ditambahkan 1B2.

| Atribut                                                                           | Arti                                                                   | Ditambahkan |
| --------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ----------- |
| `data-exam-room` + `data-question-total`                                          | Akar ruang ujian                                                       | 1B1         |
| `data-question-block` + `data-position`                                           | Satu blok soal; semua soal ter-render, satu yang tampil                | 1B1         |
| `data-question-id`                                                                | ID soal (dikirim apa adanya ke endpoint auto-save)                     | 1B1         |
| `data-answered` / `data-doubtful`                                                 | Status soal untuk warna grid                                           | 1B1         |
| `data-option` + `data-label`                                                      | Satu label pilihan                                                     | 1B1         |
| `data-essay`                                                                      | Textarea soal uraian                                                   | 1B1         |
| `data-doubtful`                                                                   | Checkbox ragu-ragu                                                     | 1B1         |
| `data-exam-nav` + `data-position`                                                 | Tombol grid nomor soal                                                 | 1B1         |
| `data-exam-prev` / `data-exam-next` / `data-exam-counter`                         | Navigasi antar soal                                                    | 1B1         |
| `data-timer` + `data-remaining`                                                   | Timer; nilai awal dari `remainingSeconds()` server                     | 1B1         |
| `data-text-size="0.9 \| 1 \| 1.15"`                                               | Kontrol ukuran teks, disimpan di localStorage `exam:text-scale`        | 1B1         |
| `data-progress-answered` / `data-progress-total` / `data-progress-doubtful-count` | Badge "Terjawab" ditulis ulang `autosave.js` setelah konfirmasi server | **1B2**     |
| `data-exam-nav-saving`                                                            | Diredupkan (`opacity-50`) selagi request berjalan                      | **1B2**     |
| `data-exam-submit`                                                                | Tombol Kumpulkan; menyalakan modal, bukan langsung POST                | **1B2**     |
| `data-modal-open="#exam-submit"`                                                  | Pemicu modal konfirmasi pengumpulan                                    | **1B2**     |
| `data-modal-close` / `data-modal-dismiss`                                         | Tombol Batal dan area di luar panel                                    | **1B2**     |
| `data-exam-submit-confirm`                                                        | Persetujuan di dalam modal → `POST .../submit`                         | **1B2**     |

> `data-exam-nav-saving` sengaja hanya **melemahkan** tombol grid, tidak
> menggubah warnanya. Warna grid HANYA berubah setelah server mengonfirmasi, jadi
> tidak ada jalur revert yang bisa salah — lihat Catatan Teknis № 21.

### Blok `#exam-config` (kontrak Blade ⇄ JS, baru di 1B2)

Satu `<script type="application/json" id="exam-config">` berisi seluruh
konfigurasi runtime. Alasannya: angka operasional (interval heartbeat, debounce
uraian, jumlah retry) harus bisa diubah **tanpa menyentuh berkas JS**, dan path
endpoint harus punya tepat satu definisi (`routes/web.php`).

| Kunci                                         | Isi                                             | Dipakai oleh                               |
| --------------------------------------------- | ----------------------------------------------- | ------------------------------------------ |
| `session_id`                                  | ID sesi                                         | diagnostik                                 |
| `endpoints.answer` · `.heartbeat` · `.submit` | `route()` dari server                           | `autosave.js` · `heartbeat.js` · `room.js` |
| `heartbeat_interval_ms`                       | 20000                                           | `heartbeat.js`                             |
| `essay_debounce_ms`                           | 500                                             | `autosave.js`                              |
| `max_retries`                                 | 3                                               | `bridge.js`                                |
| `drift_threshold_seconds`                     | 3                                               | `timer.js`                                 |
| `total` · `remaining_seconds`                 | Jumlah soal · sisa waktu server                 | grid · `timer.js`                          |
| `exams_url` · `login_url`                     | Tujuan redirect saat sesi selesai / login habis | `bridge.js`                                |

> `JSON_HEX_*` wajib (menutup `<` jadi `\u003C` sehingga blok script tidak bisa
> diselundupkan keluar), tapi `JSON_UNESCAPED_SLASHES` **sengaja** dipakai —
> tanpa itu setiap path terbaca `http:\/\/localhost:8000\/api\/...` yang mustahil
> dicocokkan saat menulis test kontrak DOM. Lihat Catatan Teknis № 22.
> `violation` tidak ada di sini karena 1B2 tidak pernah mengirimnya; sejak
> 1B3a+1B3b kirimnya lewat `POST .../violation` dari `resources/js/exam/guard.js`
> dengan throttle client-side (Catatan № 24).

## Kontrak API Ruang Ujian (hasil 1A)

> Seluruh endpoint berada di dalam grup middleware **`web`**, bukan `routes/api.php`.
> Alasannya PRD § 4 mewajibkan CSRF, dan proteksi CSRF hanya ada di grup `web`.
> Group `api` juga tidak punya session auth, sedangkan ruang ujian sangat _stateful_.
> Route berawalan `api/` tetap dibalas JSON karena `shouldRenderJsonWhen()` sudah
> mengecek `$request->is('api/*')`.

| Method | Path                                    | Middleware                                              | Balasan                        |
| ------ | --------------------------------------- | ------------------------------------------------------- | ------------------------------ |
| `GET`  | `/api/exam/session/{session}/heartbeat` | `role:siswa` · `exam.active` · `throttle:exam-poll`     | state sesi + sisa waktu server |
| `POST` | `/api/exam/session/{session}/answer`    | `role:siswa` · `exam.active` · `throttle:exam-autosave` | `Saved` + state                |
| `POST` | `/api/exam/session/{session}/violation` | `role:siswa` · `exam.active` · `throttle:exam-poll`     | `Pelanggaran tercatat` + state |
| `POST` | `/api/exam/session/{session}/submit`    | `role:siswa` · `exam.active` · `throttle:exam-autosave` | `Ujian dikumpulkan` + state    |

Semua respons memakai satu amplop yang sama agar 1B cukup menulis satu parser:

```json
{
    "success": true,
    "message": "Saved",
    "timestamp": "2026-09-27T05:14:03+00:00",
    "state": {
        "status": "ongoing",
        "is_finished": false,
        "remaining_seconds": 1740,
        "violation_count": 1,
        "remaining_violations": 2,
        "client_alive": true
    }
}
```

`state` selalu ikut karena timer, indikator navigasi, dan sisa jatah pelanggaran di
frontend semuanya harus berasal dari server — bukan dari perhitungan browser yang
bisa dimanipulasi lewat Inspect Element.

### Kode status yang harus ditangani 1B

| Kode  | Arti                                    | Sikap UI                                                                      |
| ----- | --------------------------------------- | ----------------------------------------------------------------------------- |
| `401` | belum login / sesi habis                | arahkan ke `/login`                                                           |
| `403` | bukan miliknya **atau** waktu habis     | `403` dengan pesan "waktu habis" = tutup ruang ujian, pindah ke layar selesai |
| `404` | id sesi tidak ada                       | muat ulang dashboard siswa                                                    |
| `409` | sesi sudah final (submit/auto-submit)   | kunci seluruh kontrol soal                                                    |
| `419` | token CSRF hilang/kedaluwarsa           | **reload halaman** — jangan retry buta                                        |
| `422` | label jawaban / `question_id` tidak sah | tampilkan toast, jangan diubah diam-diam                                      |
| `429` | kena rate limit                         | hormati `Retry-After`, jeda auto-save                                         |

### Yang sudah diputuskan dan tidak perlu diputuskan lagi di 1B

- Bentuk path mengikuti `skills/ajax_autosave.md` § 2 (`{session}/answer`), **bukan**
  contoh `/api/exam/answer` di `skills/exam_engine.md`.
- `random_questions` hanya boolean, tidak ada kolom jumlah soal → hanya mengacak
  **urutan**, bukan mengambil sebagian soal.
- `option_map` disimpan **per siswa** di `student_answers`, sudah di-_fix_ saat sesi
  dibuat. Auto-grading selalu membandingkan label asli, jadi pengacakan tidak
  merusak kunci jawaban.
- Auto-grading **tidak** dijalankan di `submit` — endpoint itu hanya menutup sesi
  (auto-grading = Fase 3).
- Client-side anti-cheat (F12 / fullscreen / Page Visibility) dianggap _bypassable_
  dan tidak akan pernah jadi satu-satunya bukti.

---

## 1. Project Setup & Configuration

- [x] ✅ 1.1 Instalasi dependency frontend (`npm install`) `[Mudah]`

    > `package.json` · `node_modules/` (56 paket, 0 vulnerability)

- [x] ✅ 1.2 Konfigurasi environment aplikasi `[Mudah]`

    > `.env` → `APP_NAME="Ujian Digital Aman"`, `APP_TIMEZONE=Asia/Jakarta`,
    > `APP_LOCALE=id` (fallback `en`), `FILESYSTEM_DISK=public`
    > `database/database.sqlite` (artefak skeleton) **dihapus** — DB produksi = MySQL

- [x] ✅ 1.3 Design token `design.md` → Tailwind v4 `@theme` `[Sedang]`

    > `resources/css/app.css` — palet Putih Abu-abu, dark mode class-based,
    > radius 4/8/12, skala tipografi `display` 2.25rem & `label` 0.75rem, utilitas `.cbt-card`

- [x] ✅ 1.4 Font Inter self-hosted sesuai `design.md` typography `[Mudah]`

    > `vite.config.js` — `bunny('Inter', [400,500,600,700])`
    > `app\Support\ViteFonts.php` (baru) — menyuntikkan `@font-face` + preload,
    > menangani bentuk manifest build **dan** dev (lihat Catatan Teknis № 7)
    > `app/Providers/AppServiceProvider.php` — direktif Blade `@fonts`
    > Ketiga layout memakai `@fonts`

- [x] ✅ 1.5 Scaffolding autentikasi dasar (tanpa Breeze/Jetstream) `[Sedang]`
    > `app/Http/Controllers/Auth/LoginController.php`
    > `app/Http/Requests/Auth/LoginRequest.php` (rate limit 5×/60 dtk per username+IP)

## 2. Database & Migration

- [x] ✅ 2.1 Kolom profil & RBAC pada tabel `users` `[Mudah]`

    > `database/migrations/2026_09_27_000001_add_profile_columns_to_users_table.php`
    > `username` (NIS/NIP, UNIQUE) · `role` (index, default `siswa`) · `class_name`
    > `email` diubah menjadi **nullable** (identifier login = `username`)

- [x] ✅ 2.2 Tabel `subjects` `[Mudah]`

    > `database/migrations/2026_09_27_000002_create_subjects_table.php`

- [x] ✅ 2.3 Tabel `questions` `[Sedang]`

    > `database/migrations/2026_09_27_000003_create_questions_table.php`
    > `options_json` (JSON) · soft deletes · index `subject_id`+`type` dan `category`

- [x] ✅ 2.4 Tabel `exams` `[Sedang]`

    > `database/migrations/2026_09_27_000004_create_exams_table.php`
    > `token` 6 char UNIQUE · `max_violations` · `random_questions` · `random_options` · `show_score`

- [x] ✅ 2.5 Tabel pivot `exam_questions` `[Mudah]`

    > `database/migrations/2026_09_27_000005_create_exam_questions_table.php`
    > Kolom `position` (bukan `order` — reserved word MySQL) · UNIQUE `(exam_id, question_id)`

- [x] ✅ 2.6 Tabel `exam_sessions` `[Sedang]`

    > `database/migrations/2026_09_27_000006_create_exam_sessions_table.php`
    > **`deadline` di-lock sekali** (validasi waktu server, PRD § 4) · `violation_count` · UNIQUE `(exam_id, user_id)`
    > `database/migrations/2026_09_27_000009_add_last_heartbeat_at_to_exam_sessions_table.php` (Fase 1A)
    > — kolom `last_heartbeat_at` + index gabungan `(status, last_heartbeat_at)`.
    > `updated_at` sengaja **tidak dipinjam** untuk ini: ia juga berubah saat jawaban
    > disimpan, jadi tidak bisa dipakai sebagai bukti "client masih hidup"

- [x] ✅ 2.7 Tabel `student_answers` `[Sedang]`

    > `database/migrations/2026_09_27_000007_create_student_answers_table.php`
    > `option_map` + `position` agar randomisasi opsi persisten per siswa

- [x] ✅ 2.8 Tabel `violations` `[Mudah]`
    > `database/migrations/2026_09_27_000008_create_violations_table.php`
    > Kolom `occurred_at` (bukan `timestamp` — bentrok dengan tipe data MySQL)

## 3. Models & Relationships

- [x] ✅ 3.1 Enum domain (PHP 8.3 backed enums) `[Sedang]`

    > `app/Enums/UserRole.php` · `QuestionType.php` · `ExamStatus.php`
    > `SessionStatus.php` · `ViolationType.php` (dengan sistem `weight()`)

- [x] ✅ 3.2 Model `User` + helper peran `[Sedang]`

    > `app/Models/User.php` — `role` di-cast ke `UserRole`, `isAdmin()`/`isGuru()`/`isSiswa()`/`hasRole()`

- [x] ✅ 3.3 Model domain lengkap dengan relasi & cast `[Sedang]`

    > `app/Models/Subject.php` · `Question.php` · `Exam.php` · `ExamQuestion.php`
    > `ExamSession.php` · `StudentAnswer.php` · `Violation.php`
    > Catatan: relasi `session_id` memakai FK eksplisit (bukan konvensi `exam_session_id`)

- [x] ✅ 3.4 Factory seluruh model `[Sedang]`
    > `database/factories/` — `UserFactory` (state `admin()`/`guru()`/`siswa()`),
    > `SubjectFactory` · `QuestionFactory` · `ExamFactory` · `ExamSessionFactory`
    > `StudentAnswerFactory` · `ViolationFactory`

## 4. Backend Logic & API

- [x] ✅ 4.1 Controller Bank Soal (CRUD) — _Fase 2 (PRD)_ `[Selesai 2A]`
    > Sub-tahap **2A** — lihat bagian `## 2A — Bank Soal (Sub-tahap, Selesai)`.
    > CRUD + filter + editor rich-text vanilla + unggah gambar + soft delete;
    > sanitizer HTML bersama (`App\Support\HtmlSanitizer`) siap untuk 9.2.
- [x] ✅ 4.2 Controller Kelola Ujian (CRUD + token) — _Fase 2 (PRD)_ `[Selesai 2B]`
    > Sub-tahap **2B** — lihat bagian `## 2B — Kelola Ujian (Sub-tahap, Selesai)`.
- [x] ✅ 4.3 Endpoint auto-save jawaban (AJAX) — _Fase 1 (PRD)_ `[Sedang]`
    > `app/Http/Controllers/Exam/SessionController.php` (baru) — `answer`/`violation`/`submit`/`heartbeat`
    > `app/Http/Requests/Exam/SaveAnswerRequest.php` (baru) — validasi bentuk input
    > `app/Services/ExamSessionService.php` (baru) — `start()`/`saveAnswer()`/`logViolation()`/`submit()`
    > Validasi `option_map`: label yang dikirim harus salah satu key peta milik soal itu
    > — soal di luar paket ujian ditolak 422, bukan ditulis diam-diam
    > **1B2 memperbaiki bug laten 1A:** `SaveAnswerRequest` punya `max:8` yang
    > diwarisi dari key label pilihan ganda. Semua soal uraian pasti ditolak 422
    > karena teksnya tidak mungkin ≤ 8 karakter. Sekarang `max:2000` dengan pesan
    > error berbahasa Indonesia, dan batasnya dikunci agar sama dengan
    > `maxlength` pada `<textarea>` (lihat Catatan Teknis № 20)
    > Diuji 21 skenario di `tests/Feature/Exam/ExamApiTest.php`
- [x] ✅ 4.4 Endpoint kalkulasi nilai otomatis — _Fase 3 (PRD)_ `[Selesai 3A]`
    > Sub-tahap **3A** — lihat bagian `## 3A — Auto-Grading & Nilai Sesi (Sub-tahap, Selesai)`.
- [x] ✅ 4.5 Logika inti ExamSession & token `[Sedang]`
    > `ExamSession::remainingSeconds()` / `isExpired()` / `acceptsAutoSave()` / `remainingViolationAllowance()`
    > `Exam::generateUniqueToken()` (alfabet tanpa karakter ambigu 0/O, 1/I)
    > **Fase 1A menambah:** `markHeartbeat()` / `silentSeconds()` / `isClientAlive()`
    >
    > - konstanta `HEARTBEAT_GRACE_SECONDS` (awal 60; **1C menaikkannya ke 90** =
    >   4,5× interval heartbeat 20 dtk, lihat Catatan Teknis № 30).
- [x] ✅ 4.6 Penandaan kelas pada Bank Soal + Ujian — _Fase 2 (PRD)_ `[Selesai 2D]`

    > Sub-tahap **2D** — lihat bagian `## 2D — Penandaan Kelas (Sub-tahap, Selesai)`.
    > Ini yang menutup baris PRD § 2D "_Kategorisasi: Fitur pencarian dan
    > pengelompokan berdasarkan Mata Pelajaran, Kelas, atau Bab_". Sebelumnya
    > hanya mapel (filter) dan kategori/Bab (filter) yang bisa dicari — **Kelas
    > belum ada sama sekali**, padahal di baris yang sama PRD menyebutnya.

- [x] ✅ 4.7 Perbaikan bug ruang ujian + N+1 daftar ujian + dead code status — _Ronde A_ `[Selesai]`
    > Bukan fitur baru — pembenaman yang tidak masuk item mana pun. Lihat
    > bagian `## Ronde A — Perbaikan Bug, N+1, dan Dead Code`.
    > Menutup 4 temuan:
    >
    > 1. **A1** — ruang ujian merender teks soal dengan `{{ }}`, satu-satunya dari
    >    7 situs render yang tidak lewat pagar kedua `HtmlSanitizer::display()`.
    >    Siswa melihat tag mentah (`&lt;b&gt;`) untuk setiap soal berformat.
    > 2. **A1b** — teks soal di Bank Soal dibungkus `<p>`, padahal sanitizer
    >    mengizinkan `<p>`. Peramban menutup `<p>` luar lebih dulu, jadi
    >    `line-clamp-2` mati dan sel tabel merembet.
    > 3. **A2** — `ExamPolicy::delete()` memakai `sessions()->doesntExist()` yang
    >    dipanggil per baris di `@can('delete', $exam)`. **16 query untuk 15
    >    ujian** di halaman daftar ujian.
    > 4. **A3 + A4** — `Exam::scopeVisible()` dead code (dan salah, karena
    >    memfilter kolom `status` yang basi), plus `ExamStatus::Draft` yang tak
    >    terjangkau: opsi filter yang selalu mengembalikan 0 baris.

## 5. Security & Anti-Cheat

- [x] ✅ 5.1 Proteksi route berdasarkan Role (RBAC) `[Sedang]`

    > `app/Http/Middleware/EnsureUserHasRole.php` (alias `role:admin,guru`)
    > `app/Http/Middleware/RedirectIfAuthenticated.php` (alias `guest`)
    > `bootstrap/app.php` — registrasi alias
    > `routes/web.php` — pengelompokan rute per peran

- [x] ✅ 5.2 Policy otorisasi granular `[Sedang]`

    > `app/Policies/ExamPolicy.php` · `QuestionPolicy.php` · `SubjectPolicy.php` · `UserPolicy.php`
    > Akses Admin ditangani eksplisit per policy (tanpa `Gate::before` blanket-true)
    > **Fase 1A menambah ability `join`** (siswa masuk ruang ujian) + membetulkan
    > docblock `ExamPolicy` yang masih menyebut `Gate::before()` yang sudah dihapus

- [x] ✅ 5.3 Rate limiting pada endpoint login `[Mudah]`

    > `app/Http/Requests/Auth/LoginRequest.php` — 5× percobaan / 60 detik per username+IP
    > **Fase 1A menambah** dua limiter di `AppServiceProvider::registerRateLimiters()`:
    > `exam-autosave` **120/menit** · `exam-poll` 30/menit. **Per pengguna, bukan per IP** —
    > satu ruang komputer dipakai banyak siswa, jadi batas per IP akan menjatuhkan
    > semua orang hanya karena satu orang menyalahgunakannya.
    > `exam-autosave` dinaikkan dari 60 karena debounce uraian 500 ms bisa
    > mencapai 2 request/detik; 429 di detik-detik terakhir ujian jauh lebih mahal
    > daripada satu `UPDATE` by primary key tambahan. Lihat Catatan Teknis № 23.
    > ⚠️ `exam-poll` dipakai **bersama** oleh heartbeat _dan_ violation. Batas
    > 30/menit berarti 1B3a **tidak boleh** mengirim satu `POST /violation` per
    > event klik-kanan — lihat Catatan Teknis № 24.

- [x] ✅ 5.4 Middleware validitas token & sisa waktu di server — _Fase 1 (PRD)_

    > **Sisa waktu (1A):** `app/Http/Middleware/EnsureExamSessionActive.php` (baru),
    > alias `exam.active` di `bootstrap/app.php`. Urutan: kepemilikan → status →
    > deadline. Deadline habis **menutup sesi di server** (`auto_submitted`) lalu
    > menolak request.
    > **Validitas token join (1B1):** `app/Http/Controllers/Exam/EntryController.php`
    > (baru) + `app/Http/Requests/Exam/JoinExamRequest.php` (baru) +
    > `Exam::scopeOpenForStudent()`. TokenDicek sebelum sesi dibuat, lalu ability
    > policy `join` diverifikasi. `throttle:10,1` per pengguna.
    > **1B1 menambah:** `deny()` di middleware memilih bentuk balasan —
    > `api/*` tetap JSON, HTML di-`redirect` ke `student.exams` + flash toast.
    > Sebelum ini siswa yang telat masuk atau me-refresh setelah waktu habis
    > akan melihat halaman error Laravel.

- [x] ✅ 5.5 Endpoint pencatatan log pelanggaran — _Fase 1 (PRD)_ `[Sedang]`

    > `POST /api/exam/session/{session}/violation` + `app/Http/Requests/Exam/LogViolationRequest.php`
    > `occurred_at` **diambil dari jam server**, field waktu dari client diabaikan —
    > kalau client yang menentukan jamnya, log ini tidak ada nilainya sebagai bukti
    > Pelanggaran berbobot 0 (klik kanan/copy/paste) tetap masuk tabel `violations`
    > supaya PRD § 3G punya riwayatnya, tapi **tidak** menaikkan `violation_count`
    > **1B2 menghapus auto-submit 3-strike.** `logViolation()` dulu menutup sesi
    > saat `violation_count` menyentuh `max_violations`. Sekarang endpoint ini
    > **tidak bisa menutup sesi dalam kondisi apa pun** — penyimpangan sadar
    > dari PRD § 2B, alasannya di Catatan Teknis № 19. Test yang mengunci:
    > `test_mencapai_batas_pelanggaran_tidak_lagi_menutup_sesi` dan
    > `test_pelanggaran_berbobot_nol_tidak_menaikkan_counter`.

- [x] ✅ 5.6 Deteksi Pindah Tab / Fullscreen / blokir klik kanan — _Fase 1 (PRD)_ `[Sedang]`
    > **1B3a** (blokir ringan, bobot 0) + **1B3b** (deteksi berat, bobot 1) sudah
    > selesai: `resources/js/exam/guard.js` (IIFE `window.ExamGuard`, tanpa
    > framework) + `resources/js/exam/guard-queue.js` (throttle global +
    > `MAX_DRAIN_PER_FLUSH`) + partial
    > `resources/views/exam/_guard-scripts.blade.php`.
    > Bobot 0 masuk tabel `violations` tanpa menaikkan `violation_count`
    > (lihat 5.5); bobot 1 menaikkan counter dan memicu auto-submit saat
    > menyentuh `max_violations`.
    > Endpoint lognya sudah siap sejak 5.5. Nol perubahan backend.

## 6. Frontend & Blade Views

- [x] ✅ 6.1 Layout dasar Admin & Guru `[Sedang]`

    > `resources/views/components/layouts/app.blade.php`
    > `resources/views/partials/sidebar.blade.php` · `partials/topbar.blade.php`

- [x] ✅ 6.2 Layout khusus Ruang Ujian (bebas distraksi) `[Mudah]`

    > `resources/views/components/layouts/exam.blade.php` — tanpa sidebar,
    > slot timer, navigasi soal, dan kontrol ukuran teks (aksibilitas PRD § 2A)

- [x] ✅ 6.3 Layout halaman autentikasi `[Mudah]`

    > `resources/views/components/layouts/guest.blade.php` · `resources/views/auth/login.blade.php`

- [x] ✅ 6.4 Komponen Blade reusable `[Sedang]`

    > `resources/views/components/` — `button` · `card` · `input` · `label` · `badge`
    > `alert` · `modal` · `toast` · `stat` · `icon` · `menu-link`

- [x] ✅ 6.5 Dashboard per peran `[Sedang]`

    > `resources/views/dashboard/admin.blade.php` · `guru.blade.php` · `siswa.blade.php`
    > `app/Http/Controllers/DashboardController.php`

- [x] ✅ 6.6 Halaman placeholder modul (rute + RBAC siap) `[Mudah]`

    > `resources/views/coming-soon.blade.php` — dipakai `/users`, `/subjects`, `/exams`, `/reports`
    > (`/questions` sudah diganti implementasi penuh di sub-tahap 2A, item 4.1)

- [x] ✅ 6.7 Halaman pratinjau hasil ekstraksi soal Word — _Fase 2 (PRD)_
    > **2C** — lihat bagian `## 2C — Import Word (Sub-tahap, Selesai)`.
    > Unggah .docx → ekstraksi (PG/uraian + kunci) → pratinjau dengan kartu edit
    > per butir (ceklist simpan, poin, kunci radio) → simpan ke Bank Soal.

## 7. JavaScript & Interaktivitas

- [x] ✅ 7.1 Toast notifikasi vanilla (tanpa SweetAlert2) `[Sedang]`

    > `resources/js/toast.js` — `Toast.show/success/warning/danger/sticky`,
    > teks via `textContent` (aman XSS)
    > `resources/js/app.js` — entry point + renderer flash message

- [x] ✅ 7.2 Toggle Dark Mode (Dark Mode Inversion) `[Mudah]`

    > `resources/js/theme.js` — localStorage + anti-flicker inline script di layout

- [x] ✅ 7.3 Direktif Blade `@role` untuk menu navigasi `[Mudah]`

    > `app/Providers/AppServiceProvider.php` — parsing aman tanda kutip Blade
    > Diuji di `tests/Feature/RoleAccessTest.php`

- [x] ✅ 7.4 Timer Ujian sinkronisasi server — _Fase 1 (PRD)_ `[Sedang]`

    > **1B1:** nilai awal timer datang dari server (`ExamSession::remainingSeconds()`),
    > diturunkan client-side tiap detik, otomatis merah di sisa ≤ 5 menit.
    > **1B2 (pelunasan):** heartbeat `GET .../heartbeat` tiap **20 detik**
    > (`resources/js/exam/heartbeat.js`) + `resync()` tiap `visibilitychange`.
    > Yang dikoreksi hanya **selisih** antara `remaining_seconds` server dan hitungan
    > lokal, dan hanya kalau `|server − lokal| ≥ 3` detik (`timer.js`
    > `shouldCorrect()`) -- mengoreksi selisih 1 detik yang tidak berarti hanya
    > bikin angka berkedip di layar siswa.
    > `shouldCorrect()` selalu `true` kalau salah satu sisi `NaN`, karena
    > `NaN >= 3` = `false` akan melewati koreksi tanpa jejak.
    > Ongkos: `deadline` masih harus dititipkan ke server — mengubah angka
    > `data-remaining` lewat Inspect Element tidak memberi apa-apa karena server
    > menolak lewat `deadline`-nya sendiri.
    > Berkas: `resources/js/exam/timer.js` · `heartbeat.js` · `resources/js/exam/room.js`
    > (`bindTimer()`), `resources/views/exam/room.blade.php`.
    > Diuji `node --test` (`tests/js/exam-logic.test.mjs`) + HTTP nyata.

- [x] ✅ 7.5 Page Visibility API + Fullscreen API — _Fase 1 (PRD)_ `[Selesai 1B3b]`

    > → **1B3b**, bobot **1**: `visibilitychange` (dokumen tersembunyi) ·
    > `fullscreenchange` (keluar fullscreen) · `blur` (tab kehilangan fokus).
    > Ketiganya menaikkan `violation_count`; **tidak** ada yang menutup sesi.
    > `visibilitychange` juga dipakai `timer.js` untuk `resync()` — satu event,
    > dua tujuan: soal-cheat dan akurasi jam.
    > Server sudah siap menerima ketiganya (5.5) dan bobotnya sudah dipisah di
    > `ViolationType` (9.3). ✅ Sisi client ada di `resources/js/exam/guard.js`:
    > `visibilitychange → hidden` mencatat `tab_switch`, `fullscreenchange`
    > keluar mencatat `fullscreen_exit` (fullscreen kini **dipaksa** sejak
    > 1B3c — Catatan № 63, membatalkan tulisan lama "tidak dipaksa" di
    > Catatan № 28b), `blur` mencatat `window_blur` dengan dedupe `setTimeout(0)`
    > terhadap `tab_switch`. Ketiganya lewat throttle global yang sama, senyap
    > tanpa toast (Catatan № 28).

- [x] ✅ 7.6 Blokir klik kanan / copy / paste / DevTools — _Fase 1 (PRD)_ `[Selesai 1B3a]`

    > → **1B3a**, bobot **0**: `contextmenu` / `copy` / `cut` / `paste` /
    > `selectstart` + `user-select: none`.
    > Dicegah **total** di sisi client, dan tetap dikirim sebagai log bobot 0
    > supaya ada jejaknya. Tidak pernah menutup sesi, tidak pernah menambah
    > counter — ini satu-satunya jalur "toleransi kecurangan nol" lewat
    > pemblokiran, bukan lewat penghitungan; lihat Catatan Teknis № 25.
    > ⚠️ Wajib menyertakan pengecualian `paste` pada `textarea` soal uraian —
    > tanpa itu siswa tidak bisa menempelkan jawaban yang sudah diketik di tempat
    > lain. Tiga pengaman nyata yang menggantikannya: `random_questions`,
    > `deadline` server, dan `paste` yang tetap di-log bobot 0.
    > ⚠️ Jangan kirim satu request per event (lihat Catatan Teknis № 24).
    > ✅ Implementasi: `BLOCKED_EVENTS` di `guard.js` (5 jenis blokir bobot 0,
    > pengecualian `textarea`, satu toast per jenis per sesi). F12 /
    > Ctrl+Shift+I/J/C **bukan** bobot 0: dicatat `devtools` bobot 1 sesuai
    > enum 9.3 (koreksi atas tulisan lama di paragraf ini — Catatan № 28), tetap
    > `preventDefault()`. Throttle global + `drain()` saat `pagehide` di
    > `guard-queue.js`.
    > Berkas: `resources/js/exam/guard.js` · `resources/js/exam/guard-queue.js`
    > · `tests/js/exam-logic.test.mjs` — **nol perubahan backend**.

- [x] ✅ 7.7 Auto-save jawaban + indikator navigasi soal — _Fase 1 (PRD)_ `[Sedang]`

    > **Indikator navigasi: ✅ 1B1.** Grid nomor soal 3 warna (belum / terjawab /
    > ragu-ragu, ragu-ragu menang), tombol Sebelumnya–Berikutnya, penanda soal
    > pada URL lewat `history.replaceState(#q<n>)` — bukan `location.hash` supaya
    > tidak menambah entry di tombol Back. Gridnya murni navigasi.
    > **Auto-save: ✅ 1B2.** `resources/js/exam/autosave.js`:
    >
    > - Pilihan ganda & checkbox ragu-ragu → `change` → langsung kirim (tanpa
    >   debounce). Satu klik = satu request; `confirmed` map menahan request
    >   yang isinya tidak berubah.
    > - Uraian → `input` + debounce 500 ms, di-_flush_ saat `change`/`blur`/
    >   `pagehide`. `pagehide` (bukan `beforeunload`) karena yang kedua memunculkan
    >   dialog browser yang bisa menggagalkan flush.
    > - **Rantai request PER SOAL** dengan nomor urut. Reply basi diabaikan, dan
    >   satu soal gagal tidak mematikan soal lain.
    > - **Warna grid hanya berubah setelah konfirmasi server.** Saat request
    >   berjalan tombolnya cuma diredupkan (`.exam-nav-saving`). Konsekuensinya
    >   tidak ada jalur revert yang bisa salah — lihat Catatan Teknis № 21.
    > - **Jawaban siswa tidak pernah di-_revert_** saat save gagal. Yang hilang
    >   hanya status "menyimpan" di grid; isi textarea dan pilihan radio tidak
    >   disentuh. `skills/ajax_autosave.md` § 3 minta revert — keputusan ini
    >   menyimpang karena revert justru sumber kehilangan jawaban.
    > - **Kumpulkan tidak diblokir** meski ada save gagal permanen:
    >   `flushPending()` ditunggu, submit tetap jalan, `Toast.sticky('danger')`
    >   yang memberi tahu siswa.
    >   Berkas: `autosave.js` · `bridge.js` · `backoff.js` (baru) · `room.js`
    >   (ditulis ulang, `bindSubmit()`), `resources/js/modal.js` (baru, driver
    >   generik `<x-modal>` + focus trap), `resources/views/exam/room.blade.php`
    >   (modal konfirmasi + blok `#exam-config`), `resources/css/app.css`
    >   (`.exam-nav-saving`).

- [x] ✅ 7.8 Paksa layar penuh + watermark identitas + blokir cetak/ambil gambar — _Fase 1 (PRD)_ `[Selesai 1B3c]`
    > → **1B3c**. Membatalkan sebagian keputusan **Catatan № 28b** (dulu
    > "fullscreen tidak dipaksa"): PRD § 2B "Mode Layar Penuh Paksa" kini
    > diimplementasikan. Enforcement server TIDAK berubah — tetap
    > `deadline` + client-diam 1C + ambang tandai `max_violations`.
    >
    > - **Gerbang fullscreen** (`resources/js/exam/fullscreen.js` baru +
    >   dua `<dialog>` di `room.blade.php`): muncul saat halaman dimuat
    >   kalau `document.fullscreenEnabled && requestFullscreen` ada.
    >   `requestFullscreen()` butuh user gesture, jadi satu-satunya jalan
    >   menutup gerbang = tombol "Masuk Layar Penuh". Keluar fullscreen →
    >   **modal paksa kembali** yang TIDAK bisa ditutup Escape/backdrop
    >   (`cancel` di-`preventDefault`; driver `modal.js` sengaja tidak
    >   dipakai karena justru menutup dialog lewat dua jalan itu). Kalau
    >   peramban menolak re-entry: modal ditutup + `guard.record()`
    >   (jejak `fullscreen_exit` masuk, siswa tidak terkunci di luar
    >   ujian). Peramban tanpa fullscreen (iPhone/iOS WebView) → gerbang
    >   & modal dilewati **senyap** tanpa peringatan
    >   (`documentElement.dataset.fullscreenGate = 'unsupported'`),
    >   deteksi pindah tab + watermark tetap hidup.
    > - **Watermark identitas**: nama + NIS, 24 butir (label ×2 per butir)
    >   di kanvas 200% layar yang dirotasi −24° (`.exam-watermark` di
    >   `app.css`): `fixed`, `pointer-events-none`, `user-select: none`,
    >   z-30 (di atas header z-20, di bawah modal z-40 & toast z-50).
    >   Tanpa hex baru — token `secondary`, opacity 0.08 + weight 500 +
    >   gap 4rem/6rem (**penurunan intensitas & kepadatan 2026-10-07**:
    >   versi awal 48 butir ×3 / opacity 0.25 / weight 600 mengganggu
    >   keterbacaan soal saat dicoba — lihat amendemen Catatan № 63
    >   poin 6).
    > - **Blokir cetak/ambil gambar**: `PrintScreen`/`Ctrl+P` →
    >   `preventDefault` + 1 toast per sesi + log `screenshot_attempt`
    >   (**enum baru, bobot 0** — `ViolationType` 9.3, tanpa migrasi);
    >   `beforeprint` (menu peramban, tak bisa dicegah) dicatat senyap;
    >   `@media print` mengosongkan `body.exam-body` (rekap nilai tetap
    >   tercetak); middleware baru `SendSecurityHeaders` mengirim
    >   `Permissions-Policy: display-capture=(), fullscreen=(self)` di
    >   seluruh grup `web`.
    >   ⚠️ **Batas jujur**: web TIDAK bisa memblokir PrintScreen OS,
    >   Snipping Tool, Win+Shift+S, Alt+Tab, atau kamera HP (tidak ada
    >   API-nya). Lapisan PC lab — Chrome kiosk, registry
    >   `DeveloperToolsAvailability`/`PrintingEnabled`/`TaskManagerAllowed`,
    >   `DisableScreenshots` yang ternyata **ChromeOS-only**, risiko
    >   notifikasi HP memicu `tab_switch`, grace heartbeat 90 dtk —
    >   terdokumentasi penuh di **`skills/pc_lockdown.md`** (baru).
    >   ⚠️ Gate & modal TIDAK menampilkan angka pelanggaran (Catatan № 25);
    >   deteksi tetap senyap tanpa toast baru (Catatan № 28c).
    >   ⚠️ Jangan kirim request pelanggaran sendiri dari `fullscreen.js` —
    >   semua lewat `guard.record()` supaya satu antrean/throttle (Catatan № 24).
    >   Berkas: `fullscreen.js` (baru) · `shortcuts.js` (baru, fungsi murni
    >   untuk `node --test`) · `guard.js` · `guard-queue.js` (komentar) ·
    >   `room.js` · `room.blade.php` · `resources/css/app.css` ·
    >   `app/Http/Middleware/SendSecurityHeaders.php` (baru) ·
    >   `app/Enums/ViolationType.php` · `bootstrap/app.php` · `prd.md` § 2B ·
    >   `skills/anti_cheat.md` · `skills/pc_lockdown.md` (baru).
    >   Test: `tests/Unit/EnumTest.php` (enum bobot 0) ·
    >   `tests/js/exam-logic.test.mjs` (`shortcuts.js` + drain 10 jenis) ·
    >   `tests/Browser/StudentExamFlowTest.php` +
    >   `StudentPagesResponsiveTest.php` (tutup gerbang via dataset
    >   `fullscreenGate` sebelum interaksi).

## 8. Additional Features

- [x] ✅ 8.1 Ekspor rekap nilai ke Excel/CSV — _Fase 3 (PRD)_ `[Selesai 3B]`

    > **Formatnya CSV, bukan `.xlsx`.** Pustaka spreadsheet baru (PhpSpreadsheet,
    > OpenSpout) adalah dependensi besar untuk satu tombol, sedangkan yang
    > dibutuhkan guru sebenarnya adalah angka yang bisa dibuka di
    > Excel/Numbers/Google
    > Sheets. `fputcsv` + BOM UTF-8 + pemisah koma (RFC 4180, dengan
    > `escape: ''` eksplisit) + `Content-Disposition: attachment` sudah memenuhi
    > itu. Sel juga disanitasi
    > dari CSV injection (`= + - @` di awal sel diberi awalan `'`), karena
    > teks jawaban siswa ikut masuk ke file.
    > ⚠️ Pemisah **`;` → `,`** (Catatan Teknis № 27). Semicolon adalah default
    > _lokal_ Excel ID, bukan standar; memakainya membuat file tidak bisa
    > dibuka benar oleh Excel EN/Numbers/Python/pandas. Kalau di satu mesin
    > kolom tetap menyatu, itu **Pengaturan Impor** lokal mesin itu yang
    > menentukannya — bukan format file-nya.
    > **Rekap (bukan cuma ekspor) ikut jadi.** Laporan tanpa layar rekap tidak
    > bisa dipakai untuk memutuskan remidial, jadi 8.1 menyelesaikan § 2F: halaman
    > rekap per ujian **dan** drilldown jawaban per siswa.
    >
    > - **`exams.passing_score` (KKM)** — kolom baru, `decimal(5,2)` **nullable
    >   tanpa default numerik**. KKM bersifat per-ujian, jadi default akan
    >   mengikat semua ujian lama ke angka tebakan; `null` dirender "Tanpa KKM"
    >   dan tidak pernah diam-diam jadi "Remidial".
    >   ⚠️ **KKM terkunci begitu ujian punya sesi.** Menaikkannya setelah nilai
    >   keluar akan mengubah Lulus → Remidial untuk siswa yang sudah mengikuti,
    >   jadi form menampilkan isian read-only + penjelasan, `UpdateExamRequest`
    >   menolak nilai yang diisi, dan `ExamManagementService::update()` melewatinya.
    > - **`ResultStatus` (enum baru)** — satu-satunya tempat aturan status rekap:
    >   `NotGraded` → `AwaitingManual` → `NoKkm` → `Lulus`/`Remidial`, urutan ini
    >   sengaja dan tidak boleh ditukar. Konsekuensi yang harus diingat:
    >   **soal uraian yang belum dinilai membuat status selalu "Perlu Dinilai
    >   Manual"**, apa pun persentasenya — Lulus/Remidial baru mungkin kalau
    >   paketnya tidak punya uraian, atau setelah penilaian manual (sub-tahap
    >   berikutnya). Manual scoring uraian sengaja DITUNDAH: halaman rekap
    >   menandai "Perlu Dinilai Manual", tanpa form input nilai.
    > - **Pembagi persentase = `max_score` (seluruh paket)**, bukan poin yang
    >   sudah dinilai — kalau tidak, unanswered akan terlihat menambah nilai.
    > - **Dua bug yang ditemukan saat verifikasi langsung (bukan oleh test):**
    >     1. `AVG(score / max_score * 100)` mengembalikan **0** di MariaDB —
    >        pembagian bulat pada `decimal / decimal`. Rata-rata kelas tampil
    >        0% padahal ada nilai. Diperbaiki dengan literal desimal
    >        `score * 100.0 / NULLIF(max_score, 0)` + `withCount` per sesi.
    >     2. `rtrim(number_format($n, 0, ',', ''), '0')` untuk format poin
    >        memakan nol di akhir bilangan bulat: skor **10 tampil "1 poin"**,
    >        100 tampil "1 poin". Angka yang paling menyesatkan justru untuk
    >        hitungan remidial. Diganti helper tunggal `App\Support\Poin::format()`
    >        (koma desimal, titik ribuan, nol di akhir bilangan utuh) dan diuji
    >        langsung di `tests/Unit/PoinTest.php`.
    >        Plus satu bug model yang baru terlihat di drilldown: `is_correct` di-cast
    >        `boolean`, jadi **NULL terbaca `false`** di level model — soal uraian yang
    >        belum dinilai tampil sebagai "Salah". Ditambah `StudentAnswer::isGraded()`
    >        yang membaca nilai mentah, dipakai view rekap.
    >        Berkas: `app/Enums/ResultStatus.php` (baru) ·
    >        `app/Services/ReportService.php` (baru) · `app/Support/Poin.php` (baru) ·
    >        `app/Http/Controllers/ReportController.php` (baru) ·
    >        `database/migrations/2026_10_02_000001_add_passing_score_to_exams_table.php`
    >        (baru) · `resources/views/reports/{index,show,session}.blade.php` (baru) ·
    >        `routes/web.php` · `app/Models/Exam.php` · `app/Models/StudentAnswer.php` ·
    >        `app/Services/ExamManagementService.php` ·
    >        `app/Http/Requests/Exam/{StoreExamRequest,UpdateExamRequest}.php` ·
    >        `resources/views/exams/form.blade.php` · `resources/views/partials/topbar.blade.php`
    >        (`id="app-topbar"` sebagai hook cetak) · `resources/css/app.css` ·
    >        `tests/Feature/Exam/ExamReportTest.php` (baru, 22 test) ·
    >        `tests/Feature/Exam/ExamCrudTest.php` (+5 test KKM) · `tests/Unit/PoinTest.php`
    >        (baru).
    >        Catatan cetak: `resources/css/app.css` membungkus blok `.dark` di
    >        `@media screen` sehingga token cetak selalu memakai token terang (tanpa
    >        daftar warna ganda), lalu `@media print` menyembunyikan `#app-sidebar`,
    >        `#app-topbar`, dan `[data-print="hide"]` serta memberi
    >        `print-color-adjust: exact` pada `[data-print="keep"]`.

- [x] ✅ 8.2 Laporan & visualisasi pelanggaran — _Fase 3 (PRD)_ — **selesai 2026-10-04**

    > Satu halaman laporan untuk **guru + admin** di `reports/violations`, bukan
    > role `pengawas` baru: PRD tidak pernah menyebut role itu, dan menambahnya
    > berarti satu paket (role, permission, halaman login, policy) lagi tanpa
    > perlu. Menu "Pengawasan" di sidebar dipecah dua supaya tidak ada lagi satu
    > entri yang mencampur rekap nilai dengan laporan pelanggaran.
    >
    > **Tampilan.** Empat `x-stat` (Total Pelanggaran, Sesi Bermasalah, Di Ambang
    > Batas, Jenis Paling Sering), tabel rincian per jenis, tabel sesi bermasalah,
    > dan riwayat kejadian (50 per halaman). **Tidak ada grafik** —
    > `DESIGN_SYSTEM.md` § 12 "Monitoring Ujian" menetapkan kartu + tabel
    > peserta dan tidak menyebut grafik sama sekali, jadi kata "visualisasi" di
    > PRD dibaca sebagai angka besar + persentase per jenis, bukan chart. Tidak
    > ada komponen meter/persen baru, jadi `DESIGN_SYSTEM.md` tidak perlu diubah.
    >
    > **Angka dihitung ulang dari tabel `violations`**, bukan dibaca dari
    > `exam_sessions.violation_count` (Catatan Teknis № 46). Berlaku untuk
    > `reports/violations` DAN drilldown `reports/sessions/{id}`, jadi dua
    > halaman itu tidak mungkin saling bertentangan.
    >
    > **Filter.** `exam` + `q` mempersempit semua; `type` hanya menyaring riwayat
    > historis — kartu dan rincian per jenis tetap utuh supaya halaman ini tetap
    > berfungsi sebagai gambaran keseluruhan. Filter yang tidak dikenal DIBUANG
    > lalu diberi peringatan, bukan ditolak 422 (Catatan Teknis № 47).
    >
    > **Berkas.** `app/Services/ViolationReportService.php` (baru) ·
    > `app/Http/Requests/Report/ViolationReportRequest.php` (baru) ·
    > `app/Enums/ViolationType.php` (`countedValues()`) ·
    > `app/Http/Controllers/ReportController.php` (`violations()`, `showSession()`) ·
    > `routes/web.php` · `resources/views/reports/violations.blade.php` (baru) ·
    > `resources/views/reports/session.blade.php` ·
    > `resources/views/reports/index.blade.php` ·
    > `resources/views/partials/sidebar.blade.php` ·
    > `resources/views/components/stat.blade.php` (hook `data-stat-*`) ·
    > `resources/views/components/input.blade.php` (prop `value` opsional) ·
    > `tests/Feature/Exam/ViolationReportTest.php` (baru, 33 test) ·
    > `tests/Unit/EnumTest.php` (1 test) · `tests/Feature/Exam/ExamReportTest.php` ·
    > `tests/Feature/Exam/ExamEntryTest.php`.
    >
    > Nol perubahan pada skema, migrasi, `.env`, logika auto-grading, dan logika
    > keamanan ruang ujian.

- [x] ✅ 8.3 Impor masal akun siswa/guru — _Fase 4 (PRD)_

    > **TUNTAS 2026-10-06 — Tahap 1 (CSV) dan Tahap 2 (`.xlsx`) sama-sama
    > selesai.** Detail lengkap ada di sub-tahap "## 8.3 — Impor Massal" di
    > bawah.
    >
    > - **Tahap 1 — CSV ✅ (2026-10-05).** Nol dependensi baru, cukup `fgetcsv`,
    >   patuh aturan stack. Alur **pratinjau + validasi per baris + pilih baris +
    >   simpan**, bukan insert langsung. 30 test baru.
    > - **Tahap 2 — `.xlsx`/`.xlsm` ✅ (2026-10-06).** Pengecualian aturan stack
    >   **sudah diberikan**; `phpoffice/phpspreadsheet` ^5.10 + `ext-gd`. Satu
    >   parser baru di belakang `BulkUserParser` yang sama, jadi kedua Form
    >   Request **tidak perlu disentuh sama sekali** — dan memang tidak.
    >   25 test baru; suite penuh **500 hijau / 1920 assertion**.
    > - **Format lawas `.xls` sengaja ditolak** dengan pesan yang menyuruh
    >   menyimpan ulang dari Excel, bukan galat pustaka.
    >
    > **Perluasan kapasitas ✅ (2026-10-06): 500 → 5.000 baris.** Batas
    > `MAX_ROWS` = 5000, `MAX_KILOBYTES` = 4096; pratinjau terpaginasi
    > (100/halaman) + filter status & pencarian; pilihan lintas halaman dikirim
    > sebagai satu field `rows_compact` (rentang), di-ekspansi di
    > `ImportUserStoreRequest::prepareForValidation()`; hash sandi sekali per
    > batch; `.xlsx` dibaca dua-pass (probe header → bound `header+MAX_ROWS+1`)
    > dengan `readDataOnly`. 9 test baru; suite penuh **526 hijau / 2054
    > assertion**. Lihat Catatan Teknis № 61.
    >
    > Prasyarat yang sudah ada: `users` (8.4) **dan** `subjects` (8.5) **selesai**.

- [x] ✅ 8.4 Kelola Pengguna (dasbor admin) — _Fase 4 (PRD § 2H)_

    > **Selesai 2026-10-04.** Detail lengkap ada di sub-tahap
    > "## 8.4 — Kelola Pengguna" di bawah. Ringkas: daftar + pencarian
    > (nama/NIS) + filter peran & status, tambah/ubah pengguna (kata sandi
    > awal), reset kata sandi oleh admin tanpa tahu sandi lama, dan "hapus"
    > sebagai **nonaktifkan** (`users.is_active`) supaya riwayat nilai &
    > pelanggaran tetap utuh. Admin tidak bisa menonaktifkan dirinya sendiri.
    > 17 test baru; suite penuh 411 hijau.
    >
    > **Riwayat perencanaan (dipertahankan):** item ini tidak pernah ada di
    > tasklist, padahal PRD § 2H memintanya eksplisit: "Dasbor admin untuk
    > menambah, mengedit, atau me-reset kata sandi pengguna." Dua bagian dari
    > satu section PRD itu terpisah statusnya: bullet kedua sudah bernomor
    > (8.3), bullet ketiga tidak — sebabnya 8.3 tidak bisa dikerjakan sendiri.
    >
    > Lingkup yang diminta PRD, dan tidak lebih:
    >
    > - Daftar pengguna dengan pencarian (nama / NIS) dan filter peran.
    > - Tambah pengguna baru (siswa atau guru) dengan kata sandi awal.
    > - Edit nama, NIS, email, dan peran.
    > - **Reset kata sandi** oleh admin tanpa mengetahui password lama.
    > - Hapus: preferably nonaktifkan, bukan hard delete, karena `users` sudah
    >   direferensikan `exam_sessions`, `questions`, dan `exams.created_by`.
    >   Soft delete (atau kolom status) lebih aman. **Putusan (2026-10-04):
    >   kolom `is_active` boolean, BUKAN soft delete** — alasan lengkap di
    >   sub-tahap. Soft delete membuat `session->user` menjadi null dan semua
    >   laporan harus diubah ke `withTrashed()`; kolom status tidak.
    >
    > Sisi yang harus dijaga: peran `admin` tidak boleh bisa mencabut aksesnya
    > sendiri (dijaga `UserPolicy::deactivate`), dan NIS harus unik (sudah ada
    > di `users.username`).

- [x] ✅ 8.5 CRUD Mata Pelajaran — _Fase 4 (PRD, kebutuhan deployment)_

    > **Selesai 2026-10-05.** Detail lengkap ada di sub-tahap
    > "## 8.5 — CRUD Mata Pelajaran" di bawah. Ringkas: daftar + pencarian
    > (nama/kode), tambah, ubah, dan hapus **hanya kalau belum terpakai** soal
    > atau ujian. Halaman **Admin saja**; `subjects.*` menggantikan
    > `Route::view(..., 'coming-soon')`.
    >
    > Tiga keputusan yang dikunci (dipilih 2026-10-05):
    >
    > 1. **Hapus = hard delete, hanya saat belum terpakai.** Bukan soft delete
    >    dan bukan status, jadi **tanpa migrasi**. Alasannya: kolom status akan
    >    membuat dropdown Bank Soal & Kelola Ujian ikut menawarkan mapel
    >    nonaktif kecuali semua query diubah, sementara mapel belum terpakai
    >    tidak punya data yang perlu dilindungi.
    > 2. **Halaman Admin saja.** Guru memakai mapel lewat dropdown di Bank Soal
    >    & Kelola Ujian, jadi tidak pernah butuh halaman ini.
    > 3. **`code` dinormalisasi huruf besar + trim** (`SubjectCode::normalize`),
    >    sehingga `unique('subjects','code')` tidak bisa ditipu "mtk" vs "MTK".
    >
    > **Bukan permintaan PRD.** PRD tidak pernah menyebut manajemen mata
    > pelajaran; ia hanya menyebut `subjects` sebagai tabel (PRD § 3) dan
    > menyuruh seeder membuat "Subject contoh" (PRD § 4). Yang membuat item ini
    > perlu adalah konsekuensi yang sudah terverifikasi:
    >
    > - `app/Models/Subject.php` dan relasinya sudah lengkap.
    > - `resources/views/exams/form.blade.php:82` mengisi dropdown mapel dari
    >   database, bukan dari daftar hardcode.
    > - Tapi rutenya masih `Route::view('subjects', 'coming-soon')`, jadi
    >   **tidak ada cara membuat mapel dari aplikasi**.
    >
    > Akibatnya: instalasi segar yang tidak menjalankan seeder demo tidak bisa
    > membuat ujian sama sekali, karena tidak ada mapel untuk dipilih. Daftar
    > demo di `prd.md` § 4 karena itu bukan opsional.

- [x] ✅ 8.6 Ganti Kata Sandi & Pemulihan Akun — _Fase 4 (PRD § 2H)_
    > **Selesai 2026-10-06.** Detail lengkap ada di sub-tahap
    > "## 8.6 — Ganti Kata Sandi & Pemulihan Akun" di bawah. Ringkas: form
    > **Ganti Kata Sandi** untuk semua peran di `/account/password`, penanda
    > `users.must_change_password` + middleware `password.changed` yang
    > menahan seluruh halaman (HTML → redirect, JSON → 403) sampai sandi
    > diganti sendiri, serta halaman **Lupa Kata Sandi?** yang tanpa form apa
    > pun. 17 test baru. Lihat **Catatan Teknis № 60**.
    >
    > **Kenapa item ini ada dan tidak ada di PRD versi awal:** 8.3 (impor
    > massal) membuat 500 akun berbagi SATU kata sandi, sementara 8.4 hanya
    > menyediakan ganti sandi dari sisi admin. Titik eksploitasi terakhirnya
    > sederhana dan sudah dipastikan: NIS/NIP tercetak di kartu dan dibagikan
    > di kelas, daftarnya tidak dirahasiakan, jadi siapa pun yang bisa membaca
    > satu daftar kelas bisa masuk sebagai siswa lain — dan "ujian digital
    > aman" hanya berarti sedikit kalau begitu. Celahnya bukan bug, melainkan
    > ketiadaan: tidak ada satu pun kode yang mengizinkan pemilik akun
    > mengganti sandinya sendiri.
    >
    > **Bukan permintaan baru, tapi penutup lingkaran yang belum selesai.**
    > PRD § 2H sudah meminta "reset kata sandi" dan "autentikasi aman";
    > bagian yang kurang adalah kelanjutan logis keduanya. Karena itu
    > `prd.md` § 2H diberi SATU bullet baru (bukan dirombak), dan seluruh
    > keputusan teknisnya dicatat di № 60.
    >
    > **Tiga jalur diuji, satu per peran:**
    >
    > - Admin membuat akun → `must_change_password = true`.
    > - Admin mereset sandi → `true` lagi (reset tidak bisa dipakai sebagai
    >   pintu belakang untuk melewati kewajiban ganti sandi).
    > - Impor massal CSV/XLSX → `true` untuk seluruh baris.
    >
    > **Dua jalur yang sengaja tidak dibuat:**
    >
    > - **Reset lewat email.** `MAIL_MAILER=log` (link tidak pernah terkirim)
    >   dan kolom `email` nullable karena template impor tidak memintanya.
    >   Membangun form yang tidak akan pernah menghasilkan email adalah
    >   menipu pengguna.
    > - **Form "NIS/NIP + email" apa pun.** Balasan berbeda untuk akun yang
    >   ada dan yang tidak ada = account enumeration. Halaman `forgot-password`
    >   karena itu murni penjelasan jalur resmi, dan test-nya menuntut
    >   tidak adanya `<form` sama sekali.

## 9. System Automation & Enforcement

- [x] ✅ 9.1 Auto-submit paksa (batas pelanggaran / waktu habis) — _Fase 1 (PRD)_
    > **Waktu habis: ✅ (1A).** Middleware `exam.active` menutup sesi paksa
    > begitu `now() > deadline`, dan setiap request berikutnya 403/409.
    > **Batas pelanggaran: ✅ sebagai penghitung, ⛔ sebagai pemicu.** 1A
    > masih menutup sesi saat `violation_count` menyentuh `max_violations`;
    > **1B2 menghapus pemicunya** (lihat 5.5 dan Catatan Teknis № 19). Yang
    > tersisa sekarang: counter naik, sesi **tidak pernah** tertutup, dan
    > `exams.max_violations` berubah peran menjadi **ambang tanda merah** di
    > laporan pengawas (Fase 3) — tanpa perlu migrasi.
    > **Client diam: ✅ (1C).** `ExamSessionService::closeIdleSessions()` menutup
    > sesi `ongoing` yang `last_heartbeat_at`-nya lebih tua dari
    > `HEARTBEAT_GRACE_SECONDS` (90 dtk — Catatan № 30). Dipanggil dari command
    > terjadwal `exam:enforce-idle` (everyMinute, `withoutOverlapping`, butuh
    > cron di produksi) **dan** lazy-close di halaman daftar ujian siswa
    > (`EntryController@index`, jaring pengaman saat cron belum terpasang).
    > Query sengaja tidak menyentuh sesi final maupun yang `deadline`-nya
    > lewat (domain 1A). Sesi `last_heartbeat_at` null dianggap mati
    > (konsisten dengan `isClientAlive()`).
    > ⚠️ Konsekuensi yang harus diingat: `max_violations` kini **tidak membatasi
    > apa pun yang bisa dilihat siswa**, dan field `remaining_violations` masih
    > dikirim di `state()` untuk kebutuhan Fase 3 — ruang ujian sengaja tidak
    > merendernya (ada test yang mengunci itu).
    > Berkas: `app/Services/ExamSessionService.php` · `app/Models/ExamSession.php`
    > · `routes/console.php` · `app/Http/Controllers/Exam/EntryController.php`
    > · `tests/Feature/Exam/ExamIdleEnforcementTest.php` (baru, 10 test).
- [x] ✅ 9.2 Sanitasi teks hasil import Word — _Fase 2 (PRD)_
    > **2C** — lihat bagian `## 2C — Import Word (Sub-tahap, Selesai)`.
    > Setiap teks ekstraksi (teks soal maupun opsi) dilewatkan
    > `HtmlSanitizer::sanitize()` — mandate `strip_tags` dari
    > `skills/docx_question_import.md`; entitas hasil-escape reader PhpWord
    > dikembalikan dulu agar markup mentah (mis. `<script>`) benar-benar
    > disaring (diuji, lihat Catatan Teknis № 33).
- [x] ✅ 9.3 Model ARP violations dengan bobot `[Mudah]`
    > `app/Enums/ViolationType.php` — `weight()`/`countsTowardLimit()`
    > Pelanggaran ringan (klik kanan/copy/paste) dicatat tapi tidak memicu auto-submit

## 10. Final Polish & Bug Fixes

- [x] ✅ 10.1 Unit & feature test suite `[Sedang]`

    > `tests/Unit/EnumTest.php` · `tests/Unit/ViteFontsTest.php`
    > `tests/Feature/Auth/LoginTest.php`
    > `tests/Feature/RoleAccessTest.php` (termasuk regresi direktif `@role`)
    > `tests/Feature/ExamSessionTest.php`
    > `tests/Feature/Exam/ExamApiTest.php` (21 test) — auto-save, isolasi antar
    > siswa, penolakan setelah deadline, 409 saat sesi final, bobot pelanggaran,
    > kontrak middleware, belum login, role non-siswa, **uraian 2.000 karakter**,
    > **label 20 karakter yang bukan pilihan tetap ditolak**, **counter tidak naik
    > untuk bobot 0**, **3 pelanggaran berbobot 1 tidak lagi menutup sesi**
    > `tests/Feature/Exam/ExamSessionStartTest.php` (12 test) — deadline terkunci,
    > `start()` idempoten, `option_map` bukan permutasi identitas, urutan soal diacak,
    > soal essay, ability policy `join`
    > `tests/Feature/Exam/ExamEntryTest.php` (29 test) — token salah / kurang dari
    > 6 karakter / huruf kecil dinormalisasi / ujian ditutup ditolak, `start()` idempoten,
    > middleware rantai(start) utuh, throttle ke-11 = 429, **kunci jawaban & sentinal
    > `category` tidak bocor ke HTML**, teks soal ter-escape, urutan opsi sesuai
    > `option_map`, soal di luar paket tidak dirender, redirect (bukan 403) untuk
    > sesi milik orang / sesi final / waktu habis, meta CSRF ada, **blok
    > `#exam-config` + hook DOM auto-save**, **sisa batas pelanggaran tidak
    > ditampilkan**, **soal uraian → `textarea` (bukan radio)**, **batas
    > 2.000 karakter identik di server dan di `maxlength`**
    > `tests/js/exam-logic.test.mjs` (10 test) — `formatRemaining()` ·
    > `shouldCorrect()` (termasuk kasus `NaN`) · `backoffDelay()` (termasuk
    > `Retry-After`). Runner `node --test`, nol dependency.
    > **99 test / 488 assertion PHP + 10 test JS — hijau** → sesudah sub-tahap 2A:
    > **145 test / 626 assertion PHP**, `node --test` 24 hijau, `pint` 91 file
    > bersih, `npm run build` OK (lihat bagian `## 2A — Bank Soal`).

- [x] ✅ 10.2 Gaya kode sesuai PSR-12 via Pint `[Mudah]`

    > 82 file — `vendor/bin/pint --test` PASS

- [x] ✅ 10.3 Migrasi & seeder terverifikasi pada database MySQL `[Sedang]`

    > 12 migration + 5 seeder berhasil jalan, 5 user + 3 subject + 1 ujian terisi
    > **1B2 menambah 3 soal uraian** ke `ExamSeeder` (lihat Catatan Teknis № 26):
    > paket demo sekarang **9 soal = 6 pilihan ganda + 3 uraian**, tetap 10 poin
    > per soal. `options_json` dan `correct_answer` soal uraian **wajib `null`** —
    > kalau `options_json` terisi, `option_map` ikut ter-_expand_ dan auto-save
    > akan memperlakukan jawaban bebas sebagai label pilihan (gejala 422 yang
    > sangat membingungkan).

- [x] ✅ 10.4 Verifikasi matriks RBAC end-to-end via HTTP `[Sedang]`

    > Admin 6/6 modul · Guru 5/6 (403 di `/users`) · Siswa 1/7 (403 di semua modul internal)
    > **Fase 1A menambah:** siswa lain 403 di sesi milik orang · guru 403 di endpoint
    > ujian · belum login 401 · tanpa token CSRF 419 · label ilegal & soal luar paket 422 ·
    > deadline habis 403 + sesi jadi `auto_submitted` · batas pelanggaran memicu
    > `auto_submitted` lalu semua request berikutnya 409
    > **Fase 1B1 menambah (33 pemeriksaan, semua hijau):** halaman daftar ujian tidak
    > punya tombol "Mulai Ujian" · ujian belum dibuka tidak tampil · token `demo01`
    > (huruf kecil + spasi) tetap masuk · 6 blok soal + 6 tombol grid + 24 radio
    > ter-render _(angka ini dari saat seed masih 6 pilihan ganda saja; setelah
    > 1B2 paket demo jadi 9 soal)_ · `correct_answer` / `is_correct` / `score` / `option_map` /
    > `ip_address` / `user_agent` / token ujian **tidak ada** di HTML · sesi milik
    > siswa lain dan sesi lewat deadline → `redirect` + flash, bukan 403 · guest →
    > `/login` · statistik dasbor siswa berubah nyata antara siswa yang sudah punya
    > sesi dan yang belum (`ExamSessionService` dipakai langsung untuk memaksa
    > deadline lewat agar cabang `auto_submitted` bisa diuji di HTTP nyata)
    > **Fase 1B2 menambah (78–79 pemeriksaan, 3× berturut-turut semua hijau):** 9 blok
    > soal = 6 pilihan ganda + 3 uraian · pilihan ganda punya 4 opsi di-_expand_ ·
    > uraian tidak punya satu pun `data-label` dan punya `maxlength="2000"` ·
    > `#exam-config` JSON valid dengan 3 path endpoint dari `route()` · badge
    > Terjawab punya hook · "Sisa batas pelanggaran" tidak tampil · auto-save
    > pilihan ganda memakai **label yang tampil** (bukan label asli) · uraian
    > 1.139 karakter diterima dan tersimpan sebagai ragu-ragu · label 20 karakter
    > di luar peta dan label di luar A–D sama-sama ditolak 422 · **soal di posisi 1
    > setelah shuffle tidak mencampur radio dan textarea** · 3 pelanggaran berbobot 1
    > → sesi tetap `ongoing` + counter naik + jatah turun · 4 pelanggaran berbobot 0
    > → counter tetap · auto-save tetap 200 setelah 3 pelanggaran · heartbeat 200
    > dan mengirim sisa waktu · submit → `submitted` tanpa `correct_answer`/`score`
    > · permintaan HTML setelah submit → redirect ke daftar · auto-save setelah
    > submit → 409 · **limiter 429 muncul tepat di permintaan ke-31 dan menyertakan
    > `Retry-After`**
    > ⚠️ Catatan methodology: skrip verifikasi **tidak idempoten** dan limiter
    > `exam-poll` dihitung per pengguna — tiap ronde verifikasi harus memakai siswa
    > berbeda (24001/24002/24003) atau jeda 65 detik, kalau tidak ronde kedua
    > akan kena 429 bukan karena aplikasinya salah. Jumlah pemeriksaan juga
    > bergerak 78 ↔ 79 tergantung cabang mana yang diambil untuk soal posisi 1.

- [x] ✅ 10.5 Fix: `ViteFonts` crash saat `npm run dev` aktif `[Mudah]`

    > Gejala: `ErrorException Undefined array key "file"` di `ViteFonts.php:45`
    > `tests/Unit/ViteFontsTest.php` (6 test) mereproduksi kedua bentuk manifest
    > Verifikasi live: 4 preload + 1 inline `<style>` ter-render, font URL HTTP 200

- [x] ✅ 10.6 Pengujian E2E siswa menjawab sampai nilai keluar — _Fase 3 (PRD)_

    > **Putusan (2026-10-04): `laravel/dusk` (Composer).** E2E berarti browser
    > sungguhan, bukan sebutan lain untuk test yang memanggil HTTP handler.
    > Terpasang **v8.7.0**, suite `Tests\Browser` (opt-in, TIDAK masuk pipeline
    > wajib). ChromeDriver 154 di `vendor/laravel/dusk/bin/chromedriver-win.exe`
    > (unduhan `dusk:install` gagal karena cURL 60/SSL, dipasang manual).
    >
    > Yang dibuktikan, semuanya lewat browser sungguhan:
    >
    > 1. `SmokeTest` (2 test) — login dirender, middleware tamu bekerja.
    > 2. `StudentExamFlowTest::test_siswa_menjawab_soal_dan_nilainya_muncul_di_rekap_guru`
    >    — login FORM sungguhan (`24001`/`password`), token `ABC123`, ruang
    >    ujian, klik radio → `change` → `POST /answer` → `data-answered="true"`
    >    dikonfirmasi server, Kumpulkan → modal → `flushPending()` → `POST /submit`,
    >    auto-grading (10/20 = 50,0%), lalu rekap guru menampilkan `Ani Siswa`
    >    dan `50,0%`. **Ini eksekusi pertama 74 KB JS ruang ujian.**
    > 3. `StudentExamFlowTest::test_perpindahan_tab_dicatat_sebagai_pelanggaran_bobot_satu`
    >    — `visibilitychange` sungguhan menghasilkan baris `violations`
    >    `tab_switch`; `violation_count` dicocokkan dengan hitung ulang dari tabel.
    >
    > Infrastruktur: `tests/DuskTestCase.php` menyalakan ChromeDriver di
    > `#[BeforeClass] prepare()`; `tests/Browser/Concerns/StartsServer.php`
    > menyalakan `php artisan serve --env=dusk.local` di port dari
    > `config('app.url')` (**8125**, bukan 8000 milik dev server). Database
    > terpisah `database/dusk/dusk.sqlite`; `DatabaseTruncation`, bukan
    > `RefreshDatabase` (server HTTP proses terpisah → migrasi di `prepare()`
    > tidak boleh, facade belum boot). Konfigurasi `phpunit.dusk.xml` dan
    > `.env.dusk.local`.
    >
    > Pelanggaran bobot 1 yang dipicu ChromeDriver **disengaja dan diassert**,
    > bukan ditutupi `withoutMiddleware()` — itu perilaku produksi yang benar.
    >
    > Konsekuensi yang tetap dicatat sebagai hutang teknis: dependensi Composer
    > di luar aturan stack, unduhan Chrome/driver di mesin ini, dan `npm run
build` (manifest Vite, `public/hot` harus tidak ada) jadi prasyarat.
    > Karena itu Dusk tetap suite opt-in.
    >
    > File: `tests/DuskTestCase.php`, `tests/Browser/Concerns/StartsServer.php`,
    > `tests/Browser/SmokeTest.php`, `tests/Browser/StudentExamFlowTest.php`,
    > `phpunit.dusk.xml`, `.env.dusk.local`. Verifikasi: `php artisan dusk`
    > → **4 test / 26 assertion PASS**; `php artisan test` tetap
    > **392 test / 1566 assertion PASS**; `pint --test` 4 file PASS.

- [x] ✅ 10.7 Pengecekan responsivitas antarmuka — _Fase 4 (PRD)_
    > **Ronde ini: halaman siswa saja** (dasbor, daftar ujian, ruang ujian).
    > Halaman internal (bank soal, kelola ujian, laporan, admin) menyusul di
    > ronde lain; scope dipersempit karena justru di ponsel-lah halaman siswa
    > benar-benar dibuka, dan ruang ujian adalah yang paling tidak boleh gagal.
    >
    > **Diukur, bukan dibaca.** Membaca kelas Tailwind tidak membuktikan apa
    > pun soal § 23: yang harus benar adalah HASIL hitungan CSS. Karena itu
    > semua pengukuran lewat Dusk sungguhan di viewport 375/768/1440px.
    >
    > **Viewport disetel lewat CDP, bukan `resize()`** — jendela Chrome punya
    > lebar MINIMUM (terukur 489px di mesin ini), jadi `resize(375)` mentok di
    > 489px dan berlaku asinkron sehingga bisa menimpa override berikutnya.
    > `Emulation.setDeviceMetricsOverride` (via `ChromeDevToolsDriver`) bekerja
    > di tingkat Halaman: hasilnya persis yang diminta dan bertahan melewati
    > navigasi. Kalau tetap meleset, test GAGAL dengan angka sebenarnya —
    > bukan hijau sambil mengukur lebar yang salah. Lihat Catatan Teknis № 57.
    >
    > **Bug nyata yang ketemu dan diperbaiki:** header ruang ujian tidak
    > sticky, jadi timer ikut ter-scroll keluar layar (`top = -138px` di
    > 375px) — melanggar § 23 "Timer must remain visible". Header kini
    > `sticky top-0 z-20`. Efek sampingnya: panel "Daftar Nomor Soal" di layar
    > besar harus turun dari `lg:top-6` → `lg:top-28` supaya tidak tersembunyi
    > di bawah header yang kini opaque. Footer (sebelumnya/berikutnya/
    > Kumpulkan) sengaja TIDAK dibuat sticky: ronde keamanan ujian berikutnya
    > akan menambah jenis soal & tombol, jadi menguncinya sekarang mengubah
    > target ketuk tanpa masukan produk.
    >
    > File: `tests/Browser/Concerns/InteractsWithViewport.php` (baru — satu
    > `probe()` JS sebagai sumber tunggal angka; `atViewport`/`atMobileViewport`/
    > `atTabletViewport`/`atDesktopViewport`; `assertNoHorizontalOverflow`,
    > `assertTapTargetHeight`, `assertStaysInViewportWhileScrolled`),
    > `tests/Browser/StudentPagesResponsiveTest.php` (baru — 9 test),
    > `resources/views/components/layouts/exam.blade.php` (header sticky),
    > `resources/views/exam/room.blade.php` (offset aside).
    > Verifikasi: `php artisan dusk` → **4 smoke/flow + 9 responsiv = 13 test
    > PASS**; `php artisan test` **466 hijau / 1798 assertion**;
    > `pint --test` 155 file bersih; `npm run build` OK. Ketiga assertion
    > dibuktikan tidak hijau-palsu dengan menyuntikkan overflow 2000px,
    > melepas `sticky`, dan mengembalikan `lg:top-6` — ketiganya gagal seperti
    > seharusnya.

---

## Akun Demo (`php artisan db:seed`)

| Username                    | Peran                   | Kata sandi |
| --------------------------- | ----------------------- | ---------- |
| `admin`                     | Administrator           | `password` |
| `guru`                      | Guru                    | `password` |
| `24001` · `24002` · `24003` | Siswa (X-A / X-A / X-B) | `password` |

Data ujian demo (`ExamSeeder`): 1 ujian **"Ujian Contoh Matematika"** — status
`ongoing`, token **`DEMO01`**, **9 soal = 6 pilihan ganda (3 MTK + 3 FIS) + 3
uraian**, 30 menit, 10 poin/soal, `max_violations` 3, `random_questions`
**aktif** + `random_options` **aktif**. Tabel `exam_sessions`,
`student_answers`, dan `violations` sengaja dikosongkan (termasuk auto-increment)
setiap akhir ronde verifikasi, agar ronde berikutnya mulai dari nol.

> ⚠️ `random_questions` aktif berarti urutan soal **berbeda tiap sesi**, dan
> soal uraian bisa mendarat di posisi mana saja — termasuk blok pertama. Ini
> justru bagus untuk menguji auto-save per-soal, tapi jangan pernah menulis
> pengujian yang bergantung pada soal tertentu ada di posisi tertentu.
>
> ⚠️ Ketidaksesuaian yang **sengaja dibiarkan**: judul ujian berbunyi
> "Ujian Contoh Matematika" dan `exams.subject_id` menunjuk MTK, padahal paketnya
> memuat soal FIS. Ini warisan Fase 0 dan tidak ada di ruang ujian — dibetulkan
> saat Fase 2 membangun Kelola Ujian (4.2), bukan sekarang.

> 5 seeder dijalankan berurutan dan **wajib** urutannya: `ExamSeeder` mengambil
> user `guru` dan subject `MTK`/`FIS` dari seeder sebelumnya (`firstOrFail`),
> jadi dipanggil paling akhir di `DatabaseSeeder`.

## Catatan Teknis Penting

1. **Server DB lokal = MariaDB 10.4.32 (XAMPP)**, bukan MySQL asli. Semua migration
   kompatibel, tapi saat deploy ke MySQL production sebaiknya uji ulang.
2. **`Middleware::alias()` di Laravel 13 menimpa, bukan merge.** Panggil **sekali
   saja** di `bootstrap/app.php`, karena `$this->customAliases = $aliases`.
3. **Tanpa `Gate::before` blanket-true.** Kalau dipakai, aturan pengaman seperti
   "Admin tidak boleh hapus akunnya sendiri" ikut terlewat.
4. **Randomisasi opsi harus persisten** (`student_answers.option_map` + `position`),
   kalau tidak nilai auto-grading bisa berubah setelah siswa reload.
5. **Font Inter di-self-host** oleh `laravel-vite-plugin`; plugin menulis manifest
   sendiri tanpa menyuntik ke HTML — jembatan ada di `app/Support/ViteFonts.php`.
6. **Border kartu memakai token `line` (#E5E7EB)**, bukan `surface` (#F3F4F6)
   yang nyaris tak terlihat di atas putih — tetap ramping ala design.md.
7. **Manifest font `laravel-vite-plugin` punya DUA bentuk yang tidak sama.**
   Build (`public/build/fonts-manifest.json`) memakai key `file`, sedangkan
   dev (`public/fonts-manifest.dev.json`) memakai key `url` + `style.inline`.
   `ViteFonts::href()` memeriksa keduanya dan melewati entri yang kosong —
   jangan pernah mengasumsikan `file` selalu ada, karena jalur dev baru
   muncul setelah `npm run dev` dijalankan.
8. **Smoke test hanya dalam mode build tidak cukup.** Bug № 10.5 lolos
   seluruh verifikasi Fase 0 karena `public/hot` belum ada, jadi hanya
   manifest build yang pernah tersentuh. Uji dua mode secara eksplisit.
9. **Roadmap PRD bukan urutan implementasi.** `prd.md` § 2 mengelompokkan
   fitur sebagai _bundel produk_, dan urutannya punya ketergantungan melingkar:
   Fase 1 butuh skema Fase 2, sedangkan RBAC ada di Fase 4 padahal tanpa
   RBAC tidak ada yang bisa login. Karena itu Fase 0 (fondasi) adalah layer
   tambahan yang **tidak ada di PRD** — jangan perlakukan § 2 sebagai urutan
   pengerjaan, dan jangan menulis ulang nomor fase PRD.
10. **Persentase progress harus dihitung, bukan diperkirakan.** Angka
    "22%" yang sempat tertulis di header tidak punya dasar — 36 dari 55 item
    sudah selesai sejak Fase 0 rampung. Kalau menulis persentase, hitung ulang
    dari checkbox, bukan dari kesan.
11. **Bulk `insert()`/lewat query builder MEMBYPASS cast Eloquent.**
    `StudentAnswer::insert($rows)` mengirim `option_map` mentah-mentah sebagai
    `array` → `Array to string conversion`. Bulk insert harus `json_encode()`
    manual (pakai `JSON_THROW_ON_ERROR`). Bug ini tertangkap hanya karena test
    benar-benar memanggil `start()` — bukan karena inspeksi kode.
12. **Carbon 3 `diffInSeconds()` mengembalikan nilai BERTANDA.**
    `now()->diffInSeconds($lalu, absolute: false)` bernilai **negatif**, jadi
    `max(0, ...)` menjadikannya `0` — artinya sesi yang sudah lama diam ikut
    terbaca "masih hidup". Selalu pakai `absolute: true` saat menghitung
    "seberapa lama sudah diam".
13. **Tidak ada `<meta name="csrf-token">` di view mana pun.** Form login tetap
    jalan karena `@csrf`, jadi gejalanya tidak terlihat sampai ada `fetch()`
    pertama: seluruh POST kena **419**. Endpoint di grup `web` justru _wajib_
    punya meta tag ini. Sekarang sudah ada di `layouts/app` dan `layouts/exam`.
    Meta ini adalah bagian dari kontrak API, bukan sekadar sugar frontend.
14. **Skeleton Laravel tidak datang dengan `<meta name="csrf-token">`, dan
    `RefreshDatabase` tidak mengujinya.** `ValidateCsrfToken` otomatis dilewati
    saat PHPUnit jalan, jadi tidak bisa diuji dengan memancing status 419.
    Yang bisa diuji (dan yang dikunci di `ExamApiTest`) adalah _stack middleware_
    route-nya: harus memuat `web` + `auth` + `role:siswa` + `exam.active` + throttle.
15. **Menyunting lewat skrip PowerShell bisa merusak baris lain** (index
    bergeser, karakter CJK membuat `edit` gagal mencocokkan). Setelah menyunting
    lewat PowerShell selalu jalankan `php -l` + `pint` sebelum lanjut.
    Berkas pemeriksa cepat: `%TEMP%\opencode\check-files.ps1`.
16. **`abort()` di middleware = halaman error untuk pengguna.** `exam.active`
    dipakai untuk dua jenis request: `fetch()` dan halaman. Kalau selalu
    `abort()`, siswa yang telat menekan tombol atau me-refresh setelah waktu
    habis melihat halaman error Laravel. Sekarang `deny()` memilih bentuk
    balasan dari path request: `api/*` → JSON, selain itu → `redirect` + flash.
    Satu gerbang, dua bentuk respons — jangan pecah jadi dua middleware.
17. **Daftar ujian yang tidak punya tombol "Mulai" itu disengaja.** Kalau ada
    tombol per baris, token berhenti jadi syarat akses dan PRD § 2E kehilangan
    makna. Ini keputusan yang mudah dilanggar "biarkan saja", jadi sekarang ada
    test string yang mengunci (`ExamEntryTest`).
18. **Tombol "Kumpulkan" sengaja `disabled` di 1B1.** Auto-save baru ada di
    1B2; tombol yang bisa diklik sekarang akan membuang seluruh jawaban yang
    sudah diketik siswa — itu data loss, bukan fitur. `resources/js/modal.js`
    (driver generik untuk `<x-modal>` yang tadinya tidak punya handler sama
    sekali) ikut ditunda ke 1B2, di titik yang sama saat tombolnya diaktifkan.
19. **Urutkan hashing fitur terhadap keputusan "server yang pegang bukti".**
    Opsi soal di-_expand_ di server (`StudentAnswer::displayOptions()`) supaya
    yang dikirim ke browser benar-benar hanya label + teks. Dan `displayOptions()`
    memakai `$options[$map[$label] ?? $label]`, sehingga soal yang dibuat
    sebelum pengacakan aktif tetap tampil utuh — jangan pakai indeks array
    langsung, itu akan memunculkan opsi kosong.
20. **`max:8` warisan 1A diam-diam mematikan seluruh soal uraian.**
    `SaveAnswerRequest` mewarisi batas 8 karakter dari key label pilihan ganda
    (`A`…`H`). Semua teks uraian pasti ditolak 422. Sekarang `max:2000`
    (`ESSAY_MAX_LENGTH` di `ExamSessionService`, dipakai juga oleh
    `normalizeAnswer()`), dan angka yang **sama** muncul di `maxlength`
    `<textarea>`. Ada test yang membandingkan keduanya: kalau `maxlength`
    lebih besar, siswa bisa mengetik 2.500 karakter lalu 422 — dan karena
    jawaban tidak pernah di-_revert_, teks itu tertahan di textarea sampai
    reload. Kalau lebih kecil, siswa diam-diam kehilangan karakter.
21. **Warna grid tidak boleh berubah sebelum server mengonfirmasi.** Percaya
    Optimistic UI untuk _isian_ (teks yang diketik) — mem-_revert_ isi textarea
    saat save gagal adalah sumber kehilangan jawaban yang nyata. Tapi warna
    grid bukan isian siswa: itu derivasi dari server, jadi ia hanya boleh
    berubah setelah reply. Selama request berjalan tombol grid cuma diredupkan
    (`.exam-nav-saving`). Konsekuensinya tidak ada jalur revert yang bisa salah.
22. **`JSON_UNESCAPED_SLASHES` itu disengaja, bukan kelalaian.** Tanpa flag itu
    setiap path endpoint terbaca `http:\/\/localhost:8000\/api\/...` sehingga
    test kontrak DOM tidak bisa mencocokkannya. `JSON_HEX_TAG|APOS|QUOT|AMP`
    tetap wajib — yang menutup `<` jadi `<` sehingga blok `<script>`
    tidak bisa diselundupkan keluar dari JSON.
23. **`exam-autosave` 60 → 120/menit.** Debounce uraian 500 ms berarti
    mengetik tanpa berhenti bisa mencapai 2 request/detik. Dengan batas 60,
    siswa yang sedang menulis cepat kena 429, dan `Retry-After` dari limiter
    per-menit menyuruhnya menunggu sampai jendela berikutnya (maks ~60 detik).
    Dampaknya bukan sekadar "tidak kesimpan": jawaban berikutnya ikut antre di
    rantai per-soal, dan `flushPending()` ikut menunggu saat siswa menekan
    Kumpulkan — memindahkan risiko kehilangan jawaban ke detik-detik akhir
    ujian. Endpoint ini murah (satu `UPDATE` by primary key), jadi liberal
    tidak berarti berbahaya.
24. **`exam-poll` (30/menit) dipakai BERSAMA oleh heartbeat dan violation.**
    Ini yang harus diingat sebelum nulis 1B3a: **jangan kirim satu
    `POST /violation` per event klik-kanan.** Siswa yang kesal karena klik
    kanannya diblokir bisa menghasilkan 30+ event dalam sem menit, dan
    setelahnya limiter diam-diam membuang sebagian log — laporan pengawas
    (Fase 3) jadi tidak bisa dipercaya, dan itu lebih buruk daripada
    hilangnya satu catatan. Solusi yang direncanakan: _throttle_ sisi client
    (paling sering 1 log per 3 detik per jenis) plus satu `sendBeacon` saat
    `pagehide` untuk log yang belum sempat terkirim. Heartbeat 3/menit memberi
    kelonggaran 10x, jadi anggaran nyata untuk log pelanggaran sebenarnya
    hanya ±27/menit.
25. **Blokir ringan = bobot 0, dicegah total, tidak pernah menutup sesi.**
    Ini hasil empat keputusan terpisah yang dari luar hanya terlihat sebagai satu
    konfigurasi: (a) angka "sisa batas pelanggaran" tidak ditampilkan ke
    siswa; (b) tidak ada toleransi kecurangan; (c) siswa tidak diberi tahu
    batas/jatah; (d) **tidak ada strike sama sekali**. Kalau blokir ringan ikut
    menaikkan counter, siswa bisa di-close di detik terakhir karena klik kanan —
    persis yang tidak diinginkan. "Toleransi nol" diwujudkan lewat
    **pemblokiran**, bukan lewat penghitungan.
26. **Koreksi faktual soal data demo: seed TIDAK punya soal uraian.** Catatan
    lama menyebut "3 dari 6 soal seed adalah uraian"; kenyataannya
    `ExamSeeder` membuat 6 soal 100% pilihan ganda. Akibatnya bug `max:8`
    **tidak bisa terpicu oleh data demo** — hanya oleh soal uraian yang dibuat
    guru (Fase 2), dan regresinya tetap di-cover test dengan fixture sendiri.
    Setelah 1B2, `ExamSeeder` punya **3 soal uraian** (MTK ×2 + FIS ×1) sehingga
    jalur `<textarea>` bisa dicoba manual lewat akun demo dan bisa diuji HTTP
    nyata. Konsekuensi yang ikut diambil: paket jadi **9 soal**, jadi frasa
    "3 dari 6" harus dibaca "**3 dari 9**".
27. **Migrasi UI ke `DESIGN_SYSTEM.md` (EduLock Navy) — `design.md` diarsipkan.**
    Sub-tahap 1B0 (UI-only, nol perubahan backend) mengganti sumber kebenaran
    visual: `design.md` → `design.legacy.md`, dan semua token di
    `resources/css/app.css` mengikuti `DESIGN_SYSTEM.md` § 2: sumbu baru
    `brand`/`brand-dark`/`brand-ink`/`page`; `tertiary` → `info`; `surface`
    → `muted`; `bg-surface` tidak lagi menjadi token (putih = `neutral`);
    `--color-primary` tetap **warna teks** `#1F2937`, bukan navy.
    Konvensi ruang ujian yang dikunci di dua tempat sekaligus
    (`room.blade.php` + `NAV_STATES` di `autosave.js`): terjawab =
    `border-brand bg-brand text-white`, ragu-ragu = warning, kosong = muted,
    opsi terpilih = `border-brand bg-brand/5`, ring soal aktif = `ring-brand`.
    Header ujian sekarang navy, jadi semua konten slot kontrolnya putih.
    Jangan pernah memakai `bg-surface`/`tertiary` lagi di markup atau JS
    (grep kedua nama itu harus hanya menemukan komentar di `app.css`).
28. **Deteksi bobot 1 (1B3b) dan DevTools: empat resolusi yang baru dikunci**
    saat menutup 1B3a+1B3b. (a) **`devtools` berbobot 1** — `ViolationType`
    (9.3) adalah kontrak server, jadi F12 / Ctrl+Shift+I/J/C dicatat
    `devtools` (bobot 1), bukan blokir bobot 0 seperti yang pernah ditulis
    item 7.6; `preventDefault()` tetap dipanggil. (b) ~~**Fullscreen TIDAK
    dipaksa**~~ — **DIBATALKAN sebagian 2026-10-07 (1B3c)**: PRD § 2B kini
    diimplementasikan lewat gerbang + modal paksa kembali
    (`fullscreen.js`); alasan lama ("butuh user gesture dan tetap bisa
    di-escape") tetap benar secara teknis, tapi diterima sebagai desain:
    gerbang memberi gesture lewat klik, dan Escape selalu memicu modal
    paksa kembali. Yang TIDAK berubah: deteksi `fullscreen_exit` tetap
    senyap. Lihat **Catatan Teknis № 63** dan item 7.8. (c) **Deteksi senyap** —
    `tab_switch`, `fullscreen_exit`, `window_blur` dicatat tanpa toast: siswa
    tidak boleh melihat jatahnya (keputusan № 25) dan deretan notifikasi hanya
    menambah distraksi; hanya `devtools` (yang dapat ditahan) yang mendapat
    satu toast per sesi, seragam dengan blok lain. (d) **Dedupe `blur` vs
    `visibilitychange`** — pindah tab memicu keduanya hampir bersamaan; `blur`
    ditunda `setTimeout(0)` dan dibatalkan kalau dokumen ternyata tersembunyi,
    supaya satu aksi fisik tidak menggandakan counter (double-log).
29. **`MAX_DRAIN_PER_FLUSH` TETAP 5 meski `ViolationType` jadi 10 jenis.**
    (Koreksi 2026-10-07: 1B3c menambah `screenshot_attempt` — tulisan lama
    menyebut 9 jenis.) Anggaran `exam-poll`: 20/menit (jeda global 3 detik)
    - 3 heartbeat = 23, headroom hanya ±7. Burst 10 di menit yang sama =
      maks 33/menit, limiter membuang sebagian, dan yang terbuang bisa jadi
      heartbeat → sub-tahap 1C menutup sesi yang sedang dikerjakan dengan
      benar. Cap 5 → maks 28, aman.
      Konsekuensi: di kasus ekstrem 10 jenis tertunda saat halaman ditutup, 5
      jenis paling akhir dibuang — diterima, karena jalur throttle normal sudah
      mengirim tiap jenis dalam 3 detik (sisa yang menumpuk saat tutup hanyalah
      kejadian detik-detik terakhir). Naikkan cap HANYA bersamaan dengan naiknya
      kuota limiter. Diuji di `tests/js/exam-logic.test.mjs` (10 jenis → 5 keluar,
      5 menunggu jalur normal).
30. **Enforcement client-diam (1C): grace 90 dtk dan cron wajib.**
    `HEARTBEAT_GRACE_SECONDS` kini 90 (keputusan user; tulisan lama di
    item 9.1 menyebut 60) = 4,5x interval heartbeat 20 detik, jadi toleransi
    tiga beat hilang. Alasannya dua: jaringan sekolah yang naik-turun, dan
    browser yang membatasi `setInterval` di tab latar menjadi kira-kira
    sekali per menit — siswa yang pindah tab sebentar tidak boleh
    di-auto-submit hanya karena beat-nya diperlambat browser. Angka ini
    dipakai BERSAMA oleh `isClientAlive()` (pelaporan `client_alive`) dan
    `closeIdleSessions()` (enforcement); jangan pernah memisahkan keduanya.
    Command `exam:enforce-idle` terjadwal tiap menit HANYA efektif kalau
    cron `* * * * * php artisan schedule:run` terpasang di produksi;
    lazy-close di `EntryController@index` adalah jaring pengaman, bukan
    pengganti. Query sengaja tidak menyentuh sesi `expired` (domain
    middleware 1A) supaya asal-usul status bisa ditelusuri.
31. **Dua keputusan 2A yang tidak boleh diubah diam-diam.** (a) **Render ruang
    ujian tetap ter-escape** (`{{ $question->text }}`) meski bank soal kini
    menyimpan HTML tersanitasi — test `test_ruang_ujian_menampilkan_teks_soal_ter_escape`
    mengharapkan `&lt;script&gt;...`, jadi soal berformat tebal/miring akan
    tampil sebagai tag mentah bagi siswa UNTUK SEMENTARA. Render-ulang ruang
    ujian (lewat `HtmlSanitizer::display()`) dipertimbangkan di putaran polish
    setelah 2C, bukan di sub-tahap yang sedang mengunci kontrak. (b) **Soft
    delete soal aman untuk pivot ujian**: `Exam::questions()` (BelongsToMany)
    otomatis membuang soal terhapus, jadi ujian yang belum dimulai tidak akan
    menarik soal yang sudah dihapus, dan sesi yang sudah berjalan membekukan
    `question_id` di `student_answers`. Tidak perlu `forceDelete` di 2A.
32. **Keputusan 2B yang dikunci (jangan diubah diam-diam).** (a) **Minimal satu
    soal wajib** — `question_ids` `min:1`, dan seluruh soal harus satu mapel
    dengan ujian (dicek `after()`); poin per soal (`points[ID]`) disinkron ke
    pivot, fallback ke `default_points` soal. (b) **Ujian ber-sesi terkunci.**
    Sesi membekukan `question_id` di `student_answers`, jadi saat
    `sessions()->exists()`: jadwal, mapel, durasi, dan paket soal tidak bisa
    diubah — `UpdateExamRequest` menolak kiriman dengan pesan jelas per field,
    dan `ExamManagementService` tetap mengabaikan kolom-kolom itu sebagai
    defense-in-depth; judul/deskripsi/konfigurasi tetap boleh. Hapus tetap
    diblokir `ExamPolicy::delete`. (c) **Seeder demo dipisah per mapel** —
    "Ujian Contoh Matematika" (DEMO01, MTK · 3 PG + 2 uraian) dan "Ujian
    Contoh Fisika" (DEMO02, FIS · 3 PG + 1 uraian); pivot `ExamQuestion` di
    luar paket dari seeder lama dibersihkan supaya judul ↔ mapel ↔ isi selalu
    konsisten. (d) **Token PIN memakai `TOKEN_ALPHABET`.** Perbaikan kecil:
    dahulu `generateUniqueToken()` memakai `Str::random(6)` yang bisa memuat
    0/O/1/I/huruf kecil; sekarang hanya `A–Z` minus ambigu + `2–9` — mudah
    dibacakan di ruang ujian. Perilaku hanya untuk token baru. (e) **`status`
    diturunkan dari jadwal saat simpan** (bukan draft permanen) supaya
    `scopeVisible` dan filter daftar selalu satu suara; `openForStudent()`
    (jadwal) tetap sumber kebenaran pintu masuk siswa.
33. **Keputusan 2C (Import Word) yang dikunci.** (a) **Reader PhpWord 1.1
    meng-escape seluruh teks `w:t` (`htmlspecialchars`) DAN tidak mengekspos
    gaya font per-run saat dibaca ulang** — penekanan tebal/miring dari Word
    sengaja tidak dipertahankan; ekstraksi = teks polos (entity di-decode
    dengan `html_entity_decode`) lalu `HtmlSanitizer` menyaring markup mentah
    (uji `<script>` di `QuestionImportTest`). Jangan "perbaiki" dengan tag
    b/i/u: tanpa gaya run, tag tsunami tidak seimbang justru berisiko
    injeksi. (b) **Writer PhpWord 1.1 default `Settings::$outputEscapingEnabled
    = false` → menulis teks mentah via `writeRaw()`, `<`/`&` di teks
    menghasilkan docx INVALID yang gagal dibaca ulang.** `buildTemplate()`
    (dan fixture test) menghidupkan escaping; template yang diunduh guru
    selalu valid untuk diimpor ulang. (c) **Gambar diekstrak saat parse ke
    `storage/app/public/questions/imported-*`**; butir yang dilewati guru
    membersihkan file-nya saat store, dan parse ulang membersihkan gambar
    sesi import sebelumnya (anti-sampah disk). (d) **`image_path` = gambar
    PERTAMA per soal** — gambar kedua+ dibuang; tabel opsi 2 kolom diratakan
    menjadi "A teks" (deteksi spasi ganda). (e) **Kunci: baris di dalam soal
    menang; baris global "Kunci Jawaban: ..." dipasang urut per soal tanpa
    kunci sendiri** (kunci inline ikut "menggeser" posisi global — perilaku
    konsisten untuk dokumen umum, diuji). (f) **Sesi pratinjau dikunci
    `user_id`** — guru lain yang membuka rute pratinjau dilempar ke form
    (diuji). (g) **`HtmlSanitizer` TIDAK diubah** (2A mengunci); img tidak
    masuk whitelist — gambar soal hanya lewat jalur `image_path`.
    > 34. **Kontrak "submit tidak menilai" (keputusan 1A/1B2) sengaja DIBATALKAN
    >     oleh Fase 3A.** Test lama `test_submit_menutup_sesi_dan_tidak_menghitung_nilai`
    >     (di `ExamApiTest`, asersi `score` null) memang mengunci bahwa grading
    >     "adalah urusan Fase 3" — sekarang Fase 3 itu sudah dikerjakan, jadi
    >     kontraknya berubah MENJADI "sesi final SELALU dinilai otomatis". Yang
    >     diubah hanyalah asersi test itu (nilai dihitung) + dokumen; arah
    >     tujuannya sudah direncanakan sejak awal dan tercatat di item 4.4.
    >     Keputusan lain yang ikut dikunci: (a) **grading ditaruh di
    >     `ExamSessionService::submit()` → `grade()`**, satu titik yang dilalui
    >     semua jalur penutupan (tombol Kumpulkan, waktu habis middleware
    >     `exam.active`, `closeIdleSessions`) — tidak ada tambahan route,
    >     karena PRD § 2F menulis "perhitungan otomatis saat ujian berakhir",
    >     bukan endpoint manual. (b) **Bobot memakai pivot `exam_questions.points`**
    >     (fallback `questions.default_points`) sehingga nilai mengikuti
    >     pengaturan poin per ujian dari 2B. (c) **Uraian tidak dinilai otomatis**
    >     — `is_correct`/`score`-nya sengaja null sampai penilaian manual guru
    >     (sub-tahap hasil/rekap); poinnya tetap masuk `max_score`. (d) **PG yang
    >     kosong dihitung salah (nilai 0)**, tidak dikecualikan. (e) **Grading
    >     idempoten**: `is_correct`/`score` hanya ditulis kalau masih null, total
    >     sesi dihitung ulang dari `SUM(score)` di database — jadi nilai uraian
    >     manual yang nanti diisi guru tidak tertimpa saat sesi dinilai ulang.
    >     (f) **Nilai TIDAK bocor ke payload `state` ruang ujian** — visibilitas
    >     ke siswa diatur `show_score` pada **3E** (diuji dengan
    >     `assertJsonMissingPath('state.score')`).

> 35. **Template baku & panduan import diperkaya (perbaikan 2C 2026-09-29).**
>     `WordQuestionParser::buildTemplate()` kini memuat **2 PG + 2 essay** dan
>     salah satu PG memakai gambar (segitiga) agar guru melihat langsung bahwa
>     soal bergambar terdeteksi (badge "memuat gambar" + pratinjau menampilkan
>     `<img>`). Detail yang dikunci: (a) **Aset gambar template
>     `resources/images/template/segitiga.png` di-generate tanpa `ext-gd`**
>     (skrip sekali pakai menulis chunk PNG: IHDR/IDAT via `gzcompress`/IEND +
>     CRC32 `pack('N', crc32(...))`), dibaca `resource_path()` oleh PhpWord
>     `addImage()` — bebas GD, konsisten dengan pilihan `phpoffice/phpword
^1.1`. (b) **Instruksi template kini menyebut aturan gambar** ("gambar
>     pertama tiap soal yang disimpan; gambar berikutnya diabaikan", № 33d),
>     batas 100 soal / 5 MB, dan kunci inline-vs-kumpulan-akhir (garis contoh
>     tidak ikut terbaca sebagai kunci karena diawali "- " — regex global kunci
>     terikat awal baris). (c) **Kunci global contoh jadi "Kunci Jawaban: B, C"**
>     urut PG 1 (12×8 → B) dan PG 2 (segitiga → C); essay 3-4 tanpa kunci. (d)
>     **Test round-trip diperluas** menjadi `assertCount(4)` + asersi PG
>     bergambar menghasilkan `image_path` yang ada di disk faked — bukti end-to-
>     end bahwa gambar bawaan template turut terekstrak. Hanya `WordQuestionParser`,
>     `import.blade.php`, dan test yang berubah; parser/controller/penyimpanan
>     tetap (gambar sudah didukung sejak 2C, № 33c-d).

> 36. **Prasyarat platform import Word (perbaikan 2C 2026-10-03).** Fitur
>     .docx tidak berjalan di mesin hasil `git clone` karena `vendor/`,
>     `.env`, `public/storage`, dan `node_modules/` memang di-ignore Git —
>     bukan bug kode. Paling sering: **`ext-zip` (ZipArchive) tidak aktif**,
>     padahal `.docx` adalah paket ZIP/OOXML yang wajib dibuka dengannya.
>     Yang dikunci: (a) **`composer.json` `require` menyatakan `ext-zip`,
>     `ext-dom`, `ext-xml`, `ext-mbstring`** agar `composer install` gagal
>     cepat dan jelas bila platform kurang — `composer.lock` ikut
>     disinkronkan (`composer update --lock --no-install`). (b)
>     **`WordQuestionParser::loadDocument()` memeriksa `class_exists(ZipArchive)`
>     lebih dulu** dan melempar pesan eksplisit ("aktifkan `extension=zip`"),
>     terpisah dari pesan "dokumen rusak" agar guru tidak disesatkan. (c)
>     **`README.md` bukan lagi template Laravel** — memuat prasyarat, tabel
>     ekstensi, urutan setup (`composer install` → `.env` → `key:generate` →
>     `migrate` → `storage:link` → `npm run build`), dan bagian troubleshooting
>     5 langkah. (d) `.env.example` menjelaskan gambar soal disimpan ke disk
>     `public` + ingatan `storage:link`. Tidak ada perubahan pada logika
>     parser untuk dokumen valid, route, controller, Form Request, UI, atau
>     skema; 29 test `QuestionImportTest` tetap hijau.

> 37. **Entitas HTML di dalam nilai atribut Blade ter-escape dua kali.**
>     Menulis `subtitle="{{ $nama }} &mdash; {{ $judul }}"` pada
>     `<x-layouts.app>` menghasilkan `&amp;mdash;` di HTML akhir — Blade
>     tidak menyentuh teks literal di antara interpolasi, lalu
>     `components/layouts/app.blade.php:61` merender `{{ $subtitle }}`
>     yang escape-nya sekali lagi. Browser men-decode `&amp;` → `&` lalu
>     **menampilkan teks literal `&mdash;`**. Terlihat di layar **dan di
>     hasil cetak**, karena keduanya memakai `<header>` yang sama dan
>     CSS cetak (`resources/css/app.css` blok `@media print`) hanya
>     menyembunyikan sidebar/topbar/`[data-print='hide']` — header tetap
>     ikut tercetak. Yang dikunci: (a) **pakai karakter langsung**
>     (em dash `—`), bukan entitas, di dalam nilai atribut apa pun;
>     `{!! !!}` dilarang karena isinya data yang diisi guru/siswa
>     (`$exam->title`, `user->name`) → celah XSS. (b) Entitas di
>     **HTML mentah di luar `{{ }}`** (`&middot;`, `&rarr;`, `&mdash;`
>     di `reports/show.blade.php:41`) tetap benar dan tidak boleh
>     disentuh. (c) Regresi dikunci **dua** test: satu menolak
>     `&amp;` di depan tanda baca pada header rekap + drilldown —
>     mengunci **kelas** bug-nya, bukan hanya dua instance-nya; satu lagi
>     menguji isi sel "Nilai Akhir" saat sesi belum dinilai.
>     (d) **Test lama ternyata lulus karena bug ini** —
>     `assertSee('&mdash;')` meng-escape argumennya menjadi
>     `&amp;mdash;`, jadi ia sebenarnya **mengassert bahwa header
>     rusak**, bukan placeholder-nya. Sudah ditulis ulang dengan
>     `assertSame("\u{2014}", trim($m[1]))` yang menguji elemen
>     "Nilai Akhir" secara langsung. Dua perbaikan diuji balik dengan
>     sengaja menyisipkan ulang `&mdash;` dan mengganti placeholder
>     `—` menjadi `0` — keduanya harus gagal. 298 test / 1255 asersi
>     hijau (×3), `pint --test` 113 file bersih. Hanya 2 baris view
>     yang berubah; nol perubahan skema, controller, atau logika.

> 38. **`belongsToMany` tidak bisa dipakai untuk pivot yang kuncinya bukan
>     kunci model.** Helper itu menuntut pivot menyimpan kunci model
>     terkait dan membangun join dari asumsi tersebut. Untuk
>     `question_classes` yang kolomnya `class_name` (teks), hasilnya
>     `inner join question_classes on questions.id = question_classes.class_name`
>     — yaitu **kolom teks dibaca sebagai kunci**. Yang paling berbahaya,
>     gejalanya tidak berupa error: `sync()` tetap menulis baris yang
>     terlihat masuk akal (dan `assertDatabaseHas` tetap hijau), sementara
>     setiap pembacaan berikutnya mengembalikan nol baris. Fitur ini
>     memakai pivot model + `HasMany`, sama seperti `ExamQuestion` di 2B.
>     Aturan umum: kalau pivot tidak punya `<model>_id` ke model lain,
>     `belongsToMany` bukan jawabannya.
> 39. **"Tanpa tag" berarti "untuk semua kelas" — jadi filter TIDAK boleh
>     menyembunyikannya.** Kolom kosong ditampilkan "Semua kelas", tapi
>     `whereHas` polos justru menyembunyikan baris kosong itu. Dua
>     pernyataan yang saling meniadakan di layar yang sama, dan yang salah
>     lebih berbahaya karena berEfek lanjutan: guru memfilter "X-A", melihat
>     paket soalnya berkurang, lalu menyimpulkan paketnya bermasalah.
>     Dikunci sebagai
>     `whereHas(...)->orWhereDoesntHave('classTags')` di dalam satu closure
>     `where`, diulang identik untuk Bank Soal, Ujian, **dan** filter klien
>     di `resources/js/exams/form.js`. Ditutup test untuk ketiganya — bukan
>     hanya untuk sisi server, karena dua sisi ini bisa saja berbeda
>     karena dua sisi ini bisa saja berbeda jawaban tanpa satu pun gagal.
> 40. **Aturan `nullable` membuat kunci HILANG dari `validated()`, bukan
>     bernilai `null`.** `$validated['category']` aman selama form selalu
>     mengirim field itu; payload yang tidak menyertakannya menghasilkan 500
>     "Undefined array key". Tidak terlihat selama 2A karena tidak ada jalur
>     yang mengirimnya tanpa `category`. Diperbaiki `?? null`; pelajaran
>     umumnya: setiap akses `$validated['x']` untuk kolom yang boleh kosong
>     perlu penjaga, karena "tidak dikirim" dan "dikirim kosong" adalah dua
>     hal berbeda bagi Laravel.
> 41. **Kunci field saat terkunci harus membandingkan "terkirim" dengan
>     "tersimpan", bukan "ada tidaknya yang terkirim".** Form ujian yang
>     sudah punya sesi menampilkan kelas sebagai badge tanpa `name`, jadi
>     request biasa **tidak mengirim field kelas sama sekali**. Kalau
>     kuncinya berbasis "field terisi", `class_names` yang kosong akan
>     terbaca sebagai "guru menghapus semua kelas" dan perubahan judul yang
>     biasa tidak akan pernah bisa disimpan. Dikunci: error hanya kalau
>     label yang terkirim benar-benar berbeda dari label tersimpan — label
>     yang sama persis dianggap "bukan perubahan". Diuji dengan dua kasus
>     yang saling berlawanan (kirim label lain = ditolak; kirim label sama
>     atau tidak kirim = diterima).
> 42. **`HtmlSanitizer` sudah dua pagar sejak awal; yang bocor cuma satu
>     situs.** Pagar pertama (tulis) ada di `QuestionBankService` dan
>     `WordQuestionParser`. Pagar kedua (baca) ada di 4 situs. Yang bocor
>     hanya `exam/room.blade.php` yang memakai `{{ }}` — jadi 5 dari 7
>     situs render benar, dan ruang ujian justru satu-satunya yang paling
>     sering dipakai siswa. Dari 7 situs render teks soal, hanya 1 yang
>     salah, dan hanya 1 yang selalu dibaca.
>     Pengalaman: bug "kelas" seperti ini tidak ketahuan dari pencarian
>     teks biasa, karena bentuk kodenya **terlihat benar**. Yang
>     membuatnya terlihat adalah membandingkan seluruh situs render satu
>     per satu, bukan membaca satu saja.
>     Dikunci `QuestionTextRenderContractTest` (10 test, 3 lapis):
>     (a) **perilaku** — markup yang diizinkan ter-render di keempat
>     halaman, dan `<script>` yang ditulis langsung ke DB (simulasi data
>     lama) tetap dibuang saat dibaca; (b) **statis** — sapuan `*.blade.php`
>     menolak `{{ ...->text }}` di luar `<textarea>` serta `{!! ...->text !!}`
>     tanpa `HtmlSanitizer::display()`; (c) **statis** — pembungkus teks soal
>     tidak boleh `<p>`.
> 43. **`DOMDocument` libxml tidak meniru algoritma pohon HTML5.** Test
>     berbasis DOM untuk "`<p>` di dalam `<p>`" akan hijau menyesatkan:
>     libxml tidak menutup `<p>` luar saat menemukan `<p>` dalam, sedangkan
>     peramban menutupnya (aturan "a `p` start tag in body" saat ada `p`
>     terbuka) — akibatnya `line-clamp-2` dan pembatas lebar sel ikut mati.
>     Pemeriksaan dipindah ke **sumber Blade** dengan regex, karena sisi itu
>     memang bisa dibuktikan. Efek sampingnya langsung bernilai: aturan
>     tersebut menangkap pelanggaran nyata di `questions/index.blade.php`
>     yang tidak akan pernah terlihat oleh test DOM.
>     Pelajaran tambahan: **pola regex harus diuji balik.** Versi pertama
>     (`->text\s*!!\}`) tidak pernah cocok, karena sumber Blade menulis
>     `display($question->text) !!}` — ada `)` di antaranya. Test hijau,
>     memeriksa nol apa pun. Bug paling berbahaya adalah assertion yang
>     tidak bisa gagal.
> 44. **`@can()` di dalam loop = N+1 yang tidak terlihat di profiler.**
>     `ExamPolicy::delete()` memakai `$exam->sessions()->doesntExist()`,
>     dipanggil sekali per baris `@can('delete', $exam)` di halaman daftar
>     ujian: **16 query `exam_sessions` untuk 15 ujian.** Diperbaiki dengan
>     `withExists(['sessions as has_sessions'])` — subselect di SQL, nol
>     query dan nol baris tambahan, bukan `with('sessions')` yang akan
>     menarik seluruh sesi — ditambah `Exam::hasSessions()` yang memakai
>     atribut kalau ada dan jatuh ke query kalau tidak, supaya halaman form
>     yang memeriksa satu model tetap benar. Dikunci test yang menghitung
>     **hanya** query ke `exam_sessions` (kurang dari atau sama dengan 2),
>     dibuktikan gagal dengan angka 16 saat perbaikan sengaja dibalik.
> 45. **Kolom yang cuma ditulis adalah bom waktu, bukan teknisiti.**
>     Setelah `ExamStatus::Draft` dihapus, `exams.status` jadi tidak pernah
>     dibaca di mana pun — tapi default kolomnya masih `'draft'` di migrasi
>     asli, nilai yang kini DI LUAR enum, sehingga `Exam::status` akan
>     melempar `ValueError` begitu ada baris yang lahir tanpa menyet status.
>     Semua jalur aplikasi memang menyet status, jadi belum terpicu — itu
>     jebakan, bukan jaminan. Diperbaiki migrasi
>     `2026_10_04_000002` (default jadi `'scheduled'`). Indeks
>     `(status, start_time)` sengaja dibiarkan; `down()` sengaja tidak
>     mengembalikan default ke `'draft'`, karena `ExamStatus` tidak ikut
>     di-rollback sehingga memulihkannya hanya membuka `ValueError` yang
>     sama. Konsekuensinya siklus migrate → rollback → migrate tidak
>     mengembalikan kolom ke keadaan semula, dan `up()` dibuat idempoten
>     terhadap keadaan itu.
>     Aturan umum: sebelum menghapus case enum, cari dulu **default kolom
>     dan nilai lain yang masih bisa lahir dari jalur lain**. Menghapus
>     case enum saja tidak cukup — database bisa saja menghasilkan nilai
>     yang sudah tidak punya case.

> 46. **Counter di memori bisa kurang hitung; log tidak bisa.** Angka
>     pelanggaran pada laporan (8.2) **dihitung ulang dari tabel `violations`**
>     dengan `whereIn('violation_type', ViolationType::countedValues())`,
>     bukan dibaca dari `exam_sessions.violation_count`. Alasannya,
>     `ExamSessionService::logViolation()` menaikkan counter pada instance model
>     yang sedang di memori lalu melakukan `save()`. Dua request yang datang
>     bersamaan untuk sesi yang sama masing-masing membaca counter LAMA,
>     masing-masing menambah satu, lalu masing-masing menulis hasil yang sama:
>     satu dari dua kejadian hilang dari counter, tapi keduanya ada di log.
>     Laporan yang membaca counter akan menampilkan angka yang terlalu kecil dan
>     tidak pernah bisa dijelaskan. Hitungan ulang dari log juga menutup celah
>     lain, yaitu counter bisa diubah manual lewat SQL atau salah hitung dari
>     migrasi, sedangkan log bersifat append-only.
>     Konsekuensi yang disengaja: laporan bisa berbeda dari angka yang dulu
>     tampil di drilldown 3B. Itu alasannya drilldown ikut dihitung ulang juga,
>     agar dua halaman tidak pernah berbeda kabar.
>     Aturan turunan: **kolom yang bisa ditulis dari luar aplikasi tidak boleh
>     jadi sumber kebenaran laporan.** Sumber kebenaran laporan harus bisa
>     direkonstruksi dari data yang tercatat.
> 47. **Filter yang tidak dikenal dibuang + diperingatkan, bukan ditolak.**
>     Halaman laporan pelanggaran hidup di query string GET, dan URL-nya harus
>     bisa dibagikan. `?type=ngawur` yang dibalas 422 menghapus halaman yang
>     sedang dibaca; `?exam=abc` yang diam-diam berubah jadi "semua"
>     menampilkan LEBIH BANYAK data dari yang diminta, dan itu yang berbahaya,
>     karena guru mengira sedang melihat satu scope sempit padahal sedang
>     melihat semuanya. Jadi `ViolationReportRequest` membuang nilai yang tidak
>     dikenal dan mencatatnya lewat `droppedFilters()`, lalu Blade menampilkan
>     peringatan berisi nama filter yang diabaikan. `q` dipangkas ke 60
>     karakter (`Str::limit`) dengan alasan yang sama: memotong lebih baik
>     daripada menolak.
>     Sebaliknya, `exam` **sengaja tidak** divalidasi dengan `exists:exams,id`,
>     dan itu bukan kelalaian. `?exam=999999` dan `?exam=<id milik guru lain>`
>     harus sama-sama menghasilkan laporan kosong dengan alasan yang sama.
>     Membedakan keduanya akan mengubah halaman ini menjadi pemeriksa keberadaan
>     id.
> 48. **Dua jebakan `LIKE` yang keduanya lolos dari 8 test hijau.** Keduanya
>     ketahuan hanya karena satu test khusus ditulis untuk masing-masing, jadi
>     keduanya layak catatan tersendiri.
>
>     **(a) `whereHas()` + `orWhere*()` tanpa `where(closure)` = filter yang
>     diam.** Untuk mencari `name` atau `username`, penulisan yang paling
>     natural adalah:
>
>     ```php
>     ->whereHas('user', fn ($u) => $u
>         ->orWhere('name', 'like', $pattern)
>         ->orWhere('username', 'like', $pattern))
>     ```
>
>     Hasilnya **selalu benar**. Eloquent sudah menaruh
>     `exam_sessions.user_id = users.id` di dalam subquery yang sama, lalu
>     `orWhere` menyambungkannya dengan boolean `or`:
>
>     ```sql
>     exists (select * from users
>       where exam_sessions.user_id = users.id
>         or (name like ? or username like ?))   -- selalu benar
>     ```
>
>     Bentuk `where(fn => ... orWhere ...)` ada justru karena alasan itu:
>     `where()` dengan closure membuat grup baru yang di-AND-kan dengan syarat
>     relasi. Gejalanya tidak mencolok, yaitu HTTP 200, halaman penuh, tanpa
>     error; hanya daftar yang terlalu banyak, dan itu justru penyebab paling
>     mungkin dilaporkan user sebagai "filternya tidak jalan". Di halaman ini
>     daftar yang terlalu banyak berarti membocorkan nama siswa yang tidak
>     seharusnya muncul, jadi ini bug otorisasi, bukan bug tampilan.
>
>     **(b) Karakter escape `LIKE` harus dinyatakan eksplisit, tidak boleh
>     mengandalkan bawaan driver.** `likePattern()` men-escape `%` dan `_`,
>     tapi MariaDB memakai `\` sebagai karakter escape bawaan sedangkan SQLite
>     tidak punya karakter escape bawaan sama sekali, dan `\` di sana hanya
>     karakter biasa. Tanpa klausa `ESCAPE`, pola yang sama berarti "cari teks
>     yang memuat dua garis miring" di MySQL dan "cari teks yang memuat dua
>     karakter apa pun" di SQLite: hasil benar di produksi, salah di test, dan
>     tidak ada satu pun yang gagal. Jadi setiap query memakai
>     `LIKE ? ESCAPE ?` dengan `\` di-bind sebagai parameter.
>
>     Dari sisi SQL injection kedua-duanya sudah aman, karena nilainya tetap
>     di-bind. Yang belum aman adalah polanya.
>
> 49. **Ada fitur PRD tanpa item tasklist: "2H Kelola Pengguna".** PRD § 2H
>     meminta pengelolaan pengguna (siswa/guru) beserta reset kata sandi dan
>     pengaktifan/nonaktifan akun. Tidak ada item bernomor untuk itu di
>     dokumen ini, padahal `routes/web.php` masih menyertakan `users` (dan
>     `subjects`) sebagai `Route::view(..., 'coming-soon')`, dan
>     `dashboard/admin.blade.php` masih menampilkan tiga angka `value="0"`
>     yang tidak membaca apa pun. Jadi ada pekerjaan Fase 4 yang tidak dapat
>     dilacak dan tidak akan selesai hanya karena tidak tercatat di sini.
>     Perlu item baru (misalnya 8.4) sebelum dikerjakan.
>     Konsekuensi sampingan yang sudah terverifikasi: tidak adanya halaman
>     pengguna yang bermakna juga alasan kenapa tidak ada role `pengawas` di
>     8.2. PRD menyebut "pengawas" sebagai pemakai laporan, tapi sistem ini
>     hanya punya tiga role (`admin`, `guru`, `siswa`).
> 50. **Dusk adalah browser sungguhan, dan itu langsung menemukan satu bug
>     yang tidak akan pernah terlihat test HTTP.** `waitForLocation()`
>     membandingkan `window.location.pathname` dengan `==` **persis**, bukan
>     wildcard — berbeda dari `assertPathIs()` yang memang mendukung `*`.
>     Test pertama versi awal menulis `waitForLocation('/exam/session/*')`,
>     yang secara harfiah menunggu path bernama `/exam/session/*` dan selalu
>     timeout meski redirect ke ruang ujian berhasil. Test kedua kebetulan
>     tidak terkena karena ia menunggu elemen `[data-question-block]`.
>     Pelajarannya bukan "hati-hati dengan wildcard", tapi bahwa E2E hanya
>     bernilai kalau benar-benar dijalankan; assertion yang belum pernah
>     dieksekusi adalah asumsi, bukan bukti. `assertPathIs()` tetap dipakai
>     untuk path pasti (mis. `/student/dashboard`), sedangkan path ber-id
>     ditunggu lewat elemen khas halaman.
>
>     Tiga detail infrastruktur yang tidak boleh disederhanakan:
>
>     **(a) `php artisan dusk` tidak menyalakan server aplikasi.** Ia hanya
>     menjalankan ChromeDriver. Karena itu `StartsServer` menyalakan
>     `php artisan serve --env=dusk.local` sendiri per kelas test, dan port
>     diambil dari `config('app.url')` (8125), bukan ditulis dua kali.
>     Tanpa `--env=dusk.local`, server membaca `.env` pengembangan
>     (MySQL, data asli) dan test mengotori database dev.
>
>     **(b) `DatabaseTruncation`, bukan `RefreshDatabase`.** Server HTTP
>     adalah proses terpisah yang memegang koneksi ke `database/dusk/dusk.sqlite`.
>     `RefreshDatabase` menjalankan migrasi di dalam proses PHPUnit dan
>     membuat dua proses berebut file yang sama. `DatabaseTruncation`
>     menjalankan `migrate:fresh` pada test pertama lalu mengosongkan isi
>     tabel. Karena itu `prepare()` (static, dipanggil sebelum application
>     boot) tidak boleh memanggil migrasi — facade belum tersedia.
>
>     **(c) Pelanggaran bobot 1 yang dipicu ChromeDriver diassert, bukan
>     ditutupi.** Berpindah tab membuat dokumen ruang ujian benar-benar
>     `hidden`, dan `guard.js` mencatat `tab_switch`. Itu perilaku produksi
>     yang benar, jadi test menghitung ulang dari tabel `violations` dan
>     mencocokkannya dengan `violation_count`. `withoutMiddleware()` akan
>     menyembunyikan jalur yang justru sedang diuji.
>
>     Hutang yang diterima eksplisit: dependensi Composer di luar aturan
>     stack, unduhan Chrome/driver manual (`dusk:install` gagal karena cURL
>     60/SSL), dan `npm run build` sebagai prasyarat (manifest Vite harus ada,
>     `public/hot` harus tidak ada). Karena itu Dusk **opt-in** dan tidak
>     pernah masuk pipeline wajib.
>
> 51. **"Hapus pengguna" = nonaktifkan, bukan hard delete — dan itu butuh
>     kolom, bukan soft delete.** `exam_sessions.user_id` memakai
>     `cascadeOnDelete()`, jadi menghapus baris `users` ikut memusnahkan
>     seluruh riwayat nilai & pelanggaran siswa. Dua mekanisme dipertimbangkan:
>     - **Soft delete (`deleted_at`)** ditolak. Meski baris tetap ada, relasi
>       `session->user` mengembalikan **null** untuk baris ter-_trash_, jadi
>       setiap laporan yang menampilkan nama siswa harus diubah ke
>       `withTrashed()` — kalau satu query terlewat, nama siswa hilang dari
>       laporan tanpa error. Lebih buruk lagi, `User` belum memakai
>       `SoftDeletes`, jadi menambahkannya mengubah perilaku **semua** query
>       user di seluruh aplikasi sekaligus.
>     - **Kolom `is_active` boolean** dipilih. Baris tetap hidup dan relasi
>       `session->user` tetap mengembalikan objek User apa adanya, jadi nol
>       perubahan pada query laporan. Hanya login yang diblokir.
>
>     Login ditolak di `LoginRequest::authenticate()` **setelah** kredensial
>     benar, lalu `Auth::logout()` dipanggil untuk mencabut sesi yang sudah
>     ditulis `attempt()`. Pesannya sengaja berbeda ("Akun ini dinonaktifkan")
>     supaya pengguna tidak mengira lupa sandi; trade-off ini diterima karena
>     NIS/NIP bukan rahasia. `UserPolicy::deactivate` melarang admin
>     menonaktifkan dirinya sendiri — sama seperti `delete`.
>
>     Verifikasi: `php artisan test` **411 hijau / 1624 assertion** (17 test
>     `UserManagementTest` baru), `pint --test` 13 berkas berubah bersih,
>     `npm run build` sukses (entry `resources/js/users/form.js` masuk
>     manifest).
>
> 52. **CRUD mata pelajaran: tiga keputusan yang menolak jalan pintas.**
>     Item 8.5 berasal dari konsekuensi terverifikasi, bukan permintaan PRD
>     (lihat itemnya). Tiga keputusan diambil 2026-10-05, dan ketiganya
>     memilih **tanpa mengubah skema**:
>
>     **(a) Hapus = hard delete, hanya saat belum terpakai. Bukan soft
>     delete, bukan kolom status.** Dua alternatif ditolak dengan alasan
>     yang bisa diuji:
>     - _Soft delete_ (`deleted_at`) tidak ada gunanya di sini. Yang perlu
>       dilindungi adalah `questions.subject_id` & `exams.subject_id`, dan
>       keduanya **sudah `cascadeOnDelete()`** (`create_exams_table`,
>       `create_questions_table`) — jadi baris soal/ujian ikut terhapus.
>       Yang tersisa hanyalah baris mapel dengan `deleted_at` terisi,
>       tanpa satu pun baris yang masih menunjuknya.
>     - _Kolom status_ (`is_active`) justru **lebih berbahaya** daripada
>       soft delete, karena ia tidak melakukan cascade sama sekali: mapel
>       nonaktif tetap di dropdown Bank Soal, Impor Word, dan Kelola Ujian
>       (ketiganya memanggil `Subject::query()->orderBy('name')` tanpa
>       filter), sehingga guru bisa memilih mapel yang "dimatikan", dan
>       Bank Soal / Impor Word / Kelola Ujian tidak bisa membedakan mapel
>       aktif dari yang sudah dinonaktifkan. Semua query itu tersebar di
>       tiga controller, jadi menutup celah itu berarti filter baru di
>       setiap form — dengan risiko tidak konsisten di tempat yang lupa.
>
>     Karena itu mapel terpakai **ditolak hapus** (403), bukan dihapus
>     sebagian. `SubjectPolicy::delete()` memakai `Subject::hasUsage()`,
>     bukan `questions()->exists()` langsung: ability itu dipanggil dari
>     `@can('delete', $subject)` pada SETIAP baris daftar, jadi versi query
>     langsung berarti 2 query per baris. `withCount` di
>     `SubjectController::index()` sudah menjawabnya di baris yang sama,
>     dan fallback ke query di `hasUsage()` disengaja: kalau atribut
>     tidak termuat lalu dijawab "belum terpakai", policy akan mengizinkan
>     penghapusan mapel terpakai.
>
>     **(b) Halaman Admin saja, dan grup route-nya DIGESER ke atas.**
>     `subjects.*` tadinya ada di dalam grup `role:admin,guru`. Menaruh
>     grup `role:admin` baru di BAWAH grup `admin,guru` akan membuat
>     `/subjects` tetap tertangkap middleware `admin,guru` yang lebih dulu
>     cocok — jadi guru masih bisa membukanya. Urutan grup di
>     `routes/web.php` adalah bagian dari kontrak, bukan gaya penulisan.
>     Entri sidebar pun ikut dipindah ke blok `@role('admin')`: menu yang
>     menuju 403 lebih buruk daripada menu yang tidak ada. Guru tetap punya
>     Bank Soal & Kelola Ujian, dan mapel tersedia di sana sebagai dropdown.
>
>     **(c) `code` dinormalisasi huruf besar + trim.** `subjects.code` unik
>     dan hanya 20 karakter, jadi tanpa normalisasi "mtk", "Mtk", dan
>     " MTK " lolos sebagai tiga baris berbeda untuk satu mapel yang sama.
>     Normalisasi terjadi di DUA tempat dan itu bukan duplikasi: Form Request
>     (`prepareForValidation`) supaya validasi `unique` melihat bentuk
>     kanonik, dan `SubjectService` supaya nilai yang tersimpan pasti
>     kanonik walau request datang dari jalur lain. Atribut HTML
>     `autocapitalize="characters"` + `uppercase` cuma tampilan — kalau
>     hanya itu, Inspect Element mengirim `mtk` dan `unique` bisa ditipu.
>
>     Dua jebakan kecil yang ditemukan sambil mengerjakan:
>     - **`assertDontSee(route(...))` tidak bisa menguji "tombol tidak
>       dirender"** di halaman ini: URL hapus `/subjects/1` berawalan sama
>       dengan tautan ubah `/subjects/1/edit`, jadi assertion-nya salah
>       gagal meski tombolnya memang tidak ada. Test memakai hook
>       `data-subject-delete="{id}"` (pola yang sama dengan
>       `data-stat-label` / `data-result-status` yang sudah dipakai).
>     - **Verifikasi live terhadap data dev tidak bisa dijalankan di mesin
>       ini** — MySQL lokal (XAMPP) sedang mati, jadi `artisan tinker`
>       gagal "connection refused". Bukan bug kode: `php artisan test`
>       memakai SQLite in-memory dan seluruh verifikasi 8.5 sudah hijau di
>       sana.
>
> ### Catatan Teknis № 53 — Impor CSV: tiga hal yang HANYA ketahuan karena
>
> > tes, bukan karena baca kode (2026-10-05, item 8.3 Tahap 1)
>
> 1. **`rewind()` setelah deteksi delimiter, atau SELURUH berkas terbaca
>    kosong.** `detectDelimiter()` mencoba beberapa delimiter, dan setiap
>    percobaan mengulang handle sampai habis. Setelah percobaan terakhir,
>    handle sudah menunjuk EOF — jadi pembacaan header berikutnya
>    mengembalikan `null` dan parser melaporkan "berkas kosong" untuk
>    berkas yang isinya jelas. Gejalanya tidak menunjuk ke penyebabnya sama
>    sekali: tidak ada error, tidak ada header terbaca, hanya pesan
>    "kosong" untuk berkas yang jelas tidak kosong. Ditangkap oleh test
>    `test_bom_dan_pemisah_titik_koma_terbaca`, bukan oleh logika.
> 2. **Nomor baris harus yang dilihat admin, bukan indeks array.** Kolom
>    "Baris" di pratinjau menampilkan nomor baris pada berkas ASLI (mulai
>    2, karena baris 1 = header). Kalau form mengirim indeks positional
>    (`rows[0]`, `rows[1]`) sementara tabel menampilkan nomor baris, maka
>    setiap pesan galat akan menunjuk baris yang salah — dan admin akan
>    memperbaiki baris yang memang tidak bermasalah. Karena itu yang
>    dikirim formulir adalah NOMOR BARIS, diambil kembali persis dari
>    session.
> 3. **`errors` harus ikut dibawa ke langkah simpan, bukan hanya disimpan
>    saat pratinjau.** UI tidak merender checkbox untuk baris bermasalah,
>    tapi formulir bisa direkayasa; lebih penting lagi, sesi pratinjau bisa
>    dipakai ulang. `import()` karena itu memeriksa ulang `errors` tiap
>    baris terpilih dan menolak dengan pesan yang menyebut nomor barisnya —
>    sekaligus menutup jalur "baris gagal validasi tapi tetap tersimpan".

### Catatan Teknis № 54 — Tiga jebakan yang muncul di 8.3 dan akan muncul

> > lagi di Tahap 2 (`.xlsx`)

> 1. **Batas `MAX_ROWS`/ukuran HARUS milik kontrak parser, bukan
>    implementasinya.** Versi pertama menaruh `MAX_ROWS` di
>    `CsvUserParser`, lalu controller dan Form Request mereferensikannya
>    sebagai `CsvUserParser::MAX_ROWS`. Itu berarti Tahap 2 tidak cukup
>    menambahkan parser kedua — ia juga harus meng-edit controller, dua Form
>    Request, dan view. Dipindahkan ke `BulkUserParser` sebagai konstanta
>    interface, jadi seluruh pemanggil otomatis benar.
> 2. **Angka Excel: bersihkan hanya pola yang pasti artefak.** `24001.0`
>    → `24001` jelas-jelas hasil konversi float Excel. Tapi `2.4001` (pemisah
>    ribuan gaya Indonesia) **tidak boleh** disentuh: NIS memang boleh memuat
>    karakter selain angka, jadi "memperbaiki" `2.4001` berarti menebak
>    format nomor pada kode yang tidak kehilangan informasi. Aturannya
>    disempit jadi `/^\d+\.0+$/` — hanya bentuk yang tidak mungkin terjadi
>    pada NIS yang diketik manusia.
> 3. **CSV kosong itu dua kasus berbeda, dan bedanya terlihat di UI.**
>    "Header ada tapi tidak ada baris" (impor berarti lupa mengisi apa-apa)
>    versus "berkas benar-benar nol byte" (impor salah pilih berkas). Keduanya
>    ditolak, tapi pesannya harus berbeda — bukan satu pesan "berkas kosong"
>    untuk dua kegagalan yang langkah perbaikannya berbeda.
>
> **Hasil uji saat Tahap 2 dikerjakan (2026-10-06):** butir 1 **hanya
> separuhnya benar**, dan itu dicatat apa adanya supaya tidak ada yang mencari
> "kenapa Form Request ikut berubah". `MAX_ROWS`/ukuran di kontrak memang
> berhasil mencegah semua pemanggil ikut berubah -- **kedua Form Request nol
> perubahan**, karena aturan `mimes` ternyata membaca `extensions()` dari
> parser yang terikat. Yang tetap berubah adalah `BulkUserImportService`,
> controller, rute, dan view, tapi **karena alasan lain yang tidak terduga
> waktu catatan ini ditulis**: path upload di server tidak punya ekstensi,
> jadi parser harus menerimanya dari klien. Butir 2 benar sepenuhnya
> (`getValue()` dipakai, bukan hasil format) dan memang mencegah
> `24001.0` serta notasi ilmiah. Butir 3 benar sepenuhnya: sheet
> header-tanpa-data dan sheet kosong punya pesan berbeda.

### Catatan Teknis № 55 — Impor massal: keputusan yang mengikat

> 1. **Tanpa kolom kata sandi di CSV, dan itu bukan kelalaian.** Kolom
>    sandi berarti kredensial ikut tersebar ke semua orang yang menerima
>    berkas CSV (wali kelas, kepala sekolah, grup pesan) — dan setiap akun
>    lalu perlu reset manual. Kata sandi ditetapkan admin SATU KALI untuk
>    seluruh impor, dan halaman hasil import menyarankan tiap siswa
>    menggantinya setelah login pertama. Konsekuensi yang disadari: semua
>    akun baru berbagi satu sandi awal, jadi sandi itu harus segera
>    dibagikan.
> 2. **Aturan validasi diekstrak ke `UserProfileRules`.** Awalnya
>    `StoreUserRequest`, `UpdateUserRequest`, dan importer CSV masing-masing
>    punya salinan aturan username/email/role/class. Itu bom waktu: saat
>    batas panjang berubah di form, impor diam-diam tetap memakai aturan
>    lama dan tidak ada test yang gagal — dua jalur ini sama-sama "benar"
>    menurut definisi masing-masing. Ketiganya sekarang menarik dari satu
>    sumber, termasuk array `messages()`.
> 3. **Penggantian `unique:users,...` dengan pengecekan luring di
>    pratinjau, dengan pesan yang SAMA.** `unique` dievaluasi sekali per
>    baris, jadi pratinjau 500 baris menembak 1000 query index. Yang
>    menentukan bukan hanya kecepatan: pesan errornya tetap diambil
>    dari `UserProfileRules::messages()`, jadi "sudah dipakai" berarti hal
>    yang sama di form dan di pratinjau. Di sisi lain, identifier
>    yang sudah terpakai ikut diisi ulang dari baris yang sedang dibaca —
>    tanpa itu, NIS kembar di baris 47 dan baris 90 akan lolos hanya karena
>    baris 47 tidak ikut dihitung, dan kesalahannya baru meledak saat
>    INSERT.
> 4. **Kolom header yang tidak dikenal = peringatan, bukan error.**
>    Menjadikannya error akan membuat fitur tidak terpakai (berkas nyata
>    punya kolom `no`/`keterangan`), tetapi diam-diam juga berbahaya: kolom
>    yang salah nama (`nis` alih-alih `username`) menganggur, dan barisnya
>    lolos padahal isinya belum lengkap. Warning yang ditampilkan +
>    validasi kolom wajib yang keras adalah titikimbangannya.

### Catatan Teknis № 56 — Halaman pratinjau: checkbox bermasalah dihilangkan,

> > bukan dinonaktifkan

> Baris yang gagal validasi tidak punya `checkbox` sama sekali — bukan
> `checkbox disabled`. Alasannya: label yang tidak bisa diklik lebih jujur
> daripada yang terlihat bisa diklik lalu ditolak server tanpa penjelasan.
> Dan karena checkbox tidak ada, `select all` di JS cukup
> meng-iterate `[data-import-select]` — yang isinya sudah pasti hanya baris
> valid — tanpa perlu memfilter berdasarkan status baris.

### Catatan Teknis № 57 — Responsivitas (10.7): tiga hal yang hanya ketahuan

> > dengan merender halaman sungguhan (2026-10-05)

> 1. **`resize()` ChromeDriver TIDAK bisa dipakai untuk menguji mobile.**
>    Jendela Chrome punya lebar minimum yang diatur OS — terukur **489px**
>    di mesin ini. Jadi `resize(375, 812)` tidak pernah menghasilkan 375px;
>    ia mentok di 489px. Lebih buruk lagi resize jendela berlaku ASINKRON:
>    kalau CDP dipanggil tepat setelahnya, resize yang mendarat belakangan
>    menimpa override CDP. Dua hal itu bersama-sama membuat test "menguji
>    375px" padahal mengukur 489px — dan tetap hijau, karena tidak ada yang
>    memeriksa lebar sebenarnya. Solusinya
>    `Emulation.setDeviceMetricsOverride` lewat `ChromeDevToolsDriver`
>    (endpoint `/session/:id/goog/cdp/execute`), yang bekerja di tingkat
>    Halaman. **Catatan:** `RemoteWebDriver::execute()` TIDAK bisa dipakai
>    untuk ini — ia hanya menerima perintah yang terdaftar di tabel W3C, dan
>    `setDeviceMetricsOverride` bukan salah satunya.
> 2. **Kondisi tunggu harus `window.innerWidth`, bukan
>    `document.documentElement.clientWidth`.** Keduanya tidak sama: begitu
>    halaman cukup tinggi untuk memunculkan scrollbar tegak, `clientWidth`
>    menyusut selebar scrollbar (terukur: **360px** untuk viewport 375px),
>    sedangkan `innerWidth` tetap 375px. Memakai `clientWidth` sebagai syarat
>    akan menggantung selamanya pada halaman berisi banyak — yang justru
>    semua halaman yang diuji. Dan sebagaimana aturan umum test ini: kalau
>    viewport tidak bisa disetel, test GAGAL dengan angka sebenarnya, bukan
>    hijau sambil mengukur lebar yang salah.
> 3. **Bug timer ruang ujian hanya muncul karena digulir, bukan karena
>    dibaca.** Header ruang ujian tidak `sticky`, jadi saat siswa menggulir
>    ke soal panjang timer ikut naik ke luar layar (`top = -138px` di
>    375px) — melanggar § 23 "Timer must remain visible". Tidak ada satu pun
>    kelas Tailwind yang salah baca: layoutnya wajar, kelasnya valid, dan
>    hanya pengukuran `getBoundingClientRect().top` SETELAH `scrollTo` yang
>    membuktikannya. Ditemukan oleh `assertStaysInViewportWhileScrolled`,
>    bukan oleh review kode.

### Catatan Teknis № 58 — Penargetan kelas untuk siswa (membalik keputusan 2D)

> (2026-10-06)

> **Bug yang dilaporkan:** ujian yang diperuntukkan untuk XI-A tetap muncul
> di daftar ujian siswa kelas X.
>
> **Penyebabnya bukan filter yang salah — filternya tidak ada.**
> `Exam::scopeOpenForStudent()` menyaring **hanya** jadwal
> (`start_time`/`end_time`). Penandaan kelas 2D hanya pernah dipakai sebagai
> metadata sisi guru: filter `?class=` di `ExamController::index()` dan
> checkbox di form. Tidak satu pun jalur sisi siswa menyentuh
> `exam_classes`, jadi **setiap** ujian yang terbuka tampil untuk
> **semua** siswa, apa pun kelasnya.
>
> 1. **Ini membalik keputusan yang tercatat di 2D, dan itu disengaja.**
>    Sub-tahap 2D menulis eksplisit: _"Filter kelas tidak membatasi sesi
>    siswa yang boleh masuk ujian — paket ujian tetap yang menentukan, kelas
>    tujuan hanya metadata untuk guru."_ Keputusan itu masuk akal saat 2D
>    dibuat (menambahkan gate bisa mengunci siswa dari ujian karena salah
>    tag), tapi hasil akhirnya bukan yang dipakai — atau memang tidak
>    disadari. Sekarang penargetan kelas ditegakkan di **dua** tempat:
>     - **Daftar** — `Exam::scopeForStudent()`, dipakai `Exam\EntryController`
>       dan `DashboardController`.
>     - **Gerbang token** — `ExamPolicy::join()`. Ini yang paling penting:
>       token 6 karakter sering ditulis di papan pengawas di depan satu
>       ruang, jadi siswa kelas lain yang membacanya akan bisa masuk ke
>       ujian yang bukan haknya. Menyembunyikan baris dari daftar **tidak**
>       menutup jalan itu.
>
> 2. **Satu aturan, dua bentuk — harus ditulis berpasangan.** `scopeForStudent()`
>    (query) dan `isForStudent()` (per-model) adalah pasangan wajib,
>    persis seperti `scopeOpenForStudent()`/`isOpenForStudent()` yang sudah
>    ada. Kalau scope longgar sementara policy ketat, siswa melihat ujian
>    yang tokennya ditolak; kalau sebaliknya, ujian menghilang padahal
>    tokennya benar. Test `test_daftar_dan_gerbang_token_pakai_aturan_kelas_yang_sama`
>    mengunci kedua bentuk itu agar tidak bisa menyimpang.
> 3. **Dua pengecualian yang sengaja menjaga arah kesalahan.** Pengaman
>    hanya boleh terasa satu arah — menyaring terlalu banyak. Jadi:
>    (a) ujian **tanpa** penandaan kelas tetap untuk semua kelas (keputusan
>    2D № 4, tetap berlaku), dan (b) siswa yang `class_name`-nya **kosong**
>    tidak pernah dikunci. Tanpa (b), satu akun siswa yang kelasnya belum
>    diisi akan melihat nol ujian dan tidak punya cara mendiagnosisnya.
>    Keduanya punya test.
> 4. **`orWhereDoesntHave()` wajib di dalam closure.** Ditulis di luar, `OR`
>    akan membatalkan seluruh `WHERE` lain pada query — termasuk
>    `openForStudent()` — sehingga siswa melihat ujian yang jadwalnya belum
>    dibuka. Pola yang sama sudah dipakai `ClassTagService::filterExams()`.
> 5. **Dasbor ikut, bukan cuma daftar.** Kartu "Ujian Tersedia" memakai
>    angka dari query yang sama. Kalau hanya daftar yang disaring, angka di
>    dasbor lebih besar dari jumlah ujian yang benar-benar bisa dibuka, dan
>    siswa tidak pernah menemukan di mana angka itu salah.
>
> **Verifikasi non-vacuous.** Tiga call site disabotase satu per satu dan
> test yang tepat gagal setiap kali (daftar → `ujian kelas lain tidak
muncul`, policy → `token ujian kelas lain ditolak`, dasbor → `kartu ujian
tersedia`), lalu dikembalikan. Sabotase keempat mengganti penyaringan
> query dengan `isForStudent()` per baris: N+1 naik dari 1 ke **12 query**
> dan test penaganya menangkapnya.
>
> **Nol perubahan pada:** skema tabel, migration, `prd.md`,
> `DESIGN_SYSTEM.md`, `.env`, scoring, `ExamSessionService`, dan seluruh
> logika pencatatan pelanggaran.

### Catatan Teknis № 59 — Impor `.xlsx` (8.3 Tahap 2): pengecualian stack, dan janji yang ternyata hanya setengah benar

> (2026-10-06)

> **Pengecualian aturan stack diberikan pemilik proyek**, jadi
> `phpoffice/phpspreadsheet` ^5.10 masuk ke `composer.json`. Catatan ini
> mencatat kenapa library itu dipilih, kenapa `ext-gd` diaktifkan, dan
> bagaimana janji "cukup satu kelas parser" ternyata hanya setengah benar.
>
> **1. `phpspreadsheet`, bukan `maatwebsite/excel`.** Aplikasi ini hanya
> MEMBACA berkas impor; tidak pernah menulis laporan ke Excel. Tapi
> `maatwebsite/excel` membungkus `phpspreadsheet` dan menambah lapisan
> facade, konfigurasi, cache, dan ketergantungan sendiri -- semuanya untuk
> kapabilitas yang tidak dipakai. Memasangnya hanya menambah tempat bug
> bisa muncul.
>
> **2. `ext-gd` diaktifkan di `php.ini`, dan itu dicatat JUJUR di
> `composer.json`.** Alternatifnya `--ignore-platform-req=ext-gd`, tetapi itu
> membuat install gagal diam-diam di mesin tanpa GD dengan pesan yang
> menyesatkan. `ext-gd: *` di `require` membuat `composer install` menolak
> jalan sambil menyebut nama ekstensi yang kurang, dan `README.md` punya
> bagian cara mengaktifkannya. Perubahan mesin ini ada di `C:\php\php.ini`
> (`extension=gd`, sebelumnya dikomentari) dan **tidak ada di dalam repo**,
> jadi langkah ini harus diulang di tiap mesin.
>
> **3. Janji Tahap 1 ("cukup menambah satu kelas parser") SALAH SEBAGIAN.**
>
> Yang benar: **kedua Form Request nol perubahan.** Aturan `mimes` dan
> pesannya membaca `extensions()` dari parser yang terikat di container, jadi
> `MultiFormatBulkUserParser` otomatis memperluas cakupan tanpa satu baris
> pun di Form Request.
>
> Yang tidak benar, karena **path upload di server tidak punya ekstensi**
> (`/tmp/php1234`): parser tidak bisa tahu formatnya dari path, jadi `parse()`
> harus menerima **ekstensi asli dari klien** (`?string $originalExtension`).
> Akibatnya ikut berubah: `BulkUserImportService` (satu baris meneruskan
> ekstensi), `AppServiceProvider` (ikatan parser jadi komposit),
> `UserImportController` (`create()` + `templateXlsx()` baru),
> `routes/web.php`, dan kedua halaman. Jadi **5 berkas, bukan 1**. Catatan ini
> ditulis supaya tidak ada yang mencari "kenapa tidak cuma satu kelas".
>
> **4. Dua bug yang HANYA ketahuan karena ada test.** Keduanya sudah tertulis
> di `XlsxUserParser` sebelum test pertama dibuat, dan tidak akan pernah
> terlihat dari membaca kode:
>
> (a) Blok `use` kehilangan awalan `PhpOffice\` (`use Spreadsheet;`,
> `use PhpSpreadsheet\IOFactory;`), jadi impor `.xlsx` gagal TOTAL dari
> percobaan pertama. Yang membuatnya berbahaya: `catch (Throwable)` di
> `load()` menangkap `Error` juga, lalu melaporkannya sebagai "simpan
> ulang dari Excel sebagai .xlsx" -- admin disuruh melakukan sesuatu
> yang tidak akan pernah memperbaiki masalahnya, sementara bug koding
> kita tidak pernah masuk log. Sekarang `catch (Exception)` saja.
> **Pelajaran: jangan tangkap `Throwable` di lapisan yang menulis
> pesan untuk pengguna.**
> (b) Deteksi header "baris pertama yang tidak kosong adalah header" --
> kebalikan persis dari klaim di docblock kelasnya, dan salah justru
> di kasus yang paling sering (baris judul di atas header). Diperbaiki
> dengan mencari baris yang cocok di minimal DUA nama kolom impor.
>
> **5. Verifikasi non-vacuous.** Yang disabotase lalu dikembalikan:
> deteksi header (3 test gagal), batas baris, batas ukuran, penolakan `.xls`,
> dan round-trip template. Ditolak atas alasan teknis: test batas ukuran
> memakai berkas dummy, bukan workbook 2 MB sungguhan, karena workbook asli
> menghabiskan 128 MB di suite penuh. Test yang bisa mati tergantung urutan
> test sebelumnya adalah test yang salah, bukan bukti yang lebih kuat.
>
> **6. `.xls` lawas ditolak dengan pesan yang bisa ditindaklanjuti.** Pembaca
> `.xls` tersedia di pustaka yang sama, tapi mengaktifkannya berarti
> memelihara dua jalur format biner yang sangat berbeda. Pesannya menyuruh
> admin membuka berkas di Excel lalu _Simpan ulang_ sebagai `.xlsx`, atau
> mengekspor ulang datanya sebagai CSV.
>
> **Nol perubahan pada:** skema tabel, migration, model lain, auth,
> `UserProfileRules` (validasi tetap satu sumber), scoring, dan `.env`.

### Catatan Teknis № 60 — Ganti kata sandi mandiri (8.6): penahanan sistem, dan empat jebakan yang hanya muncul saat dijalankan

> **Satu kolom, satu middleware, dua halaman.** `users.must_change_password`
> (boolean, `default(false)`), middleware `password.changed` yang membungkus
> **seluruh** rute aplikasi, form `GET|PUT /account/password`, dan halaman
> `GET /forgot-password`. Tidak ada email, tidak ada token reset, tidak ada
> tabel baru.
>
> **1. `default(false)` adalah keputusan keamanan, bukan kenyamanan.**
> Tiga alternatif ditolak: (a) `default(true)` + backfill memaksa seluruh
> akun berjalan — termasuk akun demo di seeder — mengganti sandi pada
> versi berikutnya, dan "kenapa sistem ini minta saya ganti sandi?" bukan
> pesan yang bisa dijawab admin dengan benar; (b) menandai hanya baris
> hasil impor butuh mengetahui asal-usul setiap baris, yang tidak
> disimpan di mana pun (`BulkUserImportService` tidak menulis kolom
> penanda); (c) flag berbasis sesi hilang begitu server restart. Yang
> dipilih: kolom melekat pada akun, dan hanya tiga jalur penulisan
> `UserManagementService::create()`, `::resetPassword()`, dan
> `BulkUserImportService::import()` yang mengangkatnya — satu titik,
> tertutup bersamaan.
>
> **2. Middleware membungkus aplikasi, bukan menempel per rute.**
> Strukturnya: `Route::middleware('auth')->group { logout, account/password,
Route::middleware('password.changed')->group { …seluruh aplikasi… } }`.
> Konsekuensinya rute baru di masa depan **otomatis** terkunci tanpa harus
> diingat-ingat. Keputusan yang paling gampang salah di sini adalah
> menempatkan kedua rute `account/password` DI DALAM kelompok itu — ia akan
> langsung menolak halaman form-nya sendiri. Allowlist di middleware
> (`account.password.edit`, `account.password.update`, `logout`) tetap ada
> karena middleware juga dipasang lewat `web`-equivalent pada jalur lain;
> jangan pernah menambah `users.*` ke sana.
>
> **3. Balasan berbeda untuk dua tipe klien.** HTML → `redirect()` ke form
>
> - flash `warning`. JSON (`$request->is('api/*')` **atau**
>   `$request->expectsJson()`) → `403` tanpa redirect, karena autosave /
>   heartbeat / tombol Kumpulkan memakai `fetch()` dan redirect yang diikuti
>   oleh `Response.json()` menghasilkan galat parsing yang tercatat di konsol
>   sebagai "simpan gagal" — akun terkunci akan terlihat seperti gangguan
>   autosave, bukan permintaan ganti sandi.
>
> **4. Mencegah tiga putaran redirect.** Tanpa pemeriksaan, rantainya:
> login → `intended(beranda)` → `/` → beranda → middleware → form. Yang
> diperbaiki: `LoginController` mengarah ke form **tanpa `intended()`**
> saat flag aktif, dan rute `/` sendiri memeriksa flag lebih dulu (satu
> redirect saja, satu flash yang tidak terbuang). `password.expired` tidak
> dipakai karena `Illuminate\Session\Middleware\AuthenticateSession`
> berada di bawah `password.changed` — memberi nama middleware yang sama
> dengan milik Laravel adalah penghematan satu nama yang mahal harganya.
>
> **5. Form ganti sandi ada di luar penahanan, dan sengaja begitu.** Halaman
> yang paling tidak mungkin disalahkan adalah yang selalu bekerja pada
> `$request->user()`: tidak ada `users.id` di URL maupun body. `logout`
> masuk allowlist untuk alasan yang sama — mengunci jalan keluar tidak
> mengamankan apa pun, hanya membuat akun yang sandinya tidak diingat tidak
> bisa keluar dengan rapi.
>
> **6. Empat jebakan yang hanya muncul saat dijalankan.** (a) **Model
> hasil factory membaca `null`**, karena kolom itu tidak ikut di `INSERT`
> dan model tidak di-refresh; `cast('boolean')` meneruskan `null` apa
> adanya lalu melempar `TypeError` pada tipe kembalian `bool`. Diperbaiki
> dua arah: factory menulis `must_change_password => false` (sama seperti
> `is_active`), dan `User::mustChangePassword()` meng-cast `(bool)` dengan
> komentar yang menjelaskan alasannya. (b) **`{session}` di rute ujian
> menemui 404 sebelum middleware bicara** — `SubstituteBindings` ada di
> daftar prioritas Laravel sehingga berjalan lebih dulu; test JSON dipindah
> ke `student.dashboard` sebagai perwakilannya, bukan membuat sesi ujian
> lengkap hanya untuk satu asersi. (c) **Dua `<form>` bersarang** di dalam
> satu `<x-card>` — peramban membuang bentuk dalam bentuk, jadi tombol
> Keluar dipindah ke luar `<form>` utama setelah `</form>`. (d) **`↩`
> typo**: `Edit` menyisipkan `// end password.changed` sebagai penanda
> sementara; penanda itu harus dihapus, bukan ditinggalkan di file rute.
>
> **7. Flash `warning` tidak pernah tercapai sebelum 8.6.** `Toast.warning`
> sudah ada di `toast.js` sejak lama, tapi `app.js`, `app.blade.php`, dan
> `guest.blade.php` hanya mengenal `success`/`error`/`info` — jadi
> `->with('warning', …)` jatuh ke cabang `else` dan tampil sebagai info
> biru. Ketiganya ditambahkan; tanpa perbaikan ini banner "wajib ganti
> sandi" akan tampil sebagai pesan netral.
>
> **8. Sidebar menyembunyikan menu yang pasti ditolak.** Saat flag aktif,
> hanya grup **AKUN** (Ganti Kata Sandi) dan Log Out yang tampil. Ini
> konsistensi tampilan, bukan pertahanan: middleware sudah menolak
> halaman-halaman itu, dan menampilkan tautannya hanya menyiapkan
> pengguna untuk dipantulkan satu per satu. Identitas pengguna di topbar
> ikut menjadi tautan ke halaman yang sama sebagai pintu kedua yang tidak
> bergantung pada sidebar (topbar hilang di bawah `sm`, sidebar hilang
> saat drawer tertutup).
>
> **9. Rate limit per-pengguna, bukan per-IP.** `account-password`,
> 10/menit. Satu lab komputer sekolah berbagi satu IP; batas per-IP akan
> membuat sekelompok siswa yang bergantian mengganti sandi saling
> menjatuhkan. Yang ditahan bukan orang asing (validasi
> `current_password` sudah menahannya), melainkan seseorang yang **sudah**
> masuk akunnya dan sedang menebak-nebak sandi temannya.
>
> **10. Test lama yang berubah: SATU.**
> `ExamEntryTest::test_sidebar_siswa_memuat_link_menu_ke_daftar_ujian`
> menuntut daftar entri yang persis `['Dasbor', 'Ujian']`, kini
> `['Dasbor', 'Ujian', 'Ganti Kata Sandi']`. Ia sengaja **diperbarui,
> bukan disaring** — mengeluarkan entri baru lewat `array_slice` akan
> membuat test ini kehilangan sebagian besar nilainya. Test regresi
> intinya (entri "Ujian" harus ada, href-nya persis) tetap terjaga,
> dan `assertSame`-nya tetap menolak entri tak terduga berikutnya.
>
> **11. Verifikasi.** `php artisan test` **517 hijau / 1988 assertion**
> (17 test baru: 11 `ChangePasswordTest`, 5 `ForgotPasswordTest`, 1
> `UserBulkImportTest`); `vendor/bin/pint --test` 166 file bersih;
> `npm run build` sukses.

### Catatan Teknis № 61 — Kapasitas impor massal 500 → 5.000 baris (8.3): empat jebakan yang hanya muncul di skala

> **Konteks.** Batas `MAX_ROWS = 500` / `MAX_KILOBYTES = 2048` menolak berkas
> siswa sekolah menengah yang sah. Perluasan ke 5.000 baris memakai Opsi B
> (target ±5.000 baris; php.ini di server boleh diubah; pratinjau boleh
> dipaginasi + filter). Empat jebakan berikut **tidak muncul di 500 baris**
> dan tiga di antaranya baru ketahuan saat test 5.000 baris dijalankan —
> persis pola Catatan Teknis № 59: "tidak akan pernah ketahuan tanpa test".

> **1. Hash per baris = ±50 menit untuk 5.000 baris.** Di `BCRYPT_ROUNDS=12`
> satu `Hash::make()` terukur ±597 ms. Yang lama meng-hash per baris lewat cast
> `hashed` (500 baris ≈ ±5 menit); di 5.000 baris itu ±50 menit hashing murni.
> Kini hash dijalankan **sekali per batch** di `BulkUserImportService::import()`
> dan hasilnya diberikan ke `create()`. Cast `hashed` mempertahankan nilai yang
> sudah ter-hash selama `Hash::verifyConfiguration()` lolos (konfigurasi sama),
> jadi tidak ada hash ganda. Test membuktikannya tanpa `Hash::check` per baris
> (yang juga ±0,6 dtk/baris!): seluruh batch harus berbagi **satu string hash
> yang sama** (`assertSame($first->password, $last->password)`), plus satu
> `Hash::check` sebagai sampel.

> **2. O(n²) memori karena `use ($seen)` by value.** Validasi per baris
> membangun Validator dengan aturan unik yang mengecek array identifier
> (`$seen`). Closure menangkapnya **by value**, jadi baris ke-N menyalin array
> berisi N identifier: total = 1+2+…+5000 ≈ 12,5 juta entri ≈ ±750 MB →
> "Allowed memory size of 134217728 bytes exhausted" di `preview()`. Perbaikan:
> `use (&$seen)` (referensi) — aman karena validasi selalu **sinkron** (dipicu
> `errors()->messages()`), dan identifier baris saat ini didaftarkan _setelah_
> validasinya sendiri, jadi semantik "satu baris tidak menandai dirinya
> duplikat" tidak berubah.

> **3. `max_input_vars=1000` membatasi pilihan baris.** 5.000 checkbox
> `rows[]` = 5.000 variabel POST; PHP diam-diam membuang sisanya → impor
> terpotong tanpa pesan. Solusi: pilihan dikirim sebagai **satu** field
> `rows_compact="2-4,10,12-15"` (rentang), diserialisasi `import.js` dari
> seleksi lintas halaman (`sessionStorage`, kunci = token pratinjau acak),
> di-ekspansi + digabung dengan `rows[]` di
> `ImportUserStoreRequest::prepareForValidation()` (guard: format regex,
> ekspansi berhenti di `MAX_ROWS+1` sehingga `"1-1000000000"` tidak pernah
> mengalokasikan satu miliar entri, total gabungan ≤ `MAX_ROWS`). Tanpa JS
> formulir tetap bekerja per halaman. Sebagai lapisan kedua, aturan `rows`
> diberi `max:MAX_ROWS`.

> **4. `.xlsx` 5.000 baris meledakkan memori _sebelum_ kode kita berjalan.**
> `PhpSpreadsheet` memuat **seluruh** workbook ke memori. Dua-pass
> `ChunkReadFilter` di `XlsxUserParser`: pass 1 membaca `1..1000` untuk
> menemukan baris header; pass 2 membaca `1..(header + MAX_ROWS + 1)` —
> jendela ini menjamin baris ke-`MAX_ROWS + 1` selalu ikut terbaca, jadi
> berkas yang melebihi batas tetap **ditolak, bukan terpotong senyap**.
> `setReadDataOnly(true)` memangkas memori dengan membuang gaya sel. Fail-safe:
> kalau pass 2 menemukan baris header berbeda dari pass 1 (berkas dengan
>
> > 1000 baris judul yang tidak realistis), berkas ditolak dengan pesan jujur —
> > tidak ada jalur pemotongan senyap.

> **Paginasi + filter (server).** Halaman pratinjau menampilkan 100 baris
> (`$paginator->links()` bawaan, konsisten dengan 5 halaman lain). Filter
> `status=all|error|valid` dan `search` (nama/NIS) dijalankan di **server**
> atas daftar baris utuh di session, jadi tidak ada JavaScript yang bisa
> direkayasa. Angka statistik di kartu ringkasan tetap dihitung dari seluruh
> pratinjau, bukan halaman aktif.

> **Server (di luar repo, wajib diterapkan manual).** php.ini:
> `upload_max_filesize=8M`, `post_max_size=16M`, `memory_limit=512M`,
> `max_execution_time=120`. `max_input_vars` **tidak perlu** diubah berkat
> `rows_compact`. Kalau memakai nginx: `client_max_body_size 16m`. `.env`
> tidak disentuh.

> **Verifikasi.** `php artisan test` **526 hijau / 2054 assertion** (9 test
> baru: 5000 end-to-end incl. bukti hash-once, 5001 ditolak saat parse,
> `rows_compact` pilih-tertentu/rentang/gabung/format rusak/melebihi batas,
> paginasi 3 halaman, filter status + pencarian); `vendor/bin/pint --test`
> 166 file bersih; `npm run build` sukses. Test batas `.xlsx` ikut naik ke
> 5000/5001 baris (membaca konstanta) dan lulus lewat reader dua-pass.

> **Smoke test HTTP browser-setara (2026-10-06): 29/29 PASS.** Karena
> `tools.browser.*` butuh OpenCode Desktop (tidak tersambung), skenario
> A–H dijalankan lewat skrip PHP + cURL (`smoke.php`, cookie jar + CSRF):
> A) login `admin`; B) unggah CSV 5.000 → pratinjau 5000/5000/0; C) paginasi
> hal 1/2/50/51 (=baris 2-101, 102-201, 4902-5001, halaman di luar batas
> dipatok); E) simpan semua via `rows_compact=2-5001` → flash 5.000 akun,
> DB 5000 user + bukti hash-once + `must_change_password`, pratinjau dibuang
> setelah simpan; D) seleksi lintas halaman `2-4,5000-5001` → 5 akun
> (906001-906003, 910999, 911000), plus tolak format `1-5`/`4-2` dan
> overflow `2-5002`; F) file 1 baris rusak → filter `status=error|valid` +
> `search` nama/NIS + baris rusak terpilih ditolak server; G) 5.001 baris
> ditolak; H) 5 MB ditolak "Ukuran berkas maksimal 4 MB". Satu kegagalan
> awal (H) ternyata **masalah lingkungan, bukan kode**: ada dua instance
> `php artisan serve` yang masih hidup — instance lama (sebelum php.ini
> diubah ke 8M) tetap memegang port 8000 sehingga upload 5 MB ditolak PHP
> dengan pesan default "The file failed to upload." Setelah instance lama
> dimatikan dan server dinyalakan ulang, H lolos. User uji (5.005) dihapus
> terarah dari DB setelah smoke — tidak perlu `migrate:fresh --seed`.

### Catatan Teknis № 62 — Deployment Docker ke VPS: lima jebakan yang hanya muncul saat membangun image

> **Konteks.** Repo tidak punya Dockerfile/`compose.yaml` sama sekali; target
> deploy: Caddy (auto-HTTPS) → nginx (statis + FastCGI) → `php:8.5-fpm-alpine`
> → MySQL 8.4, plus service `scheduler` untuk `exam:enforce-idle`. Perubahan
> backend terkecil yang sah: `bootstrap/app.php` + 1 blok FastCGI di nginx
> (lihat jebakan № 5). Lima masalah berikut baru terlihat **saat build image
> dan smoke HTTP dijalankan** — tidak ada yang muncul dari membaca kode.

> **1. Image `composer:2` tidak punya `ext-gd`.** `composer install` gagal
> karena phpoffice/phpspreadsheet mewajibkan ext-gd. Solusi: ekstensi
> di-compile di stage `base` (php-fpm), lalu binary composer di-`COPY --from=composer:2`
> ke stage deps yang berbasis `base` — platform sama dengan runtime.

> **2. `composer.lock` butuh PHP ≥ 8.4.1 meski `composer.json` bilang `^8.3`.**
> `laravel/framework` v13.33.0 + symfony 8.x yang terkunci sudah di atas
> 8.4.0 (lock dibuat di PHP 8.5 lokal). Base image yang benar:
> `php:8.5-fpm-alpine`, bukan 8.3 — kalau tidak, `composer install` menolak
> seluruh lock file.

> **3. `docker-php-ext-install` pada ekstensi yang SUDAH ada di base = error
> "cp: can't stat 'modules/\*'"** (docker-library/php#1049). `php:8.5-fpm-alpine`
> sudah meng-compile mbstring, fileinfo, dan Zend OPcache; memanggil
> `docker-php-ext-install` untuk mereka gagal di `make install`. Cukup install
> yang benar-benar belum ada: `pdo_mysql gd zip exif` (gd dikonfigurasi
> `--with-freetype --with-jpeg`; `zip` butuh `libzip-dev`). Ekstensi DOM/XML
> sudah bawaan PHP. `intl` sengaja dilewati (tidak diwajibkan, hemat ±40MB).

> **4. `bootstrap/cache/packages.php` dari mesin dev merusak boot image.**
> Manifest provider hasil `package:discover` di workspace lokal mereferensikan
> paket `--dev` (laravel/dusk) yang TIDAK ada di vendor image (`--no-dev`) →
> **setiap** `php artisan` di container mati dengan
> `Class "Laravel\Dusk\DuskServiceProvider" not found`. Perbaikan: hapus
> `packages.php` + `services.php` di image; Laravel meregenerasinya dari
> `vendor/composer/installed.json` saat boot pertama. (Sekaligus alasan
> `package:discover` di entrypoint berjalan untuk semua mode, bukan hanya
> produksi.)

> **5. URL yang digenerate tetap `http://` padahal publik HTTPS.**
> `UrlGenerator` memakai `request->root()` (scheme request aktif), bukan
> `APP_URL` — di belakang Caddy→nginx internal, scheme aktifnya http, jadi
> Location/route() menghasilkan `http://localhost/...` (redirect loop 308 di
> proxy). Fix produksi yang benar: `$middleware->trustProxies(at: '*')` di
> `bootstrap/app.php` + nginx `fastcgi_param HTTP_X_FORWARDED_PROTO $scheme;`
> (nginx MENIMPA header klien → aman mempercayai proxy). Efek samping yang
> diinginkan: cookie sesi otomatis `secure; httponly; samesite=lax`.

> **Verifikasi (2026-10-06).** `docker compose config` valid; image
> `edulock-app:latest` (230MB); `docker compose up -d --build` → 5 kontainer,
> db & nginx healthy; `/up` 200. Smoke HTTP Docker (`smoke-docker.php`,
> salinan smoke.php dengan BASE `https://localhost` + SSL off): **29/29 PASS**
> (A login, B unggah 5.000 → pratinjau 5000/5000/0, C paginasi 1/2/50/51,
> E simpan 2-5001 → flash + pratinjau dibuang, D seleksi lintas halaman + 3
> format ditolak, F baris rusak + filter/search + baris rusak ditolak server,
> G 5.001 ditolak, H 5MB ditolak — sama persis dengan hasil server lokal).
> Verifikasi SQL terpisah di MySQL container: 5.000 user, `COUNT(DISTINCT
password)=1` (hash-once), `must_change_password=5000`, email sampel benar,
> 5 akun lintas halaman tersimpan. Scheduler: `schedule:work` + `exam:enforce-idle`
> jalan tiap menit (530ms DONE). Headers: HSTS, nosniff, X-Frame-Options.
> Dbseed admin manual sekali: `docker compose run --rm app php artisan db:seed --force`.
> Menurut kebijakan repo, seed dipisah dari migrate; cleanup user uji pakai
> `DELETE` terarah (5.005 baris), bukan `migrate:fresh --seed`.

### Catatan Teknis № 63 — Paksa layar penuh, watermark, dan blokir cetak (1B3c): enam keputusan yang mengikat

> Sub-tahap ini membatalkan **sebagian** Catatan № 28b (fullscreen kini
> dipaksa) dan memperbarui `prd.md` § 2B: kata "menjeda ujian" diganti
> "modal pemblokir" — karena backend memang sengaja tidak diubah sama
> sekali. Yang dikunci:

**1. `<dialog>` native, BUKAN `<x-modal>` — alasannya perilaku, bukan selera.**
Driver `modal.js` menutup dialog lewat Escape dan klik backdrop. Gerbang &
modal paksa kembali justru harus TIDAK bisa ditutup selain lewat tombolnya;
kalau bisa, aturan layar penuh kehilangan makna. `showModal()` juga
memberikan focus trap + inert pada latar + top layer tanpa satu baris JS
tambahan, sementara panel di dalamnya memakai kelas yang sama persis dengan
panel `<x-modal>` (`rounded-lg border-line bg-neutral p-6 shadow-lg`) supaya
visual konsisten tanpa menduplikasi komponen. Backdrop `::backdrop` dibuat
dengan `color-mix(in srgb, var(--cbt-brand) 40%, transparent)` = warna yang
sama dengan `bg-brand/40` modal lain — token lama, bukan hex baru.

**2. Markup tersembunyi sampai JS memanggil `showModal()` — progresif, bukan
jebakan.** Kalau JS gagal total (blok `#exam-config` hilang, `room.js`
diedit rusak), gerbang tidak pernah muncul dan ujian tetap terbaca —
daripada layar terkunci oleh overlay yang tidak punya yang menutup. Perangkat
tanpa fullscreen API (`document.fullscreenEnabled === false`, mis. iPhone)
mendapat penanda `documentElement.dataset.fullscreenGate = 'unsupported'`:
gerbang & modal dilewati SENYAP tanpa peringatan. Keputusan produknya:
mengizinkan ujian, bukan menolak siswa karena batasan perangkat yang tidak
bisa ia ubah. Nilai dataset (`ready`/`unsupported`/`absent`) juga dipakai
test Dusk supaya tidak menebak apakah headless Chrome mendukung fullscreen.

**3. Gagal re-entry → tutup modal + tetap catat, bukan kunci siswa.**
Kalau peramban menolak `requestFullscreen()` ulang (gesture kadaluarsa),
opsinya hanya dua: modal tidak pernah bisa ditutup = siswa terkunci di luar
ujian sampai `deadline`, atau tutup + catat jejaknya. Yang dipilih kedua:
`onResumeDenied` → `guard.record('fullscreen_exit')`. Konsekuensinya jujur
dicatat: pelanggaran TIDAK menutup sesi (Catatan № 19), jadi `fullscreen_exit`
hanya menggerakkan ambang tandai merah di laporan pengawas.

**4. SATU antrean untuk semua pelanggaran.** `fullscreen.js` tidak punya
`fetch()` sendiri; semuanya lewat `guard.record()` yang memakai throttle
global 3000 ms + `drain()` cap 5 (Catatan № 24/29). Menambah jalur
pengiriman kedua akan membakar kuota `exam-poll` (30/menit, dibagi
heartbeat 3/menit) — dan heartbeat yang terpotong membuat 1C menutup sesi
yang sedang dikerjakan dengan benar. Enum bertambah jadi **10 jenis**
(6 bobot 0 + 4 bobot 1); `MAX_DRAIN_PER_FLUSH` tetap 5, hitungannya di
Catatan № 29 tetap berlaku.

**5. Pemblokiran cetak/gambar = tiga lapis, masing-masing jujur soal batasnya.**
(a) Keyboard: `PrintScreen`/`Ctrl+P` ditahan `preventDefault` + satu toast
per sesi + log `screenshot_attempt` (enum baru bobot 0, tanpa migrasi —
bobotnya 0 karena ini blokir-ringan-sejauh-mungkin, sama seperti 1B3a).
(b) Cetak via menu peramban: `beforeprint` tidak bisa dibatalkan andal,
jadi yang menjaga adalah `@media print { body.exam-body { display: none } }`
— yang tercetak halaman kosong, DAN `beforeprint` tetap dicatat senyap.
(c) Rekam layar via API: header `Permissions-Policy: display-capture=()`
di middleware `SendSecurityHeaders` (grup `web` seluruhnya — murah, satu
titik lupa kalau per-rute). **Yang TIDAK bisa dilakukan: memblokir
PrintScreen OS, Snipping Tool, Win+Shift+S, Alt+Tab, atau kamera HP** —
tidak ada API peramban untuk itu. Jangan pernah menjual "screenshot mati
total" ke stakeholder; lapisan PC lab dan cara menjelaskannya ada di
`skills/pc_lockdown.md` (termasuk fakta bahwa registry Chrome
`DisableScreenshots` hanya berlaku di ChromeOS).

**6. Watermark identitas: kanvas 200% layar yang dirotasi, bukan grid rapat.**
24 butir (label nama+NIS diulang 2× per butir) dalam flex-wrap
`space-around` pada `position: fixed; inset: −50%` lalu `rotate(−24°)`:
sudut viewport mana pun terjangkau tanpa JS pengulang, dan jumlah baris
menyesuaikan sendiri (layar 375px mendapat baris lebih rapat, 1440px lebih
lebar). `z-index: 30` di atas header (z-20) supaya ikut terekam di
screenshot, di bawah modal (z-40) & toast (z-50) supaya tidak pernah
menutupi dialog; `pointer-events-none` + `user-select: none` supaya tidak
menghalangi klik maupun seleksi teks. Tanpa hex baru: token `secondary`.
Jangan menampilkan angka pelanggaran apa pun di gerbang/modal
(Catatan № 25) — teksnya murni instruksi, bukan ancaman berhitung.

**Amendemen (2026-10-07, masukan user): intensitas & kepadatan DITURUNKAN.**
Versi awal — 48 butir ×3 label, `opacity 0.25`, `weight 600`, gap
3rem/4rem — terbukti mengganggu konsentrasi membaca soal saat dicoba
langsung: garis diagonalnya memotong baris baca, padahal distraksi
justru musuh utama ruang ujian. Kini **24 butir ×2, opacity 0.08,
weight 500, gap 4rem/6rem** (±15–20% noise visual lama). Yang TIDAK
berubah dan jangan diubah: yang dibutuhkan fungsi jejak hanyalah
PIKSEL ikut terekam — screenshot menangkap persis apa yang dirender
dan kontras jejak bisa dinaikkan saat analisis, jadi keterbacaan
watermark bukan syarat keberhasilan; posisi z-30, rotasi −24°, dan
`pointer-events-none` tetap. Opsi "hapus watermark total" sempat
dipertimbangkan dan ditolak: tanpa jejak sama sekali, kebocoran
screenshot tidak bisa dilacak dari sisi aplikasi. Kalau nanti ada
keluhan baru, satu angka `opacity` yang disesuaikan — jangan menambah
butir kembali tanpa alasan.

**Verifikasi (2026-10-07).** `php artisan test` seluruh hijau (527 test,
termasuk `EnumTest` — `screenshot_attempt` bobot 0, `countedValues` tetap 9
karena hanya bobot 1 yang dihitung), `node --test` hijau (28 test: uji
`shortcuts.js` murni + drain 10 jenis), `npm run build` OK, Pint bersih,
dan `php artisan dusk` hijau 14/14 — dua test alur ujian + seluruh test
responsivitas menutup gerbang lewat `Concerns\DismissingFullscreenGate`
sebelum interaksi. Test memakai KLIK PROGRAMATIK (bukan klik WebDriver):
klik JS tidak punya user activation, `requestFullscreen()` ditolak,
gerbang ditutup lewat `finally` tanpa pernah masuk fullscreen — jalur
degradasi yang justru divalidasi, tanpa bergantung pada dukungan
fullscreen Chrome headless. Jebakan yang ditemukan saat verifikasi: Dusk
men-prepend `return ` ke skrip `waitUntil` yang tidak diawali `return `,
jadi skrip multi-perintah `const ...; return ...` berubah jadi `return
const ...` dan gagal diam-diam sampai timeout — semua skrip `waitUntil`
harus SATU ekspresi yang diawali `return `.

## 1B0 - Migrasi UI ke `DESIGN_SYSTEM.md` (Sub-tahap, Selesai)

> **Nol perubahan backend:** tidak ada migration, model, controller, route,
> auth, validasi, `ExamSessionService`, parser Word, scoring, atau `.env`.
> Semua kontrak DOM dan string yang dikunci test (LoginTest,
> StudentVisibilityTest, ExamEntryTest) dipertahankan — 105 test / 518
> assertion hijau, `node --test` 23 hijau, `pint` 83 file bersih.

1. **Token dasar & komponen:** `resources/css/app.css` ditulis ulang
   (sumbu brand baru, dark mode, radius sm/md/lg/xl/pill, tipografi
   display-h1-h2-h3-label-caption, `:focus-visible` outline brand,
   `@layer components` `.cbt-card`/`.exam-body`/`.exam-nav-saving`/`.exam-guard`).
   Komponen ditulis ulang: button/badge/card/input/alert/modal/label/
   menu-link/toast/stat/icon (ikon SVG hand-drawn baru).
2. **Auth:** `layouts/guest.blade.php` → panel navy kiri + form putih kanan;
   `auth/login.blade.php` → toggle lihat sandi lewat slot `trailing` baru di
   `components/input.blade.php` (fix posisi tombol), "Lupa kata sandi?"
   jadi `<span aria-disabled>` (tidak ada route = backend), NIS/NIP dipertahankan.
   JS baru: `resources/js/auth/password-toggle.js`.
3. **App shell:** `partials/sidebar.blade.php` (navy, dikelompokkan,
   identitas + logout POST di bawah, drawer mobile), `partials/topbar.blade.php`
   (hamburger `data-sidebar-toggle`, breadcrumb peran, identitas, toggle tema),
   `layouts/app.blade.php` (`bg-page`, header `text-h1`, container toast mentah
   `#toast-container`, blok flash dipertahankan). JS baru: `resources/js/sidebar.js`
   (drawer + backdrop `bg-brand/40` + Escape).
4. **Ruang ujian:** `layouts/exam.blade.php` header navy + slot
   `$textSizeControls`/`$timer`/`$navigation`; `exam/room.blade.php` dua kolom
   di `lg` (soal kiri, "Daftar Nomor Soal" sticky kanan + legenda),
   `id="exam-config"` (JSON_UNESCAPED_SLASHES) + semua hook `data-*` dipertahankan.
   JS selaras: `room.js` (`ring-brand`, navy text scale), `toast.js`,
   `autosave.js` (`NAV_STATES` → brand).
5. **Kartu token & halaman lain:** `exam/index.blade.php` didesain ulang
   (header navy, **tanpa** angka jatah pelanggaran — keputusan № 25),
   pesan keamanan hanya menyebut fitur yang benar-benar aktif (klaim jujur).
6. **Verifikasi:** `npm run build` OK; `php artisan view:cache` OK;
   setiap class string yang di-toggle JS divalidasi ada di CSS hasil build
   (grep otomatis, termasuk `rounded-pill`, `tracking-display`,
   `bg-brand/5`, `text-white/70`, ring/focus brand).

## 1B3a + 1B3b — Anti-Cheat Client (Sub-tahap, Selesai)

> Cakupan: 5.6 (bagian ringan) · 7.5 · 7.6
> **Nol perubahan backend.** Endpoint `POST .../violation`, enum bobot, dan
> rate limiter sudah siap sejak 1A — yang dikerjakan murni sisi client
> (`resources/js/exam/guard.js` + `guard-queue.js`).
> ✅ Selesai 2026-09-28: 105 test Laravel / 518 assertion hijau,
> `node --test` 24 hijau, `pint` 83 file bersih, `npm run build` OK.

1. **`resources/js/exam/guard.js` + `guard-queue.js` (baru di sub-tahap ini).**
   Modul per tanggung jawab, seperti `autosave.js`: pasang listener, kirim log,
   jangan pernah menyentuh state jawaban. `guard.js` memuat semua handler;
   `guard-queue.js` memuat throttle global + `MAX_DRAIN_PER_FLUSH`.
2. **Blokir yang dicegah total di client:** `contextmenu` · `copy` · `cut` ·
   `paste` (kecuali di `textarea`) · `selectstart` · `user-select: none` pada
   area soal. Semuanya dicegah dengan `preventDefault()`, dan tetap `POST` log
   bobot 0 supaya ada jejaknya. **F12 / Ctrl+Shift+I/J/C bukan blokir bobot 0:**
   dicatat `devtools` bobot 1 (keputusan enum 9.3, lihat Catatan № 28),
   `preventDefault()` tetap dipanggil.
3. **WAJIB: `paste` tidak diblokir di `<textarea>` soal uraian.** Alasannya bukan
   sekadar rasa enak saat memakai aplikasi: `random_questions` + `deadline` server +
   `paste` yang tetap di-log bobot 0 adalah tiga pengaman nyata yang
   menggantikan pemblokiran, dan ketiganya sudah ada. Yang ditolak `paste`
   cuma di luar field jawaban.
4. **Throttle client-side, bukan satu request per event.** Lihat Catatan № 24:
   `exam-poll` 30/menit dibagi dengan heartbeat, jadi violation harus dibatasi
   ~1 per 3 detik (throttle GLOBAL di `guard-queue.js`) + satu `drain()` saat
   `pagehide`. Cap `drain()` tetap 5 meski jenis jadi 9 — lihat Catatan № 29.
5. **Perilaku yang TIDAK bisa dibuktikan tanpa browser tool** dan harus
   jujur disebut begitu di laporan: `preventDefault()` benar-benar menahan
   menu konteks, `user-select: none` benar-benar menahan seleksi, focus trap
   modal benar-benar mengurung tab, animasi modal benar-benar jalan, dan
   debounce 500 ms benar-benar menahan request. Yang bisa dibuktikan hanya
   bentuknya: file ter-build, hook DOM ada, kontrak JSON cocok, dan log
   yang benar-benar sampai ke database saat diklik manual.

### Keputusan yang sudah dikunci (bukan asumsi lagi)

> Semula bagian ini berisi pertanyaan terbuka ke user. Semuanya sudah terjawab,
> jadi dipindahkan ke sini sebagai keputusan supaya tidak dibaca ulang sebagai
> tugas yang masih menggantung.

- ✅ **PRD § 2A "modal konfirmasi ganda" dibaca sebagai (a):** satu modal dengan
  tombol Batal / Kumpulkan. Bukan dua modal beruntun, bukan konfirmasi lalu
  countdown. Diimplementasikan sebagai `<x-modal name="exam-submit">`. Ini bukan
  penyimpangan dari PRD — yang ditulis PRD adalah _bentuk_ experience-nya, dan
  (a) adalah satu-satunya bacaan yang sekaligus memenuhi "konfirmasi" dan
  tidak menambah langkah yang tidak bisa dibatalkan.
- ✅ **Angka "sisa batas pelanggaran" tidak ditampilkan ke siswa** (keputusan user).
  Field `remaining_violations` masih dikirim di `state()` karena Fase 3
  butuh; yang dihapus hanya render-nya. Ada test yang mengunci.
- ✅ **Tidak ada toleransi kecurangan, dan tidak ada strike sama sekali.**
  Wujudnya: blokir ringan dicegah total, bobot 0, tidak pernah menutup sesi.
- ✅ **Siswa tidak diberi tahu batas/jatah pelanggaran.**
- ✅ **`exams.max_violations` berubah peran** dari kill switch menjadi **ambang
  tanda merah** di laporan pengawas (Fase 3). Tidak ada migrasi karena tipe
  datanya tidak berubah — hanya pembacaannya.

## 2A — Bank Soal (Sub-tahap, Selesai — 2026-09-28)

> Cakupan: item **4.1** (PRD § 2D) — CRUD soal, filter, editor rich-text
> vanilla, unggah gambar, soft delete.
> ✅ **145 test Laravel / 626 assertion hijau**, `node --test` 24 hijau,
> `pint` 91 file bersih, `npm run build` OK.
> **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration, seeder,
> `.env`, render ruang ujian (Catatan № 31). Dasbor guru hanya diberi angka
> yang tadinya placeholder 0.

1. **Backend.** `app/Http/Controllers/QuestionController.php` (baru) — index
   (filter kata kunci + mapel + kategori), create / edit / store / update /
   destroy; otorisasi via `QuestionPolicy` (ada sejak Fase 0) — `Controller`
   dasar kini memakai trait `AuthorizesRequests`. `app/Http/Requests/Question/
StoreQuestionRequest.php` + `UpdateQuestionRequest.php` — validasi per jenis:
   pilihan ganda butuh 2–5 opsi label A–E + kunci yang harus menunjuk opsi
   terisi (`after()`), uraian wajib menyimpan `options_json`/`correct_answer`
   = `null`. `app/Services/QuestionBankService.php` (baru) — sanitasi HTML,
   bangun payload `options_json` (kontrak `ExamSessionService::buildOptionMap()`:
   key = label asli), simpan ganti/hapus gambar di disk `public`
   (`storage/app/public/questions`). Rute `questions.*` menggantikan
   placeholder `coming-soon`; nama `questions.index` + middleware
   `role:admin,guru` dipertahankan sehingga `RoleAccessTest` tetap hijau.
2. **Sanitizer bersama.** `app/Support/HtmlSanitizer.php` (baru) — whitelist
   tag `b/strong/i/em/u/s/sub/sup/ul/ol/li/p/br`, buang SEMUA atribut, buang
   blok `<style>/<script>/<head>/<title>` + komentar, batas 5000 karakter.
   Dipakai saat simpan (2A) dan kelak saat import Word (2C/9.2). Diuji 14
   skenario di `tests/Unit/HtmlSanitizerTest.php`.
3. **Frontend.** `resources/views/questions/index.blade.php` (baru) — filter,
   tabel soal (teks dirender via `HtmlSanitizer::display()`), badge PG/Uraian,
   pagination. `resources/views/questions/form.blade.php` (baru) — editor
   rich-text vanilla (toolbar B/I/U/S/list digambar JS via `execCommand` —
   API deprecated tapi tanpa pengganti cross-browser; custom engine dicatat
   sebagai technical-debt), opsi A–E dinamis (tambah/hapus ≤5, ≥2; radio
   kunci; baris tersembunyi di-_disable_ agar tidak ter-submit), kategori,
   poin, upload gambar + preview. `resources/js/questions/editor.js` +
   `form.js` (entry Vite baru) — contenteditable, paste dibatasi teks polos,
   sinkronisasi ke `<textarea name="text">` saat submit; tanpa JS textarea
   tetap berfungsi. `resources/js/app.js` — delegasi `data-confirm` generik
   (dipakai tombol hapus; ikut dipakai 2B). Register di `vite.config.js`.
4. **Test.** `tests/Feature/Question/QuestionBankTest.php` (baru, 16 skenario):
   guest → login · siswa → 403 · render form tambah+ubah · CRUD guru &
   admin · uraian tanpa opsi walau client nakal · sanitasi script/onclick
   saat store · gambar tersimpan di storage · validasi PG (kunci wajib, min 2
   opsi, kunci=opsi terisi, poin min 1) · scope per-guru (guru lain tidak
   terlihat/tidak bisa diubah/dihapus) · soft delete · filter kategori.

## 2B — Kelola Ujian (Sub-tahap, Selesai — 2026-09-28)

> Cakupan: item **4.2** (PRD § 2E) — CRUD ujian, token PIN unik, paket soal
> (position + poin per soal), kunci jadwal/soal untuk ujian yang sudah berjalan.
> ✅ **164 test Laravel / 711 assertion hijau**, `node --test` 24 hijau,
> `pint` 96 file bersih, `npm run build` OK. Seluruh test Fase 1 (Entry · Room ·
> Session · Idle · Visibility · RoleAccess) tetap hijau — kontrak ter-lock tak
> berubah.
> **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration, `.env`,
> render ruang ujian, `ExamSessionService`, parsing/scoring. Satu pengecualian
> kecil di `app/Models/Exam.php`: `generateUniqueToken()` kini memakai
> `TOKEN_ALPHABET` (Catatan № 32d) — perilaku hanya untuk token baru.

1. **Backend.** `app/Http/Controllers/ExamController.php` (baru) — index
   (filter status efektif + mapel, `withCount('questions','sessions')`),
   create / edit / store / update / destroy; otorisasi via `ExamPolicy`
   (guru hanya ujian buatannya, admin semua, `delete` diblokir saat ber-sesi).
   `app/Http/Requests/Exam/StoreExamRequest.php` + `UpdateExamRequest.php`
   (baru) — judul ≤150, `end_time` harus setelah `start_time`, durasi 5–600,
   min 1 soal, soal harus satu mapel dengan ujian (`Rule::exists` +
   `whereNull('deleted_at')`), `points.*` 1–100; pada update, field terkunci
   (subject/durasi/jadwal/soal) ditolak dengan pesan jelas saat ujian berjalan.
   `app/Services/ExamManagementService.php` (baru) — `create()` (token
   otomatis) + `update()` (defense-in-depth: kolom terkunci dibuang saat
   `sessions()->exists()`) + `syncQuestions()` (pivot `position` urutan
   centang, `points` kiriman, fallback `default_points`). Rute `exams.*`
   menggantikan placeholder `coming-soon`; nama `exams.index` + grup
   `role:admin,guru` dipertahankan sehingga `RoleAccessTest` tetap hijau.
2. **Frontend.** `resources/views/exams/index.blade.php` (baru) — filter
   status/mapel, tabel (judul, jadwal, durasi, token sebagai `<code>`, jumlah
   soal, badge status dari `effectiveStatus()`, jumlah sesi), aksi
   edit/delete dengan `@can` + `data-confirm` (delegasi `app.js` sudah ada).
   `resources/views/exams/form.blade.php` (baru) — Informasi Ujian (judul,
   mapel, deskripsi), Jadwal & Durasi (`datetime-local` + menit; jadi ringkasan
   statis saat terkunci), Konfigurasi (acak soal, acak opsi, tampilkan nilai,
   batas pelanggaran — angka jatah tetap tak pernah tampil ke siswa, Catatan
   № 25), Pilih Soal (checkbox + input poin per soal, badge PG/Uraian, teks
   via `HtmlSanitizer::display()`), token PIN (otomatis / ditampilkan saat
   edit). `resources/js/exams/form.js` (entry Vite baru) — filter baris soal
   per mapel (input baris tak relevan di-_disable_ agar tidak ter-submit),
   ringkasan "N soal · total M poin" live, uncheck otomatis saat ganti mapel
    - toast; tanpa JS form tetap berfungsi penuh (server yang memvalidasi).
3. **Seeder.** `database/seeders/ExamSeeder.php` dipecah per mapel: "Ujian
   Contoh Matematika" (DEMO01, MTK · 3 PG + 2 uraian) dan "Ujian Contoh
   Fisika" (DEMO02, FIS · 3 PG + 1 uraian); pivot `ExamQuestion` di luar
   paket dibersihkan agar judul ↔ mapel ↔ isi konsisten.
4. **Test.** `tests/Feature/Exam/ExamCrudTest.php` (baru, 19 skenario): guest →
   login · siswa → 403 · create (token 6 char alphabet aman, status dari
   jadwal, pivot position + poin) · token unik antar ujian · min 1 soal ·
   soal lintas mapel ditolak · `end_time` harus setelah `start_time` · poin ≥1
   · scope per-guru (index/update/delete) · admin boleh kelola semua ujian ·
   delete diblokir saat ber-sesi · update ber-sesi menolak jadwal/soal (pesan
   per field) · update ber-sesi tetap boleh judul/konfigurasi · render form
   (hook picker & paket terkunci).

> **Perbaikan 2B 2026-10-02 — "sudah set jadwal 1 jam ke depan tapi statusnya
> masih Terjadwal dan siswa tidak bisa masuk".**
>
> **Sebabnya (dibuktikan, bukan ditebak).** `config/app.php` menulis
> `'timezone' => 'UTC'` secara HARDCODE, padahal `APP_TIMEZONE=Asia/Jakarta`
> sudah ada di `.env` — jadi env itu mati. Setiap key lain di file tersebut
> memakai `env()`; hanya `timezone` yang lupa. Nilai inilah yang diteruskan ke
> `date_default_timezone_set()` oleh `LoadConfiguration`, jadi satu-satunya
> penentu zona waktu seluruh aplikasi: `now()`, `Carbon::parse()` atas string
> dari `<input type="datetime-local">`, dan semua `->format()`.
>
> `<input type="datetime-local">` mengirim string **jam dinding tanpa zona**
> (`2026-10-02T17:00`). Guru mengetik jam WIB; `Carbon::parse()` membacanya
> sebagai UTC; `now()` juga UTC. Jendelanya **benar** 7 jam di masa depan.
> Yang membuat bug ini tak terlihat: kolomnya konsisten di layar — ketik
> `17:02`, tampil `17:02` — karena input dan output sama-sama salah di zona
> yang sama. Yang salah hanya perbandingannya dengan `now()`. Bukti dari baris
> milik pengguna sendiri (`exams` #4):
>
> ```
> start_time = 2026-10-02 17:02:00   end_time = 17:10:00
> saat itu   = 10:54 UTC  =  17:57 WIB
> SEBELUM  : now 10:54 UTC  <  start 17:02 UTC  ->  scheduled  (7 jam overexpression)
> SESUDAH  : now 17:57 WIB vs jendela 17:02–17:10 -> finished    (benar, jendela lewat)
> UJIAN BARU "sekarang", jendela 60 menit  ->  ongoing, isOpenForStudent = true
> ```
>
> Rantainya: `EntryController::index()` memfilter `openForStudent()`
> (`start_time <= now() AND end_time >= now()`) sehingga ujian tidak muncul di
> daftar siswa, dan `ExamPolicy::join()` → `isOpenForStudent()` menolak token
> yang benar. `deadlineFor()` sendiri sudah benar (`min(sekarang + durasi,
end_time)`), jadi tidak disentuh.
>
> **Perbaikan.** `config/app.php` → `env('APP_TIMEZONE', 'UTC')` (+
> `config:clear`). `.env` **tidak** disentuh — env var-nya sudah ada, cuma
> belum dibaca. Agar guru tahu jam dinding mana yang dipakai,
> `exams/form.blade.php` menampilkan
> `Semua waktu memakai zona Asia/Jakarta (WIB, UTC+7).` di card "Jadwal &
> Durasi" — pada cabang editable **dan** cabang terkunci, memakai token yang
> sudah ada (`text-caption text-secondary`, pola hint yang sama dengan
> "Waktu mengerjakan per siswa dihitung sejak sesi dimulai"). Labelnya
> diturunkan dari `config('app.timezone')` + `now()->format('T')` +
> `offsetHours`, bukan ditulis statis, supaya tidak bisa melenceng dari
> `.env`. Tanpa kelas atau warna Tailwind baru.
>
> **Regresi dikunci.** (a) `test_zona_waktu_aplikasi_mengikuti_env_bukan_hardcode`
> — `config('app.timezone')` harus sama dengan `env('APP_TIMEZONE')`; karena
> `phpunit.xml` tidak menimpa `APP_TIMEZONE`, nilainya sama dengan aplikasi
> sungguhan. **Dibuktikan menangkap bug**: config dikembalikan sementara ke
> `'UTC'` dan test ini gagal (`'Asia/Jakarta'` ≠ `'UTC'`). (b)
> `test_jam_dinding_yang_diketik_guru_konsisten_setelah_disimpan` — nilai
> `Y-m-d\TH:i` yang dikirim form, diformat balik dari database, harus
> identik; jendela "sekarang" langsung `Ongoing`. (c)
> `test_form_jadwal_menuliskan_zona_waktu_yang_dipakai` — hint muncul di
> form tambah **dan** form terkunci. (d)
> `test_ujian_jendela_satu_jam_dari_sekarang_langsung_bisa_dimasuki_siswa`
> — replikasi end-to-end laporan pengguna: guru buat ujian jendela 60 menit
> dari string `datetime-local`, siswa melihatnya di daftar, tokennya dipakai,
> sesi terbentuk dengan `deadline` utuh 60 menit.
>
> **Dua jebakan test yang sempat muncul** (bukan bug aplikasi): (i) Carbon 3
> `diffInMinutes()` bertanda — `parsed->diffInMinutes(now())` negatif untuk
> waktu yang akan datang, jadi harus `greaterThan()`. (ii) `datetime-local`
> hanya berpresisi MENIT, jadi `now()->addMinute()` bisa masih ~1 detik di
> depan; `subMinute()` dipakai supaya jendela benar-benar sudah terbuka tanpa
> bergantung pada detik ke-0.
>
> **Verifikasi end-to-end** (dev server + `curl.exe`): login `guru` → form
> menampilkan hint zona → POST jadwal `18:54`–`19:54` (jam lokal saat itu
> 18:54) → badge di daftar guru **Berlangsung** → login siswa `24001` →
> ujian muncul di daftar → `POST token` → **302 ke `/exam/session/25`** →
> sesi `ongoing`, `deadline 19:54:00` (terbatas `end_time`), jawaban
> ter-seed. Ujian uji, sesinya, dan 4 gambar impor yatim dihapus lagi; bank
> soal & Storage dikembalikan ke kondisi sebelum verifikasi.
>
> **Temuan yang sengaja TIDAK dibenahi di ronde ini** (dilaporkan, tidak
> dikerjakan): kolom `exams.status` hanya ditulis saat create/update lalu
> **tidak pernah di-refresh** — DB menunjukkan #1 `ongoing` padahal sudah
> `finished`, #3 `scheduled` padahal `finished`. Tidak menimbulkan bug yang
> terlihat karena badge sudah benar memakai `effectiveStatus()`, dan
> `scopeOpenForStudent()` sama sekali tidak memfilter kolom itu. Related:
> `ExamStatus::Draft` tidak pernah di-assign di mana pun (default migration
> `draft`) dan `Exam::scopeVisible()` yang memakainya adalah **dead code** —
> tidak pernah dipanggil — jadi ujian `draft` akan bocor ke daftar siswa kalau
> nanti dipakai. Pembersihan ini layak jadi ronde tersendiri.
>
> **Efek samping yang perlu diketahui.** Nilai `datetime` yang sudah tersimpan
> di-_reinterpretasi_, bukan dikonversi (tanpa migrasi): #1 dan #3 jadi
> `finished`, #2 tetap terbuka, dan `created_at`/`updated_at` di semua tabel
> bergeser 7 jam saat ditampilkan. Benar untuk data yang ditulis setelah
> zona diperbaiki.
>
> **File berubah:** `config/app.php`,
> `resources/views/exams/form.blade.php`,
> `tests/Feature/Exam/ExamCrudTest.php`,
> `tests/Feature/Exam/ExamEntryTest.php`, `tasklist.md`.
> **Nol perubahan pada:** `.env`, `prd.md`, `DESIGN_SYSTEM.md`, migration,
> seeder, model, policy, middleware, route, service, dan logika bisnis
> ujian — `Exam`, `ExamStatus`, `ExamPolicy`, `ExamManagementService`, dan
> `ExamSessionService` semuanya **tidak berubah satu baris pun**.
> ✅ **206 test Laravel / 957 assertion hijau** (4 test baru),
> `pint --test` 102 file bersih. Tidak ada aset frontend baru, jadi
> `npm run build` tidak perlu dijalankan.

> **Perbaikan 2B-2 2026-10-02 — "sidebar siswa cuma ada Dasbor".**
>
> **Dua masalah, bukan satu.** (1) Route `student.exams` (`/student/exams`)
> sudah ada lengkap dengan form token, tapi **tidak pernah muncul di sidebar**
> — siswa hanya bisa masuk lewat link teks inline di alert dasbor
> (`dashboard/siswa.blade.php:11,18`) atau dengan mengetik URL. (2) Entri
> Dasbor memakai `:active="request()->routeIs('student.*')"`, yang match ke
> SEMUA route berawalan `student.` — termasuk `student.exams`. begitu menu
> Ujian ditambahkan, Dasbor akan tetap menyala di halaman Ujian. Jadi
> perbaikannya harus dua-duanya dalam satu blok; menambah menu saja akan
> memunculkan bug highlight ganda.
>
> **Yang diubah** — hanya blok `@role('siswa')` di
> `resources/views/partials\sidebar.blade.php`:
>
> - Dasbor → `routeIs('student.dashboard')` (pola persis).
> - Entri baru **Ujian** → `route('student.exams')`, ikon `exam` (sudah ada
>   di `components/icon.blade.php:22`, nol SVG/kelas baru), aktif pada
>   `routeIs('student.exams*')` — wildcard `Str::is` supaya route turunannya
>   ikut tertanding bila kelak ada halaman baru di bawahnya.
>
> Label mengikuti `DESIGN_SYSTEM.md` § 4 (item sidebar: _Dashboard · Ujian ·
> Monitoring · Nilai_); judul halamannya tetap "Ujian Tersedia".
> `x-menu-link` sudah menyediakan empat sinyal state aktif (`aria-current`,
> border kiri putih, `font-semibold`, `bg-white/10`) — komponennya tidak
> disentuh. Tanpa kelas atau warna Tailwind baru.
>
> **Menu siswa sengaja hanya 2 item.** Halaman siswa yang benar-benar ada
> baru `student.dashboard` dan `student.exams`; `exam.room` memakai
> `layouts/exam` (bebas distraksi, tanpa sidebar) dan `reports.index` ada di
> dalam grup `role:admin,guru`. Item Nilai / Laporan Pelanggaran adalah
> Fase 3B & 3C — **3B sudah ada per 2026-10-03** (`/reports`, khusus guru),
> jadi halaman rapor nilai untuk SISWA tetap belum ada dan item itu masih
> disengaja tidak dipakai. Ditulis sebagai komentar di Blade supaya tidak
> dipakai orang lain sebelum fasenya benar-benar dikerjakan.
>
> **Regresi dikunci** (3 test baru di `ExamEntryTest.php`, pakai helper
> `menuLinks()` berakar XPath `//aside[@data-sidebar]//nav//a` — Log Out
> adalah `<button>` dalam `<form>` di luar `<nav>`, jadi tidak ikut terhitung):
> (a) `test_sidebar_siswa_memuat_link_menu_ke_daftar_ujian` — label **dan**
> href persis `['Dasbor','Ujian']`. **Dibuktikan menangkap bug**: entri Ujian
> dihapus sementara → test gagal. (b)
> `test_penanda_halaman_aktif_berpindah_sesuai_halaman_siswa` — di dasbor
> aktif `Dasbor`, di daftar ujian aktif `Ujian`, **tepat satu** yang aktif.
> **Dibuktikan menangkap bug**: `routeIs('student.*')` dikembalikan sementara
> → test gagal (`['Dasbor']` di halaman Ujian). (c)
> `test_menu_sidebar_siswa_tidak_menampilkan_menu_guru` — entri `@role` tidak
> bocor ke menu guru/admin.
>
> Label dibaca lewat `menuLinks()`, **bukan** `assertSee`: kata "Ujian" juga
> muncul di alert dasbor ("Ujian sedang berjalan"), jadi `assertSee('Ujian')`
> akan lolos bahkan saat menunya tidak ada.
>
> **Active state dibaca dari `aria-current="page"`**, bukan dari kelas
> Tailwind — itu yang paling stabil untuk diuji (§ 24 melarang active state
> bergantung pada warna saja).
>
> **Verifikasi end-to-end** (dev server + `curl.exe`, parse `<nav>`):
> siswa di `/student/dashboard` → menu `Dasbor · Ujian`, aktif `Dasbor`;
> di `/student/exams` → aktif `Ujian`. Guru di `/exams` → 5 menu tetap utuh
> (`Dasbor, Mata Pelajaran, Bank Soal, Kelola Ujian, Rekap Nilai,
Monitoring Pelanggaran`),
> aktif `Kelola Ujian`. Nol perubahan pada database.
>
> **File berubah:** `resources/views/partials/sidebar.blade.php`,
> `tests/Feature/Exam/ExamEntryTest.php`, `tasklist.md`.
> **Nol perubahan pada:** route, controller, model, `@role` blok guru/admin,
> dan komponen `x-menu-link` / `x-icon`.
> ✅ **209 test Laravel / 968 assertion hijau** (3 test baru),
> `pint --test` 102 file bersih. Tidak ada aset frontend baru, jadi
> `npm run build` tidak perlu dijalankan.

## 2C — Import Word (Sub-tahap, Selesai — 2026-09-28)

> Cakupan: item **6.7** (pratinjau hasil ekstraksi) + **9.2** (sanitasi teks
> import) — PRD § 2C + `skills/docx_question_import.md`.
> ✅ **181 test Laravel / 806 assertion hijau** (17 test 2C baru / 95 asersi),
> `pint` 5 file 2C dibersihkan, `npm run build` OK (entry `import` baru).
> **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration, seeder,
> `.env`, `HtmlSanitizer` (2A mengunci), render ruang ujian,
> `ExamSessionService`, scoring, `QuestionBankService` (hanya dipakai).
> Satu dependency baru: **`phpoffice/phpword ^1.1`** (composer) — versi 1.4.0
> butuh `ext-gd` yang tidak ada di platform, jadi 1.1.0 (wire tanpa GD).

1. **Parser.** `app/Services/WordQuestionParser.php` (baru) — blok paragraf
   via PhpWord (teks + gambar, tabel 2 kolom diratakan), deteksi penomoran
   soal `^\d+[.)]` dan opsi `^[A-E][.)]` / `^[A-E]  `, petik baris kunci
   global & inline, ≥2 opsi terisi = Pilihan Ganda (lainnya Uraian),
   sanitasi SELURUH teks lewat `HtmlSanitizer` (Catatan № 33a), gambar
   disalin ke `storage/app/public/questions` (Catatan № 33c-d), batas 100
   soal/dokumen, `buildTemplate()` (escaping output Proaktif, № 33b).
2. **Controller & Request.** `app/Http/Controllers/QuestionImportController.php`
   (baru) — create / parse (session `questions.import.preview`, terikat
   `user_id`) / preview / store / template; butir yang dilewati → file
   gambarnya dihapus, parse ulang → gambar sesi lama dibersihkan.
   `app/Http/Requests/Question/ImportParseRequest.php` (mimes:docx,
   max 5 MB, subject_id, kategori) + `ImportStoreRequest.php` (validasi
   per butir yang di-keep: PG ≥2 opsi + kunci menunjuk opsi terisi,
   uraian tanpa opsi/kunci, minimal satu soal, max 100).
3. **Frontend.** `resources/views/questions/import.blade.php` (baru) — form
   drag/drop `data-import-*` + unduh template baku + panduan format 4 baris;
   `resources/views/questions/import-preview.blade.php` (baru) — ringkasan
   "N soal terdeteksi · jawaban: …" + kartu edit per butir (ceklist,
   poin, opsi A–E, radio kunci PG); `resources/js/questions/import.js`
   (entry Vite baru) — drag/drop + submit; tombol "Import Word" di
   `questions/index.blade.php` (meneruskan query filter). Semua mengikuti
   `DESIGN_SYSTEM.md` § 8 (Buat Ujian & Import Soal Word).
4. **Route.** 5 rute baru di `routes/web.php` (`questions.import`,
   `.parse`, `.preview`, `.store`, `.template`) di depan rute `{question}`;
   middleware `role:admin,guru`.
5. **Test.** `tests/Feature/Question/QuestionImportTest.php` (baru, 17
   skenario / 95 asersi): RBAC (guest → login, siswa → 403 semua rute) ·
   form unggah + template (unduh valid + round-trip parse) · ekstraksi
   PG/uraian + kunci inline-vs-global · **skrip `<script>` dibuang tuntas**
   (entity reader → decode → sanitizer) · alur penuh parse → preview →
   store (mapel/kategori/poin/opsi/kunci/ownership) · butir dicabut tidak
   disimpan + gambar dibersihkan · gambar diekstrak → `image_path` + file
   exists · validasi parse (non-docx, tanpa mapel, dokumen tanpa soal) ·
   pratinjau wajib unggah dulu · sesi tidak bocor antar guru · validasi
   store (PG tanpa kunci/opsi, uraian dilarang bawa opsi/kunci, minimal
   satu soal).

> **Pemeliharaan 2026-09-29** (Catatan Teknis № 35): `buildTemplate()` dan
> panduan halaman import diperkaya — sekarang **2 PG + 2 essay**, salah satu
> PG memakai gambar (segitiga, aset `resources/images/template/segitiga.png`,
> di-generate tanpa `ext-gd` lewat skrip sekali pakai), instruksi diperinci
> (gambar: pertama per soal yang disimpan; batas 100 soal/5 MB; kunci inline
> vs kumpulan akhir) dan panduan `import.blade.php` jadi 6 poin. Test
> round-trip diperluas: `assertCount(4)` + asersi gambar template ikut
> terekstrak (`image_path`). **190 test / 863 assertion hijau.**

> **Perbaikan 2C 2026-10-02 — import .docx gagal: XML rusak + penandaan merah.**
>
> **Sebabnya (dibuktikan, bukan ditebak).** `storage/logs/laravel.log` mencatat
> `DOMDocument::loadXML(): StartTag: invalid element name in Entity, line: 2`
> dari `vendor/phpoffice/phpword/.../Shared/XMLReader.php:88`. Artinya
> `word/document.xml` di dalam .docx **tidak well-formed** — ada `<` atau `&`
> mentah di dalam teks (mis. `2 < x`). `HandleExceptions` Laravel mengubah
> warning PHP itu jadi `ErrorException` → **HTTP 500**, bukan pesan import.
> Recreate persis dengan `Settings::setOutputEscapingEnabled(false)` (default
> PhpWord 1.1 — sumber yang sama seperti Catatan № 34(b)) menghasilkan error
> identik. Di luar Laravel, `IOFactory::load()` justru "berhasil" tapi
> dokumennya kosong → guru hanya melihat "Tidak ada soal yang terdeteksi".
>
> **Perbaikan.** `WordQuestionParser::loadDocument()` kini punya jalur
> pemulihan bertingkat, tanpa mengubah kontrak publik `parse()`:
>
> 1. `isZipPackage()` — .docx harus ZIP ber-signature `PK`. .doc lama/RTF/PDF
>    yang dipaksa ber ekstensi .docx tetap ditolak dengan pesan lama
>    "Dokumen bukan file Word (.docx) yang valid."
> 2. `readDocument()` — baca sambil **menelan warning internal PhpWord**
>    (`set_error_handler`) dan menganggap dokumen kosong sebagai gagal.
> 3. `repairDocument()` — tulis ulang .docx ke temp dengan tiap part
>    `.xml`/`.rels` di-escape ulang (`escapeStrayMarkup()`: `<` yang tidak
>    memulai tag → `&lt;`, `&` yang belum entity → `&amp;`; urutan `<` dulu
>    supaya tidak ter-escape ganda). Media diteruskan mentah. Temp dihapus
>    setelah load karena reader PhpWord sudah menyalin gambar ke temp-nya.
> 4. Gagal juga → `RuntimeException` dengan pesan **yang bisa ditindaklanjuti**
>    (simpan ulang dari Microsoft Word), dan pesan itu yang dirender di field
>    `file` oleh `QuestionImportController::parse()`.
>
> **Penandaan merah pada bagian yang terdampak** (task yang diminta; memakai
> token `danger` yang sudah terkunci di `DESIGN_SYSTEM.md` § 16/§ 17, tanpa
> warna/kelas baru): `import.blade.php` — zona unggah dapat `border-danger`
>
> - `outline-2 outline-danger/40` + `aria-invalid` + ikon/label merah saat
>   `@error('file')`. `import-preview.blade.php` — kartu butir yang bermasalah
>   dapat outline merah penuh + `id="soal-N"` + badge "Perbaiki dulu"; field
>   penyebab (teks, tiap opsi, poin) dapat `border-danger` + outline + pesan
>   dengan `aria-invalid`/`aria-describedby`; grup opsi+kunci diberi satu
>   outline (kunci wajib menunjuk opsi terisi); plus `x-alert` ringkasan di
>   kepala halaman yang mengait nomor butir bermasalah ke kartunya.
>
> **Dua jebakan yang ditemukan & dikunci dengan test.**
> (a) `ViewErrorBag::first()` mengembalikan **string kosong**, bukan `null`,
> untuk kunci yang tidak ada — jadi `!== null` selalu benar dan semua kartu
> akan ditandai merah. Keberadaan error dicek dengan `has()` dulu. Kunci error
> juga berbentuk `questions.3.options` (titik di dalam string), jadi
> `get()`/dot-notation tidak bisa dipakai — difilter per awalan kunci.
> (b) Menulis `@class([...])` **dan** atribut `class="..."` literal pada
> elemen yang sama menghasilkan **DUA atribut `class`**, dan peramban hanya
> membaca yang pertama — outline merahnya tidak pernah tampil walau string-nya
> ada di HTML. Terbukti juga di `components/button.blade.php`: `class="w-full"`
> di tombol submit login diam-diam hilang. Sudah diperbaiki ke
> `$attributes->class([...])`, dan `assertNoDuplicateClassAttribute()`
> menjaganya.
>
> **File berubah:** `app/Services/WordQuestionParser.php`,
> `resources/views/questions/import.blade.php`,
> `resources/views/questions/import-preview.blade.php`,
> `resources/views/components/button.blade.php`,
> `tests/Feature/Question/QuestionImportTest.php`, `tasklist.md`.
> **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration, seeder,
> `.env`, `HtmlSanitizer`, route, controller, Form Request, skema tabel.
> ✅ **197 test Laravel / 901 assertion hijau** (7 test baru / 38 asersi:
> outline merah di unggah & pratinjau, pratinjau polos tanpa merah, salvage
> XML rusak, dua kelas penolakan berbeda), `pint` 62 file bersih,
> `npm run build` OK dan semua kelas baru (`outline-2`, `outline-danger/30`,
> `/40`, `/60`, `outline-offset-1/2/4`, `scroll-mt-6`) terkonfirmasi
> terkompilasi ke CSS.

> **Perbaikan 2C 2026-10-02 — "The questions field is required." + tag `<p>`
> yang harus dihapus guru manual.**
>
> **Sebabnya (dibuktikan lewat reproduksi langsung, bukan ditebak).** PHP
> mengubah **TITIK pada nama field POST** menjadi underscore (warisan
> `register_globals`, masih aktif sampai hari ini):
> `parse_str('questions.0[keep]=1')` → `['questions_0' => …]`, sedangkan
> `parse_str('questions[0][keep]=1')` → `['questions' => [0 => …]]`.
> `import-preview.blade.php` menuliskan atribut `name="questions.0[text]"`,
> jadi server menerima `questions_0` dan
> `$request->input('questions')` **selalu `null`** → rule
> `'questions' => ['required', …]` gagal 100% deterministik, untuk semua
> guru dan semua dokumen. Dibuktikan dengan alur nyata (login → unduh
> template → unggah → POST body persis seperti peramban): body bergaya
> titik → 422 `"The questions field is required."`; body yang sama ditulis
> ulang dengan kurung siku → lolos ke validasi per-butir. **Test lama tidak
> menangkapnya** karena `$this->post($url, ['questions' => […]])` mengoper
> array PHP secara langsung sehingga parser variabel PHP tidak pernah ikut.
>
> **Perbaikan.** Dua bentuk path di view, sengaja dipisah dan diberi
> komentar: `$nPath = "questions[{$index}]"` untuk atribut `name` (WAJIB
> kurung siku), `$dPath = "questions.{$index}"` untuk `old()`, kunci
> error-bag, `for` `<x-label>`, dan `id`/`aria-describedby` — semuanya
> memang berbasis notasi titik. Rule `questions.*.text` dan kunci error
> dari `after()` tetap bertitik; `data_get` & pencocokan awalan kunci
> tetap bekerja.
>
> **`<p>` hilang dari teks hasil import.** Sumbernya
> `WordQuestionParser::joinParagraphs()` yang selalu membungkus hasil dengan
> `'<p>'.implode('</p><p>', …).'</p>'`. Tapi `question.text` di seluruh
> aplikasi adalah **TEKS POLOS**: ruang ujian (`exam/room.blade.php`)
> merendernya dengan `{{ }}` + `whitespace-pre-line`, dan pratinjau
> menampilkannya apa adanya di dalam `<textarea>` — jadi siswa melihat
> `<p>` literal saat ujian, dan guru harus menghapus tag itu manual sebelum
> menyimpan. `joinParagraphs()` kini `implode("\n", $parts)` (tanpa
> pembungkus), dan `TextBreak` (Shift+Enter) di `flattenContainer()` juga
> jadi `"\n"` alih-alih `<br>`. Opsi tidak pernah terpengaruh
> (`finalizeOptions()` sudah polos).
>
> **Tiga jebakan lain yang ditemukan saat perbaikan (semuanya nyata, bukan
> tebakan).**
> (a) **Opsi kosong bikin validasi gagal.** Pratinjau merender lima slot
> opsi A–E dan hanya mengisi yang berisi; slot kosong ikut terkirim
> sebagai `""` → middleware `ConvertEmptyStringsToNull` menjadikannya
> `null` → rule `string` polos gagal dengan pesan teknis _"The
> questions.0.options.E field must be a string."_ Rule
> `questions.*.options.*` kini `nullable`; `filledOptions()` sudah
> menyaringnya lagi.
> (b) **Pesan kustom `after()` hilang diam-diam.** `keptQuestions()` memakai
> `validated()`, yang melempar `ValidationException` begitu **satu saja**
> rule dasar gagal — sehingga seluruh pesan kustom ("opsi kurang",
> "kunci salah", "pilih minimal satu soal") tidak pernah sempat
> ditambahkan. kini membaca input mentah lewat `validationData()`.
> (c) **`max_input_vars`.** PHP memotong `$_POST` diam-diam di atas 1000
> variabel; tiap butir memakai ±9–10 field, jadi dokumen 100 soal
> menyentuh batas itu. Tanpa guard, separuh soal akan tersimpan tanpa
> jejak dan guru diberi laporan "berhasil". `store()` kini membandingkan
> jumlah butir terkirim vs jumlah butir di sesi pratinjau dan menolak
> dengan pesan Indonesia yang bisa ditindaklanjuti. `validSession()`
> juga menolak sesi dengan `questions === []` (sebelumnya `[] === null`
> bernilai false, jadi pratinjau tanpa satu pun input lolos).
>
> **Regresi dikunci lewat parser PHP sungguhan.** Test baru mengambil
> _successful controls_ dari HTML hasil render (DOMDocument + DOMXPath,
> `symfony/dom-crawler` tidak terpasang), lalu/urlencode-kan dan
> `parse_str()`-kan — `parse_str()` adalah parser variabel yang sama dengan
> yang merusak nama field, jadi test ini benar-benar gagal bila view
> dikembalikan ke notasi titik. Ditambah assertion regex
> `assertDoesNotMatchRegularExpression('/name="questions\.\d+\[/')`.
>
> **Verifikasi end-to-end** (dev server + `curl.exe`, login `guru`): unduh
> template → unggah → 4 soal terdeteksi → pratinjau **0 tag `<p>`** → POST
> field hasil render → **302 ke `/questions` tanpa error** → 4 soal
> tersimpan dengan teks polos, opsi A–D, kunci B & C, uraian tanpa kunci.
> Data uji tersebut lalu dihapus lagi (bank soal kembali ke 11 soal).
> Catatan: `×`/`²` yang sempat tampak rusak di dump database adalah artefak
> harness PowerShell 5.1 (`Get-Content` default ANSI/CP1252), bukan bug
> aplikasi — parser menghasilkan UTF-8 benar (`c397` = ×, `c2b2` = ²).
>
> **File berubah:** `resources/views/questions/import-preview.blade.php`,
> `app/Http/Requests/Question/ImportStoreRequest.php`,
> `app/Http/Controllers/QuestionImportController.php`,
> `app/Services/WordQuestionParser.php`,
> `tests/Feature/Question/QuestionImportTest.php`, `tasklist.md`.
> **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration, seeder,
> `.env`, `HtmlSanitizer`, route, middleware, model, skema tabel, render
> ruang ujian. Tidak ada kelas/warna Tailwind baru.
> ✅ **202 test Laravel / 937 assertion hijau** (5 test baru / 36 asersi:
> nama field kurung siku, alur simpan ala peramban, formulir terpotong,
> pesan kustom saat rule dasar gagal, teks import bebas `<p>`/`<br>`),
> `pint --test` 102 file bersih.

> **Perbaikan 2C 2026-10-03 — import .docx gagal di komputer hasil `git clone`.**
>
> **Sebabnya.** Fitur import Word bergantung pada hal yang **tidak ikut
> di-commit GitHub**: (a) `vendor/` di-ignore (`.gitignore` → `/vendor`),
> sehingga `phpoffice/phpword` tidak ada sampai `composer install`; (b)
> `public/storage` di-ignore (`/public/storage`) dan butuh `storage:link` agar
> gambar soal (`Storage::disk('public')`) bisa diakses; (c) `.env` di-ignore
> dan wajib disalin + `key:generate`; dan (d) **ekstensi PHP `ext-zip`**
> (kelas `ZipArchive`) harus aktif — `.docx` adalah paket ZIP/OOXML, jadi
> tanpa `zip` PhpWord tidak bisa membuka berkasnya sama sekali. Di mesin
> pengembang semua itu sudah ada; di mesin baru tidak. Itu sebabnya hanya
> fitur docx yang gagal.
>
> **Perbaikan (setup & diagnosa, tanpa mengubah logika parser).**
> (a) `composer.json` → `require` kini menyatakan `ext-dom`, `ext-mbstring`,
> `ext-xml`, `ext-zip` sehingga `composer install` gagal cepat dengan pesan
> jelas bila platform kurang, bukan baru meledak saat guru mengunggah.
> `composer.lock` disinkronkan (`composer update --lock --no-install`).
> (b) `WordQuestionParser::loadDocument()` menambah guard `ext-zip` di awal:
> pesan `RuntimeException` eksplisit menyuruh mengaktifkan `extension=zip`
> di `php.ini` (dipisahkan dari pesan "dokumen rusak" yang menyesatkan).
> (c) `README.md` ditulis ulang dari template bawaan Laravel menjadi panduan
> setup proyek: prasyarat, tabel ekstensi PHP wajib, langkah
> `composer install` → `.env` → `key:generate` → `migrate` → **`storage:link`**
> → `npm run build`, dan bagian _Troubleshooting: Import Word (.docx) tidak
> jalan_ dengan 5 pemeriksaan berurutan. (d) `.env.example` diberi komentar
> yang menjelaskan gambar soal disimpan ke disk `public` + ingatan
> `storage:link`.
>
> **File berubah:** `composer.json`, `composer.lock`,
> `app/Services/WordQuestionParser.php`, `README.md`, `.env.example`,
> `tasklist.md`. **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`,
> migration, seeder, route, controller, Form Request, `HtmlSanitizer`,
> skema tabel, UI/Blade. Perilaku parser untuk dokumen valid tidak berubah.
> ✅ **29 test `QuestionImportTest` / 178 assertion hijau**, `composer validate`
> bersih, `pint` bersih. Tidak ada kontrak DOM/string yang diubah.

## 2D — Penandaan Kelas (Sub-tahap, Selesai — 2026-10-04)

> Cakupan: item **4.6** — melengkapi baris PRD § 2D "_Kategorisasi: Fitur
> pencarian dan pengelompokan berdasarkan Mata Pelajaran, Kelas, atau Bab_".
> Mapel dan Bab sudah ada sebagai filter; **Kelas belum ada sama sekali**.
> ✅ **345 test Laravel / 1358 assertion hijau** (×3 berturut-turut),
> `pint --test` 121 file bersih, `npm run build` OK, `view:cache` kompilasi
> semua Blade, 9/9 cek tulis di MySQL asli (transaksi di-rollback, data dev
> utuh).
> **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, `.env`, tabel
> `users`, import Word, rekap nilai, logika penilaian, dan keamanan ruang
> ujian.

### Keputusan yang mengikat (dipilih bersama, bukan default teknis)

1. **Pivot terpisah untuk Bank Soal dan Ujian.** `question_classes` dan
   `exam_classes`. Keduanya label teks bebas, satu kosakata dengan
   `users.class_name` (`X-A`, `X-B`), **tanpa tabel master kelas** — tidak
   ada layar "Kelola Kelas", tidak ada FK, tidak ada admin data kelas yang
   harus diisi sekolah lebih dulu.
2. **Kelas ujian bukan turunan dari kelas soal-soalnya.** Ujian punya
   penandaan sendiri. Alasannya operasional: satu paket soal bisa dipakai
   untuk beberapa kelas, dan sebaliknya satu kelas bisa memakai paket yang
   berbeda tiap ujian. Menurunkan kelas dari soal memaksa guru memakai ulang
   paket yang isinya salah sasaran.
3. **Normalisasi saat tulis:** `trim` + rapatkan spasi dalam + **huruf
   besar**, lalu buang duplikat dan urutkan. Huruf besar adalah bagian dari
   aturan, bukan kosmetik: tanpa itu `x-a` dan `X-A` menjadi dua kelas
   berbeda, `?class=X-A` hanya menemukan salah satunya, dan guru tidak punya
   cara untuk tahu yang mana yang salah.
4. **Nol kelas = berlaku untuk semua kelas.** Tidak ada backfill baris lama;
   seluruh data yang ada sebelum 2D otomatis berlaku untuk semua kelas. Ini
   membuat fitur ini bisa dipasang tanpa mengubah data yang sudah dipakai.
5. **Kolom KELAS tersendiri** di kedua tabel daftar, bukan digabung ke sel
   pertama — supaya bisa disalin/difilter sendiri dan tidak berdesakan dengan
   judul.
6. **Kolom kosong ditampilkan "Semua kelas"** (`text-secondary`), bukan
   tetap kosong, supaya guru bisa membedakan "berlaku untuk semua kelas"
   dari "belum diisi".
7. **Kelas tujuan ujian terkunci begitu ujian punya sesi siswa**, sama
   seperti jadwal dan paket soal yang sudah terkunci di 2B. Menukar kelas
   setelah nilai keluar membuat rekap nilai ujian itu menyesatkan.

### Bentuk input

Dua sumber, sengaja dipisah: checkbox untuk label yang sudah dikenal
(`class_names[]`) dan satu field teks dipisah koma (`new_classes`) untuk
label baru. Keduanya digabung server-side di `ClassTagService::rawLabels()`.
Kalau hanya checkbox yang diproses, kelas yang baru diketik guru hilang
begitu form disubmit — jadi bukan sekadar "`$request->input('class_names')`".

Daftar label yang sudah dikenal dihitung on-the-fly setiap render:
`distinct users.class_name` ∪ `distinct question_classes.class_name` ∪
`distinct exam_classes.class_name`. Tidak ada cache, tidak ada tabel master,
dan label yang sekali dipakai guru langsung tersedia sebagai checkbox di
form berikutnya.

### Tiga jebakan yang harus dicatat

1. **`belongsToMany` tidak bisa dipakai untuk kedua pivot ini.** Ia menuntut
   pivot menyimpan kunci model terkait dan membangun join berdasarkan
   asumsi itu, sehingga hasilnya
   `inner join question_classes on questions.id = question_classes.class_name`
   —kolom teks terbaca sebagai kunci. Gejalanya lebih buruk dari error:
   `sync()` tetap menulis baris yang **terlihat masuk akal**, sementara
   setiap pembacaan mengembalikan nol baris. Dipakai pivot model +
   `HasMany`, sama seperti `ExamQuestion` yang sudah ada di 2B.
2. **Filter kelas harus menyertakan baris tanpa tag.** `whereHas` polos
   menyembunyikan soal/ujian yang berlaku untuk semua kelas, padahal tabel
   menampilkan label "Semua kelas" tepat di baris itu. Dua pernyataan yang
   saling meniadakan di layar yang sama. Semantiknya dikunci di
   `whereHas(...)->orWhereDoesntHave('classTags')` di dalam satu closure
   `where`, dan hal yang sama diulang untuk filter klien di
   `resources/js/exams/form.js`.
3. **`category` tidak boleh dipakai ulang sebagai kelas.** Kolom itu berisi
   Bab/Materi dan dibaca `WordQuestionParser` saat import Word. Menimpanya
   berarti import diam-diam salah tempat.

### Bug lama yang ditemukan oleh test fitur ini

`QuestionBankService::create()`/`update()` membaca `$validated['category']`
tanpa penjaga. Aturan `nullable` membuat kunci itu **hilang dari
`validated()`** saat tidak dikirim sama sekali (bukan bernilai `null`), jadi
payload apa pun yang tidak menyertakan kategori menghasilkan 500
_"Undefined array key"_. Form selalu mengirimnya, jadi tidak pernah terlihat
sebelum ini. Diperbaiki dengan `?? null` di kedua tempat.

### Yang dibuat / diubah

**Baru**

- `database/migrations/2026_10_04_000001_create_class_tag_pivot_tables.php`
- `app/Support/ClassLabel.php` — normalisasi murni, tanpa I/O
- `app/Services/ClassTagService.php` — satu-satunya penulis pivot
- `app/Models/QuestionClass.php`, `app/Models/ExamClass.php`
- `resources/views/components/class-picker.blade.php` — form (dipakai dua form)
- `resources/views/components/class-tags.blade.php` — sel tabel (dipakai dua tabel)
- `tests/Unit/ClassLabelTest.php`, `tests/Feature/Question/QuestionClassTagTest.php`,
  `tests/Feature/Exam/ExamClassTagTest.php`

**Diubah**

- `app/Models/Question.php`, `app/Models/Exam.php` — relasi `classTags()`
- `app/Http/Controllers/QuestionController.php`, `ExamController.php` —
  `?class=` filter, `with('classTags')`, data untuk picker
- `app/Services/QuestionBankService.php`, `ExamManagementService.php` —
  `syncClasses()` di samping `syncQuestions()`, **di dalam** blok
  `if (! $locked)`
- `app/Services/QuestionBankService.php` — perbaikan `?? null` di atas
- `app/Http/Requests/Question/StoreQuestionRequest.php` (diwarisi
  `UpdateQuestionRequest`), `Exam/StoreExamRequest.php`,
  `Exam/UpdateExamRequest.php` — validasi + kunci kelas saat sesi ada
- `resources/views/questions/index.blade.php`, `form.blade.php`,
  `exams/index.blade.php`, `form.blade.php`
- `resources/js/exams/form.js`

### Catatan harness

- **N+1 diuji per tabel pivot, bukan total query.** `ExamPolicy::delete()`
  memanggil `$exam->sessions()->doesntExist()` per baris daftar ujian — itu
  **N+1 lama yang sudah ada sebelum 2D**, bukan hasil fitur ini, dan sengaja
  tidak disentuh di sini (di luar cakupan; ~15 query per halaman daftar
  ujian). Menguji total query akan gagal karena alasan yang salah. Tes 2D
  justru menghitung hanya query yang menyentuh `question_classes` /
  `exam_classes`: harus tetap 2 (1 eager load + 1 daftar label) berapa pun
  jumlah barisnya. Tanpa `with('classTags')` angkanya jadi 16.
- **Kunci kelas di `UpdateExamRequest::after()` membandingkan label yang
  terkirim dengan label yang tersimpan**, bukan sekadar "apakah field ini
  terisi". Form terkunci tidak mengirim field kelas sama sekali (hanya
  badge), jadi kalau kuncinya berbasis "terisi", perubahan judul yang biasa
  tidak akan pernah bisa disimpan.

### Masih terbuka (tidak disentuh di 2D)

- Impor Word belum bisa menulis penandaan kelas sekaligus (harus diubah
  manual setelah impor). `WordQuestionParser` sengaja tidak disentuh.
- ~~Filter kelas tidak membatasi sesi siswa yang boleh masuk ujian~~ —
  **DIBATALKAN 2026-10-06.** Catatan ini diubah karena terbukti salah:
  penargetan kelas sekarang ditegakkan di daftar siswa DAN di gerbang
  token. Lihat **Catatan Teknis № 58**.
- **N+1 `ExamPolicy::delete()`** di daftar ujian (lihat Catatan Teknis).

## 3A — Auto-Grading & Nilai Sesi (Sub-tahap, Selesai — 2026-09-29)

> Cakupan: item **4.4** (PRD § 2F) — perhitungan nilai otomatis saat ujian
> berakhir, berjalan efisien di backend.
> ✅ **190 test Laravel / 854 assertion hijau** (9 test 3A baru / 48 asersi),
> `pint` 102 file bersih (1 fix EOF di test baru). **Nol perubahan pada:**
> `prd.md`, `DESIGN_SYSTEM.md`, migration, seeder, `.env`, `HtmlSanitizer`,
> render ruang ujian, skema tabel — grading memakai kolom `score`/`max_score`
> di `exam_sessions` dan `is_correct`/`score` di `student_answers` yang sudah
> ada sejak Fase 0. `skills/scoring_report.md` menjadi panduan.
> Satu kontrak test yang sengaja diubah: `ExamApiTest` "submit tidak
> menilai" → "submit menilai" (Catatan Teknis № 34).

1. **Kapan & di mana dihitung.** `ExamSessionService::grade()` dipanggil dari
   dalam `submit()` **setelah** sesi menjadi final — titik tunggal yang
   dilalui tombol Kumpulkan, waktu habis (middleware `exam.active`), dan
   enforcement client-diam (`closeIdleSessions`). Tidak ada route baru:
   PRD menulis "perhitungan otomatis saat ujian berakhir", bukan endpoint
   manual (№ 34a).
2. **Aturan penskoran.** Pilihan ganda dibandingkan terhadap **label asli**
   soal lewat `StudentAnswer::originalAnswer()` (petakan `option_map`), jadi
   pengacakan opsi tidak merusak kunci. Benar = poin pivot
   `exam_questions.points` (fallback `default_points`); salah/kosong = 0.
   **Uraian tidak dinilai otomatis** — `is_correct`/`score` tetap null sampai
   guru menilai manual (sub-tahap hasil/rekap); poinnya tetap masuk
   `max_score`. Ambang sesi: `score` = `SUM(score)` jawaban yang sudah
   dinilai, `max_score` = jumlah poin seluruh soal.
3. **Idempoten & aman ulang.** `is_correct`/`score` per jawaban hanya
   ditulis kalau masih null; total sesi dihitung ulang dari `SUM(score)` di
   database (query, bukan memori). Memanggil ulang tidak menggandakan, dan
   nilai uraian manual yang diisi guru di kemudian hari tidak tertimpa saat
   sesi dinilai ulang. Efisien: per-sesi + eager loading `exam.questions` +
   `answers.question` (2 query, max ~100 soal).
4. **Kontrak payload ruang ujian tidak berubah.** `state()` endpoint JSON
   tidak menyertakan `score` — visibilitas nilai ke siswa diatur kolom
   `show_score` pada **3E**. Diuji `assertJsonMissingPath('state.score')`.
5. **Model.** `ExamSession::isGraded()` (= `score !== null`) — penanda "sudah
   pernah dinilai" untuk 3B (rekap) dan test.
6. **Test.** `tests/Feature/Exam/ExamGradingTest.php` (baru, 9 skenario):
   benar/salah/kosong PG + uraian menunggu · `option_map` (3 soal diacak,
   semua benar → 30/30) · poin pivot kustom (5+7+100 uraian) · idempoten ·
   sesi berjalan ditolak · sesi tanpa soal → 0/0 · endpoint submit menilai
   tanpa bocor skor · waktu habis (403 → `auto_submitted` + dinilai) ·
   client-diam (`closeIdleSessions` → dinilai). Plus pembaruan kontrak
   `test_submit_menutup_sesi_dan_menghitung_nilai` di `ExamApiTest` (№ 34).

---

## 3C — Penilaian Manual Uraian (Sub-tahap, Selesai — 2026-10-03)

> Cakupan: menutup celah yang tidak bisa ditutup auto-grading. **Nol
> perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration, skema tabel,
> `.env`, `ResultStatus` (urutan pemeriksaan `fromSession()` tidak diubah),
> kolom rekap, dan format CSV.
> ✅ **297 test / 1245 assertion hijau** (48 test di `ExamReportTest`),
> `pint` 113 file bersih, plus verifikasi HTTP nyata lewat kernel Laravel
> (7 skenario, transaksi di-`rollback`).

### Konteks: kenapa ini harus ada

`ExamSessionService::grade()` **sengaja tidak menilai soal uraian**, jadi
`score`/`is_correct`-nya tetap `null` sampai ada orang yang membacanya.
Sebelum sub-tahap ini tidak ada jalan untuk menutup celah itu, sehingga
`ResultStatus::AwaitingManual` tidak pernah bisa dilepas: paket yang memuat
uraian **tidak pernah** menghasilkan status Lulus/Remidial. Rekap 3B sudah
menampilkan badge "Perlu Dinilai Manual" — tapi tidak ada tombol untuk
menyelesaikannya.

### Keputusan yang mengikat (dipilih bersama, bukan default teknis)

1. **Skor adalah satu-satunya sumber kebenaran.** `is_correct` **tidak pernah**
   ditanyakan terpisah dan tidak pernah dihitung dari perband lain:
   `is_correct = score > 0`. Jadi `7 dari 10` adalah "Benar" — bukan tiga
   state (Benar/Parsial/Salah). Alasannya: kolom Benar/Salah di rekap memang
   konsep pilihan ganda, dan `ResultStatus` menghitung "menunggu penilaian"
   lewat `whereNull('is_correct')`; kalau "parsial" diwakili `null`, sesi
   tidak akan pernah keluar dari `AwaitingManual`.
2. **Uraian yang tidak dijawab otomatis 0 saat auto-grading.** Kalau tidak,
   satu soal uraian kosong mengunci seluruh rekap kelas pada `AwaitingManual`
   dan guru harus mengetik "0" di soal yang jelas kosong — hambatan tidak
   sebanding dengan hasilnya. Konsekuensi harus diingat: `answers_ungraded`
   kini hanya menghitung uraian yang **benar-benar** menunggu penilaian.
3. **Nilai di atas maksimum DITOLAK, bukan dipotong.** Nilai yang dipotong ke
   10 terlihat sah, sehingga guru tidak pernah tahu ada salah ketik.
4. **Tidak ada kolom `graded_at`** (audit jejak siapa menilai kapan) dan tidak
   ada peran `penggau` — keduanya di luar cakupan yang disepakati.
5. **Tidak ada kolom per-soal di rekap/CSV.** Satu baris per siswa tetap.
6. **Tidak ada pemilih pemisah saat unduh CSV.** Kalau kolom menyatu di satu
   mesin, itu **Pengaturan Impor** lokal mesin itu; pemilih pemisah bisa
   ditambahkan terpisah bila benar-benar dibutuhkan.

### Yang dibuat / diubah

| File                                             | Isi                                                                                           |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------- |
| `app/Services/ManualGradingService.php`          | **Baru.** `gradeEssay()`, `pointsMap()`, `maxPoints()`, penjaga `DomainException`             |
| `app/Http/Requests/Report/GradeEssayRequest.php` | **Baru.** Validasi batas atas, `answerId()`, `errorKey()`, `score()`, `after()`, `messages()` |
| `app/Http/Controllers/ReportController.php`      | `updateEssay()` + `showSession()` mengirim `$petaPoin`                                        |
| `routes/web.php`                                 | `POST reports/sessions/{session}/answers/{answer}/grade`                                      |
| `resources/views/reports/session.blade.php`      | Form penilaian per soal uraian + alert yang menempel di form yang benar                       |
| `app/Services/ExamSessionService.php`            | Cabang auto-0 untuk uraian kosong di `grade()`                                                |
| `app/Models/StudentAnswer.php`                   | `trashedQuestion()` + `isGraded()` baca atribut mentah                                        |
| `tests/Feature/Exam/ExamReportTest.php`          | 22 test 3C                                                                                    |

### Tiga jebakan yang harus dicatat, karena semuanya gagal diam-diam

1. **JANGAN baca `input('answers[42]')` atau `validated('answers[42]')`.**
   Laravel tidak mem-parse notasi kurung siku di keduanya; keduanya
   mengembalikan `null` **tanpa error**. Akibatnya nilai uraian tersimpan 0
   dan tidak ada kegagalan yang terlihat. `GradeEssayRequest::score()`
   memakai `$this->validated('answers')[$this->answerId()]` sebagai gantinya.
   Nama field memang `answers[<answer_id>]` (bukan `score` polos) karena
   satu halaman merender banyak form — kunci polos salah atribusi dan mengisi
   `old()` di setiap form. Kunci **error** pakai notasi titik (`answers.42`).
2. **`updateEssay()` me-redirect ke `route('reports.session', $session)` secara
   eksplisit, bukan `back()`.** Tanpa header `Referer` (bookmark, tombol
   Kembali sebagian peramban) `back()` mendarat di `/` dan guru kehilangan
   halaman tempat penilaiannya dikerjakan.
3. **Soal yang di-soft-delete DIKECUALIKAN dari penilaian manual.** Ini bukan
   sekadar kebijakan tampilan: `Exam::questions()` tidak memakai
   `withTrashed()`, jadi `max_score` sesi tidak menghitung soal itu dan
   `ExamSessionService::grade()` melewatinya. Kalau formnya tetap muncul,
   guru bisa mengetik nilai yang masuk ke **pembilang** tanpa pernah masuk ke
   **penyebut** — persentase rekap jadi angka yang tidak bisa dijelaskan.
   Halaman menampilkan isinya (supaya guru bisa membaca) dengan catatan
   "tidak lagi masuk hitungan nilai", dan endpoint-nya menolak dengan pesan
   yang menyebut Bank Soal, bukan "dihapus permanen" yang menyesatkan.

### Catatan harness yang HARUS diketahui sebelum menambah test flash

`config/session.php` memakai `'serialization' => 'json'`. Di harness PHPUnit
(`SESSION_DRIVER=array`, yang sebenarnya `NullSessionHandler`) tas `errors`
**tidak terbawa ke request berikutnya**, jadi pesan hasil validasi tidak pernah
sampai ke halaman. Gejalanya **sudah dibuktikan terjadi pada endpoint lama**
(`login`, `exams.store`), jadi ini bukan efek samping fitur 3C — perilaku
sungguhan di peramban sudah diverifikasi (flash error muncul di halaman
tujuan, baik lewat `php artisan serve` + cookie jar maupun lewat kernel).

Akibatnya, test dipisah dua level:

- **Jalur HTTP** → `assertSessionHasErrors(['answers.<id>' => 'Nilai tidak boleh
lebih dari N poin.'])` dengan bentuk **asosiatif**, sekaligus mengunci teks
  pesannya dan membuktikan nilai tidak tersentuh.
- **Sisi render** → Blade dirender langsung dengan
  `view(...)->with('errors', $tas)` (`renderDrilldown()` di
  `ExamReportTest`), lalu diperiksa bahwa pesannya berada **di dalam** blok
  `<form>` milik jawaban itu dan muncul **persis satu kali**.

Bentuk tas di test harus berupa array
`['default' => ['format' => 'html', 'messages' => [...]]]`, bukan objek
`ViewErrorBag`: `Store::marshalErrorBag()` mengiterasi nilai `errors` dengan
`foreach`, dan `ViewErrorBag` tidak mengimplementasikan `Traversable` dengan
seluruh propertinya `protected` — jadi iterasinya nol kali dan tasnya sampai ke
view dalam keadaan **kosong**.

### Masih terbuka (tidak disentuh di 3C)

- Jejak audit penilaian manual (`graded_at`, siapa menilai kapan).
- Siswa meninjau jawabannya sendiri setelah ujian.
- If there's a `pivot` exam_questions yang hilang, `maxPoints()` jatuh ke
  `question.default_points` — jalur itu belum punya test khusus.

---

## 3E — Visibilitas Nilai (Sub-tahap, Selesai — 2026-10-03)

> Cakupan: butir terakhir PRD § 2F — _"Visibilitas Nilai: opsi bagi guru untuk
> langsung memperlihatkan atau menyembunyikan nilai dari dashboard siswa."_
> ✅ **271 test Laravel / 1157 assertion hijau** (21 test baru: 16 feature +
> 5 unit), `pint` 111 file bersih. **Nol perubahan pada:** `prd.md`,
> `DESIGN_SYSTEM.md`, migration, skema tabel, `.env`, `ReportService`, tiga
> view rekap guru, payload JSON ruang ujian, serta routing dan RBAC.

### Konteks: yang sebenarnya ditemukan

Kolom `exams.show_score` sudah ada sejak Fase 1 — ada di migration, ada
checkbox di form, ada validasinya — **tapi tidak ada satu pun kode yang
membacanya**. Janji untuk melengkapinya tercatat di empat tempat
(`SessionController::submit()`, `ExamGradingTest`, dan dua catatan di
tasklist ini), semuanya menunjuk "sub-tahap hasil/rekap" yang oleh 3B sudah
selesai tanpa ikut menepatinya.

Yang lebih penting, **siswa belum punya permukaan nilai sama sekali** sebelum
ini: "Riwayat Ujian Saya" hanya menampilkan status sesi + "X dari Y soal
terjawab", dan satu-satunya angka nilai di seluruh halaman siswa adalah kartu
"Rata-rata Nilai" di dasbor. Jadi butir § 2F ini tidak bisa diselesaikan
sebagai "menutupi angka yang sudah ada" — permukaannya harus dibuat dulu.

### Keputusan produk

1. **Hanya angka yang disembunyikan.** Badge status (Lulus / Remidial / Perlu
   Dinilai Manual) tetap tampil saat guru mematikan `show_score`. Siswa berhak
   tahu dia perlu remedial; yang ditahan guru hanyalah angka kasarnya.
2. **Permukaannya diperluas, bukan halaman baru.** Nilai masuk ke kartu
   "Riwayat Ujian Saya" yang sudah ada. Tidak ada route, halaman, atau item
   sidebar baru.
3. **Rata-rata dasbor: semua-atau-tidak-satu.** Kalau satu saja nilai yang
   ditahan, rata-rata ikut disembunyikan. Rata-rata dengan basis parsial
   ("dari 2 dari 3") tetap membingungkan dan bisa dipakai menebak angka yang
   sengaja ditahan.
4. **Rata-rata diubah dari poin mentah ke persentase.** `40/90` dan `8/10`
   dirata-rata mentah menghasilkan angka yang tidak merepresentasikan apa pun;
   rekap guru sudah memakai persentase, jadi dasbor disamakan.

### Yang dikerjakan

- **`ExamSession::scoreVisibleToStudent()`** (baru, di model) — satu-satunya
  tempat yang memutuskan boleh atau tidaknya angka nilai sampai ke siswa. Di
  model, bukan Blade, supaya bisa diuji tanpa HTTP dan tidak tersebar di
  beberapa template dengan versi berbeda.
- **`EntryController::index()`** — `with('exam:id,title')` diperluas jadi
  `exam:id,title,show_score,passing_score` dan ditambah
  `withCount(['answers as answers_ungraded' => whereNull('is_correct')])`.
  Tanpa `passing_score`, `ResultStatus::fromSession()` salah baca
  Lulus/Remidial; tanpa `answers_ungraded`, sesi beruraian yang belum dinilai
  ikut terbaca sudah tuntas.
- **`DashboardController::student()`** — select list ditambah `max_score`,
  eager load `exam:id,show_score`, dan `$averageHidden` dikirim terpisah dari
  `$averageScore` supaya view bisa membedakan "belum ada nilai" dari "nilai
  ditahan".
- **`exam/index.blade.php`** — baris nilai per sesi plus badge `ResultStatus`
  dengan `data-result-status` sebagai hook test. Kalimatnya dirakit utuh di
  PHP, bukan dipecah antarbaris di dalam markup, supaya `assertSee()` tidak
  terpotong di antara baris.
- **`dashboard/siswa.blade.php`** — kartu rata-rata: angka ber-satuan `%`,
  dan tiga kondisi (ada angka / ditahan / belum ada) dibedakan lewat teks
  penjelasan.

### Dua bug yang ditemukan (bukan oleh test)

1. **`exam_id` hilang dari select list ⇒ nilai tidak pernah tampil ke siswa.**
   `DashboardController` membatasi select demi tidak membocorkan
   `violation_count`, dan `get(['status','score','max_score'])` ikut menjatuhkan
   `exam_id`. Karena `belongsTo` dicocokkan lewat `exam_sessions.exam_id`,
   `with('exam:...')` tetap "berhasil" — `relationLoaded()` bernilai `true` —
   tapi relasinya **null**, sehingga `show_score` selalu terbaca null dan
   setiap siswa melihat "Nilai belum dipublikasikan guru". **Tanpa error dan
   tanpa jejak apa pun**, dan gejalanya terlihat seperti fitur yang bekerja,
   bukan seperti bug. Fix: `id` + `exam_id` ikut di-select, dengan komentar
   yang menjelaskan jebaknya. Test
   `test_select_terbatas_yang_lupa_show_score_tidak_melodak` mengunci tepi ini
   sebagai perilaku yang diketahui.
2. **`closeIdleSessions()` menutup sesi "hidup" di test.** Sesi `Ongoing`
   tanpa `last_heartbeat_at` dianggap mati lalu ditutup jadi `AutoSubmitted` —
   lengkap dengan auto-grading yang mengubah `score` dari null jadi angka.
   Akibatnya test "sesi berjalan tidak menampilkan angka" justru menguji sesi
   yang sudah dinilai. Fix di test: sesi `Ongoing` diberi `last_heartbeat_at`.

### Verifikasi langsung (bukan hanya test)

Login HTTP sungguhan ke `127.0.0.1:8123`, dua sesi untuk siswa yang sama:
A `show_score=true` KKM 70 dengan 37/100, B `show_score=false` KKM 30 dengan
80/100.

| Skenario                                           | Riwayat Ujian Saya                                                                                                | Dasbor                                                                          |
| -------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| A tampil, B ditahan                                | A: "Nilai 37 dari 100 poin · 37,0%" + badge **Remidial** · B: "Nilai belum dipublikasikan guru" + badge **Lulus** | rata-rata **—** + "Nilai belum dipublikasikan guru"; tidak ada 37/80 yang bocor |
| Saklar B dibuka                                    | A: "Nilai 37 dari 100 poin · 37,0%" · B: "Nilai 80 dari 100 poin · 80,0%"                                         | rata-rata **58,5%** = (37+80)/2 dari persentase                                 |
| Guru buka `/reports/{B}` dengan `show_score=false` | —                                                                                                                 | rekap tetap menampilkan **80,0% · 80 / 100** + badge Lulus                      |

Status Lulus/Remidial terbukti tetap tampil dengan `show_score=false`, dan
rekap guru terbukti tidak terpengaruh. Data verifikasi dan skrip sementara
sudah dihapus; `exam_sessions` dikembalikan ke 0 baris.

### Berkas

`app/Models/ExamSession.php` (`scoreVisibleToStudent()`) ·
`app/Http/Controllers/Exam/EntryController.php` ·
`app/Http/Controllers/DashboardController.php` ·
`app/Enums/ResultStatus.php` (dokumentasi + catatan agregat wajib) ·
`resources/views/exam/index.blade.php` ·
`resources/views/dashboard/siswa.blade.php` ·
`tests/Feature/Exam/StudentScoreVisibilityTest.php` (baru, 16 test) ·
`tests/Unit/ExamSessionScoreVisibilityTest.php` (baru, 5 test).

### Masih terbuka (tidak disentuh di 3E)

- **Penilaian manual uraian** — tanpa ini, paket yang berisi uraian **tidak
  akan pernah** bisa berstatus Lulus/Remidial. Ujian demo hasil seeder punya
  3 uraian dari 9 soal, jadi rekap demo tidak akan pernah selesai. Ini
  kandidat sub-tahap berikutnya yang paling berdampak.
- **Peninjauan jawaban oleh siswa setelah ujian** — belum ada; jawaban siswa
  belum pernah ditampilkan ke pemiliknya. Di luar cakupan § 2F butir
  "Detail Jawaban Siswa" yang memang untuk guru.
- Kartu **"Riwayat Terakhir / Lihat detail"** di dasbor siswa tidak bisa
  diklik (`x-stat` tidak mendukung `href`). Sekarang kartu itu agak
  menyesatkan karena siswa akan mencari nilai di sana. Memperbaikinya berarti
  mengubah komponen `x-stat` yang dipakai bersama — **tidak disentuh tanpa
  keputusan eksplisit** (aturan AGENTS: jangan mengubah komponen multi-pakai).

---

## Perbaikan — Ekspor CSV Rekap Nilai (Selesai — 2026-10-03)

> Laporan dari pengguna: kolom No/Nama/NIS/Kelas dan kolom lainnya **menyatu
> jadi satu kolom** saat CSV dibuka di Excel.
> ✅ **274 test / 1165 assertion hijau** (3 test CSV baru), `pint` 111 file
> bersih. **Nol perubahan pada:** `prd.md`, `DESIGN_SYSTEM.md`, migration,
> skema tabel, `.env`, routing/RBAC, `ReportService` apart dari `csvFor()`,
> dan tabel HTML rekap.

### Akar masalahnya delimiter, bukan quoting

Sudah dibuktikan dua arah:

- **Bukan bug kutip.** `fputcsv` sudah benar mengapit nilai yang memuat
  delimiter: `2,"Budi, Santoso",VC001,X-A,...`. Gejala "satu kolom" secara
  teknis mustahil dihasilkan oleh quoting yang salah.
- **File ditulis dengan `;`.** Spreadsheet yang memecah baris dengan koma
  tidak menemukan satu pun koma, jadi seluruh isi baris mendarat di kolom A.

Yang membuat ini lolos: **test CSV-nya tautologis.**
`ExamReportTest::csvBaris()` memakai `str_getcsv($row, ';')` — delimiter yang
**sama persis dengan penulisnya**. Test itu membuktikan file konsisten dengan
`;`, tidak pernah membuktikan aplikasi spreadsheet bisa memecah kolomnya.
Bug seperti ini mustahil ditangkap oleh test yang mengulang asumsi penulisnya.

### Yang diubah

1. **Delimiter `;` → `,`** di header dan baris data `csvFor()`.
2. **`escape: ''`** (named argument) pada kedua `fputcsv`. PHP di sini 8.5.9
   dan `fputcsv` sudah berdeprecation: _"the $escape parameter must be provided
   as its default value will change"_. Kosongkan escape → quoting RFC 4180
   (`"` di dalam sel jadi `""`). Deprecation ini hilang setelah perubahan.
3. **Docblock `csvFor()`** ditulis ulang dengan alasan delimiter, supaya tidak
   ada yang mengembalikannya ke `;`.

### Delimiter dan format angka adalah satu paket

`stringify()` sudah mencetak angka dengan **titik desimal dan tanpa pemisah
ribuan** (`number_format($v, 2, '.', '')`) sejak awal. Dua hal itu tidak bisa
dibalik: kalau delimiternya koma, angka desimalnya harus titik. Sekarang
keduanya sudah satu paket yang tidak boleh dipisah. Andai delimiter koma
dipasangkan dengan angka desimal koma, angka `66.7` akan meledak jadi dua
kolom.

### Test: memutus tautologi

- `csvBaris()` memakai `str_getcsv($row, ',')` **literal** — kalau delimiter di
  service diubah lagi, test ini wajib gagal. Itu tujuannya.
- **`test_setiap_baris_csv_memiliki_jumlah_kolom_yang_sama_dengan_header`** —
  guardrail utama. Sengaja **tidak menyebut delimiter apa pun**, hanya
  membandingkan jumlah kolom tiap baris dengan header. Jadi ia menangkap
  "seluruh baris menyatu" dan tetap berguna apa pun delimiter di masa depan.
- **`test_csv_mengapit_nilai_yang_memuat_koma`** — nama berkoma tetap satu
  field. Bug "+1 kolom per nama berkoma" tak terlihat selama semua nama di
  fixture polos.
- **`test_csv_menggandakan_tanda_kutip_di_dalam_nilai`** — mengunci `escape: ''`
  lewat pemeriksaan byte mentah (`"Siti ""S"" Rajin"`), jadi file tidak diam-diam
  berubah bentuk saat PHP server diperbarui.

**Guardrail ini diuji dengan mutasi:** delimiter dikembalikan ke `;` → **6 test
CSV gagal** (4 failure + 2 error, error karena `$baris[0][9]` tidak ada — persis
gejala "satu kolom"). Dikembalikan ke `,` → hijau lagi.

### Verifikasi langsung (bukan hanya test)

Login HTTP sungguhan ke `127.0.0.1:8124`, unduh `/reports/11/export`, lalu
file di-parse dengan **`Microsoft.VisualBasic.FileIO.TextFieldParser`**
(parser RFC 4180 yang benar-benar terpisah dari kode aplikasi):

```
Total baris (termasuk header): 5
Titik koma ada di file?         False
  14 kolom | kolom-2 = Nama Siswa
  14 kolom | kolom-2 = Andi Prasetyo
  14 kolom | kolom-2 = Budi, Santoso     <- berkoma, tetap satu field
  14 kolom | kolom-2 = Citra "C" Dewi    <- berutip, tetap satu field
  14 kolom | kolom-2 = Dewi Lestari
```

BOM tetap ada (`EF BB BF`), angka tetap titik desimal tanpa pemisah ribuan.
Data verifikasi & skrip sementara dihapus; data ujian pengguna
(`uts fisika`) tidak disentuh.

### Bug kedua yang ditemukan di rounds ini

**`test_nilai_siswa_lain_tidak_bocor` dari 3E ikut rapuh** — ia assert angka
polos `99` tidak ada di seluruh HTML. Padahal halaman menyisipkan URL font dari
**Vite dev server**, dan hash-nya sewaktu-waktu bisa memuat `99`
(`.../fonts/784399051a9c4159.woff`). Test gagal karena isi URL aset, bukan
karena nilai bocor — kelas rapuh yang sama dengan tautologi CSV di atas.
Diperbaiki dengan mengunci **bentuk nilai** (`Nilai99dari`, `99,0%`) yang hanya
muncul kalau nilai benar-benar bocor. Terverifikasi: suite hijau 2× berturut
dengan Vite aktif, kondisi yang sebelumnya memicu kegagalan.

### Catatan tersisa

Delimiter koma adalah pilihan yang benar secara standar (`text/csv` = RFC 4180,
dan format angka di file ini sudah dirancang untuk koma). Kalau di komputer
tertentu file masih menyatu, penyebabnya ada di **pengaturan impor Excel**
program itu — jalan keluarnya adalah menambahkan pilihan delimiter saat
mengunduh. Belum dikerjakan karena koma sudah disepakati.

### Berkas

`app/Services/ReportService.php` (delimiter + `escape` + docblock) ·
`tests/Feature/Exam/ExamReportTest.php` (`csvBaris()` + 3 test guardrail) ·
`tests/Feature/Exam/StudentScoreVisibilityTest.php` (assertion rapuh).

---

## Ronde A — Perbaikan Bug, N+1, dan Dead Code (Selesai - 2026-10-04)

Ronde ini bukan fitur baru. Semua item yang dikerjakan di sini sudah
"selesai" di tasklist, tapi implementasinya masih cacat di satu titik. Yang
memicu ronde ini adalah catatan di bagian `## 2B - Kelola Ujian` yang sudah
menandai sendiri lima item sebagai layak dikerjakan ulang dalam ronde
tersendiri. Tiga di antaranya sudah diselesaikan di ronde ini.

### A1 — Ruang ujian merender teks soal sebagai tag mentah

Dari 7 situs render `question.text` di aplikasi, **6 sudah benar** dan 1
tidak: `resources/views/exam/room.blade.php` memakai `{{ $question?->text }}`
sedangkan 5 situs lain memakai pagar kedua:

```blade
{!! \App\Support\HtmlSanitizer::display($question->text) !!}
```

Konsekuensinya: setiap soal berformat (dari editor Bank Soal maupun import
Word) tampil ke siswa sebagai teks literal — `&lt;b&gt;` — di halaman yang
justru paling sering dipakai. Ini temuan terburuk di ronde ini karena tidak
menampakkan dirinya di kode mana pun; hanya terlihat setelah seluruh situs
render dibandingkan satu per satu.

Yang perlu dibuktikan sebelum dan sesudah perubahan:

1. **Pagar pertama sudah ada di jalur tulis**, jadi `display()` (yang
   memanggil `sanitize()`) bersifat **idempoten** untuk data yang ditulis
   lewat aplikasi: pemangkasan spasi, `trim`, dan batas 5000 karakter sudah
   diterapkan saat menyimpan. Diuji langsung — `a < b`, `5 < 10`, `c>d`, dan
   `2 <sup>3</sup>` semuanya lolos apa adanya, dan `sanitize(display(x)) ==
sanitize(x)`. Jadi **tidak ada regresi whitespace untuk soal matematika**.
2. **Markup yang diizinkan** (`<p>`, `<strong>`, `<b>`, `<ul>`, `<li>`)
   sekarang ter-render sebagai format.
3. **Markup yang dilarang** (`<script>`, `<img onerror=…>`) dibuang beserta
   isinya — lebih baik daripada ditampilkan sebagai teks, karena isi
   berbahaya tidak lagi muncul di layar siswa sama sekali.
4. `<textarea>` di `questions/form.blade.php:97` **sengaja** tetap `{{ }}`:
   guru harus melihat markup mentah supaya bisa mengeditnya. Ini satu-satunya
   pengecualian yang sah, dan dikecualikan secara eksplisit di test.

Catatan penting: test lama `ExamEntryTest::test_ruang_ujian_menampilkan_teks_soal_ter_escape`
sebenarnya **mengunci perilaku `{{ }}` secara sengaja**. Test itu ditulis untuk
membuktikan keamanan XSS (tidak ada `<script>` yang bisa dieksekusi), dan
assert keduaCS-nya sekaligus mengunci _cara_ Pencapatannya. Assertion
keamanannya tetap berlaku; assertion cara-nya yang sekarang berubah, karena
`'&lt;script&gt;'` muncul di halaman berarti konten berbahaya justru dibiarkan
terlihat oleh siswa. Test diganti, bukan dihapus, dan sekarang menguji
kontrak yang lebih kuat.

### A1b — Teks soal di Bank Soal dibungkus `<p>`

Tertangkap oleh aturan yang sama. `questions/index.blade.php:114` memakai
`<p>` sebagai pembungkus, padahal `HtmlSanitizer::ALLOWED_TAGS` **mengizinkan
tag `<p>`**. Peramban menutup `<p>` luar lebih dulu saat menemukan `<p>` dalam
(aturan HTML "a `p` start tag in body" ketika ada `p` terbuka), sehingga
`line-clamp-2` dan `max-w-md` pada elemen luar ikut mati dan sel tabel
merembet. Diubah ke `<div>` — **kelas Tailwind tidak berubah satu pun**, dan
karena preflight sudah menolahkan margin, `<p>` dan `<div>` identik secara
visual.

Ruang ujian (`exam/room.blade.php`) mendapat perlakuan yang sama pada ronde
yang sama.

### A2 — N+1 di halaman daftar ujian

`ExamPolicy::delete()` memakai `$exam->sessions()->doesntExist()`, dan ability
itu dipanggil `@can('delete', $exam)` **sekali per baris** di
`resources/views/exams/index.blade.php`. Terukur **16 query `exam_sessions`
untuk 15 ujian** (15 dari `@can` + 1 dari `withCount`).

Diperbaiki dengan `withExists(['sessions as has_sessions'])` di
`ExamController::index()`: subselect di SQL yang sama, **nol query tambahan
dan nol baris tambahan**. Sengaja bukan `with('sessions')` — yang itu akan
menarik seluruh baris sesi (ratusan untuk ujian 200 siswa) hanya untuk
menjawab "ada atau tidak".

`Exam::hasSessions()` memakai atribut itu kalau ada, dan jatuh ke
`$this->sessions()->exists()` kalau tidak — halaman form ujian memeriksa satu
model saja, jadi satu query di situ memang wajar.

### A3 — `Exam::scopeVisible()` dead code

Tidak dipanggil dari mana pun, dan **salah kalau dipanggil**: ia memfilter
kolom `exams.status` yang basi, sementara sumber kebenaran status adalah
jadwal (`ExamStatus::fromSchedule()`). Dihapus. Docblock di
`ExamManagementService` yang merujuknya ikut diperbarui.

### A4 — `ExamStatus::Draft` tidak pernah terjadi

Case enum `Draft` tidak pernah di-assign di jalur mana pun, dan
`ExamStatus::fromSchedule()` tidak pernah mengembalikannya. Yang membuat
"kemungkinan" ini terlihat nyata:

- **UI** — opsi filter "Draft" di daftar ujian yang **selalu mengembalikan 0
  baris**. Menawarkan sesuatu yang mustahil terjadi lebih buruk daripada tidak
  menawarkan apa-apa.
- **Kode** — cabang `match` `"Draft" => ['neutral', 'Draft']` di
  `exams/index.blade.php` dan cabang `ExamStatus::Draft->value` di
  `applyStatusFilter()` sama-sama tak terjangkau.
- **Database** — default kolom `exams.status` di migrasi asli adalah
  `'draft'`, nilai yang setelah case ini dihapus menjadi **DI LUAR enum**.

Poin terakhir itu yang menentukan. `exams.status` setelah A3+A4 jadi **kolom
tulis saja** — tidak ada satu pun `where('status', …)` untuk tabel `exams` di
seluruh aplikasi. Jadi menghapus case enum tanpa menyentuh default kolom
bakal meninggalkan jebakan: begitu ada baris yang lahir tanpa menyet status
(mis. `INSERT` mentah, atau seeder versi lama), `Exam::status` melempar
`ValueError`.

Semua jalur aplikasi sekarang memang menyet status — factory, seeder, dan
`ExamManagementService` — jadi default itu belum pernah terpicu. **Tapi itu
jebakan, bukan jaminan.** Diperbaiki migrasi
`database/migrations/2026_10_04_000002_fix_exams_status_default.php`.

Yang **tidak** disentuh: indeks `(status, start_time)` dibiarkan apa adanya
membongkarnya tidak memberi manfaat apa pun sekarang.

`down()` sengaja **tidak** mengembalikan default ke `'draft'`. `ExamStatus`
adalah kode dan tidak ikut di-rollback, jadi memulihkan `'draft'` hanya
membuka kembali `ValueError` yang sama dengan nilai yang tidak punya case
sama sekali. Konsekuensinya siklus `migrate` → `migrate:rollback` →
`migrate` tidak mengembalikan kolom ke keadaan semula; `up()` dibuat
idempoten terhadap keadaan itu. Sudah diuji siklusnya di database dev.

### A5 — `exams.status` kolom tulis-saja (**DOKUMENTASI SAJA, tidak diubah**)

Catatan untuk ronde berikutnya, bukan pekerjaan ronde ini. Setelah A3+A4,
kolom `exams.status` sudah tidak dibaca siapa pun. Dua opsi nanti:

- **biarkan** — tidak berbahaya selama default-nya sudah tervalidasi (lihat
  A4), dan nilainya berguna sebagai jejak audit "status saat disimpan".
- **drop kolomnya** — hanya setelah memastikan tidak ada kebutuhan laporan
  atau migrasi yang membacanya, karena menghapusnya butuh migrasi baru dan
  keputusan ini belum diambil.

Tidak diambil dalam ronde ini karena tidak ada alasan yang cukup kuat, dan
karena termasuk perubahan skema yang tidak diminta.

### Verifikasi

| Yang dicek                                                     | Hasil                                                                                                  |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| `phpunit` (3× berturut-turut)                                  | 358 test / 1394 assertion hijau, konsisten                                                             |
| `pint --test`                                                  | 123 file bersih                                                                                        |
| `npm run build`                                                | sukses, nol kelas baru                                                                                 |
| `view:cache`                                                   | seluruh Blade kompilasi                                                                                |
| `php -l` tiap file PHP yang diubah                             | bersih                                                                                                 |
| Scan CJK/fullwidth/U+FFFD tiap file tersentuh                  | bersih                                                                                                 |
| Live HTTP — Bank Soal, Daftar Ujian, Form Ujian, Rekap (admin) | 200, artefak encoding 0                                                                                |
| Live HTTP — **Ruang Ujian (siswa)**                            | 200, markup ter-render sebagai format, `&lt;strong&gt;` tidak ada                                      |
| Migrasi di database dev                                        | default `'draft'` → `'scheduled'`, indeks utuh, **checksum seluruh baris dev identik sebelum/sesudah** |
| Uji balik tiap test baru                                       | test A1 gagal 4× saat bug dikembalikan; test A2 gagal dengan angka 16                                  |

Catatan live HTTP: ruang ujian **belum pernah** di-render langsung sebelumnya
di ronde ini, jadi ini pertama kali. Sesi siswa dibuat sementara lalu
dihapus kembali, dan jadwal ujian #1 dipulihkan ke nilai aslinya — diverifikasi
lewat checksum jumlah baris dan max id. `public/hot` tertinggal dari sesi
`npm run dev` sebelumnya membuat halaman live menunjuk Vite `:5173` yang tidak
berjalan, jadi verifikasi tampilan dilakukan lewat CSS build (seluruh kelas yang
dipakai sudah ada, nol kelas baru) — bukan lewat browser.

### Catatan tersisa

- **Test berbasis DOM untuk bersarang `<p>` tidak bisa dipercaya.** Sudah
  ditulis lalu dibuang; alasannya di Catatan Teknis № 43.
- **Kelas penandaan (2D) belum bisa ditulis oleh import Word.** Sudah
  dicatat di 2D sebagai keputusan sadar, bukan kelalaian.
- **`exams.status`** — lihat A5.

### Berkas

`app/Enums/ExamStatus.php` (hapus case Draft) ·
`app/Models/Exam.php` (hapus `scopeVisible`, tambah `hasSessions`) ·
`app/Policies/ExamPolicy.php` (`delete()`) ·
`app/Http/Controllers/ExamController.php` (`withExists`, filter status, `$locked`) ·
`app/Services/ExamManagementService.php` (komentar) ·
`app/Services/WordQuestionParser.php` (docblock `joinParagraphs`) ·
`resources/views/exam/room.blade.php` (A1) ·
`resources/views/questions/index.blade.php` (A1b) ·
`resources/views/exams/index.blade.php` (A4) ·
`database/migrations/2026_10_04_000002_fix_exams_status_default.php` (baru) ·
`tests/Feature/QuestionTextRenderContractTest.php` (baru) ·
`tests/Feature/Exam/ExamCrudTest.php` (3 test A2/A4) ·
`tests/Feature/Exam/ExamEntryTest.php` (kontrak A1 diperbarui).

---

## Ronde B - Laporan Pelanggaran (8.2) (Selesai - 2026-10-04)

Item tunggal. Berbeda dari Ronde A, ronde ini menambah fitur, bukan
memperbaiki. Yang menambah bobotnya: item ini adalah pemakai pertama dari
tabel `violations` sebagai sumber laporan, dan tabel itu sampai sekarang
hanya ditulis, belum pernah dibaca untuk ditampilkan.

### B1 - Angka laporan dihitung ulang dari log, bukan dari counter

`exam_sessions.violation_count` kelihatan seperti sumber yang benar dan
memang dipakai 3B. Ia tidak bisa dipakai. `logViolation()` menaikkan
counter pada instance model di memori lalu `save()`, jadi dua request yang
datang bersamaan untuk sesi yang sama masing-masing membaca counter lama,
masing-masing menambah satu, dan masing-masing menulis hasil yang sama.
Satu kejadian hilang dari counter; keduanya ada di log. Laporan yang
membaca counter akan menampilkan angka yang terlalu kecil dan tidak akan
pernah bisa dijelaskan.

Akibatnya `ViolationReportService` menghitung ulang dari `violations`
dengan `whereIn('violation_type', ViolationType::countedValues())`, dan
`showSession()` melakukan hal yang sama. Keduanya sengaja dikunci test yang
sama: `test_angka_drilldown_sama_dengan_laporan()`.

Yang perlu dibuktikan adalah bahwa kedua halaman itu tidak bisa berbeda
kabar, jadi angka yang sama harus muncul di keduanya untuk sesi yang sama. `violation_count` yang sengaja dibuat salah (`forceFill` 99 pada
session yang log-nya berisi 3) diuji untuk memastikan keduanya mengabaikan
kolom itu.

### B2 - Dua jebakan LIKE yang lolos dari test hijau

Keduanya ketahuan saat menulis test 8.2, bukan saat membaca kode. Keduanya
juga punya sifat yang sama: halaman tetap 200, tidak ada error, dan
datanya justru **lebih banyak** dari yang seharusnya. Detailnya di Catatan
Teknis № 48.

`whereHas('user', fn ($u) => $u->orWhere(...)->orWhere(...))` menyambungkan
pencarian dengan boolean `or` ke `user_id = users.id` milik Eloquent, jadi
subquery-nya selalu benar dan pencarian tidak pernah memfilter apa pun.
Di halaman ini itu berarti membocorkan nama siswa yang tidak seharusnya
tampil, jadi diperlakukan sebagai bug otorisasi.

`likePattern()` men-escape `%` dan `_`, tapi MariaDB memakai `\` sebagai
escape bawaan sedangkan SQLite tidak punya escape bawaan sama sekali.
Hasil benar di produksi dan salah di test. Diperbaiki dengan klausa
`ESCAPE ?` eksplisit di setiap query.

Cara membuktikannya ada di `test_pencarian_mengescape_wildcard_like()`:
karena test memakai nama yang benar-benar memuat `%`, hasil yang benar
("cocok satu orang") bisa dibedakan dari hasil salah ("cocok semua orang").
Versi pertama test memakai nama tanpa `%`, jadi dua hasilnya identik dan
test itu tidak membuktikan apa pun.

### B3 - Filter GET: dibuang + diperingatkan, bukan ditolak

Form filter di URL yang harus bisa dibagikan tidak bisa membalas 422. Tapi
juga tidak boleh diam-diam berubah jadi "semua", karena itu menampilkan
lebih banyak data dari yang diminta. `ViolationReportRequest` membuang nilai
yang tidak dikenal, mencatatnya di `droppedFilters()`, dan Blade
menampilkan peringatan berisi nama filter yang diabaikan. `exam` justru
sengaja tidak divalidasi `exists` (Catatan Teknis № 47).

`q` dibaca lewat `request()->query()` dan diteruskan ke Blade, bukan lewat
`old()`. Alasannya teknis tapi nyata: `config/session.php` memakai
`'serialization' => 'json'`, sementara driver session PHPUnit adalah
`NullSessionHandler`, jadi data flash tidak pernah sampai ke request
berikutnya. Test pun memakai query string, bukan `withSession()`.

### B4 - "Visualisasi" tanpa grafik, dan tanpa role baru

PRD § 2G menyebut laporan "dan visualisasi". `DESIGN_SYSTEM.md` § 12
"Monitoring Ujian" menetapkan `x-stat` + tabel peserta dan tidak menyebut
grafik, meter, atau diagram sama sekali. Dua opsi ada: menambah library chart
(melanggar aturan stack dan, lebih penting, menambah bentuk visual yang
tidak ada di design system), atau membaca kata "visualisasi" sebagai angka
bersize besar plus persentase per jenis. Yang kedua dipilih, jadi
`DESIGN_SYSTEM.md` **tidak perlu diubah** dan tidak ada komponen baru.

PRD juga menyebut "pengawas" sebagai pemakai laporan. Role itu tidak ada di
sistem dan tidak pernah disebut di `prd.md` sebagai role; menambahnya berarti
satu paket role + permission + policy + halaman login tanpa perlu. Laporan
dibuka untuk `admin` dan `guru`. Ini juga konsisten dengan temuan di
Catatan Teknis № 49: halaman pengguna masih `coming-soon`, jadi belum ada
bagian dari sistem ini yang jelas membutuhkan orang keempat.

Sidebar "Pengawasan" yang dulu satu entri dengan wildcard `reports.*` dipecah
dua: "Rekap Nilai" dan "Monitoring Pelanggaran", dengan active state
persis-cocok, bukan wildcard. Wildcard dulu membuat halaman ini selalu terlihat
aktif bersama rekap nilai.

### B5 - Hook test yang ditambahkan ke komponen

`x-stat` dapat atribut `data-stat-label` dan `data-stat-value`, dan `x-input`
mendapat prop `value` opsional (`$value ?? old($name)`, jadi `old()` tetap
menang untuk form yang me-redirect, dan nol perubahan untuk pemanggil
yang ada). Keduanya dibutuhkan karena nama kartu dan jenis pelanggaran muncul
lagi di teksripsi halaman, jadi `assertSee` tidak bisa tahu angka milik kartu
mana. Hook yang sama sudah dipakai halaman rekap lewat `data-result-status`.

### Catatan tersisa

- **`data-rincian` ditambahkan pada `<table>` rincian**, bukan `<x-table>`.
  Test membaca DOM, dan `x-table` bukan elemen HTML, jadi XPath tidak pernah
  menemukannya. Baris pertama versi test memakai `//x-table[@data-rincian]`
  dan mengembalikan array kosong tanpa gagal.
- **`DOMElement` PHP tidak punya `querySelector()`.** Dua test versi pertama
  memakainya; konversi ke `DOMXPath` yang benar. `DOMDocument` bawaan PHP
  adalah parser HTML, bukan DOM HTML5 browser.
- **Urutan seri pada rincian per jenis mengikuti urutan enum.** Pengurutan di
  service stabil, jadi dua jenis dengan jumlah sama tidak bertukar posisi tiap
  kali halaman di-refresh.
- **8.3 dan 10.6 sudah diputuskan** (CSV dulu lalu `.xlsx`; Dusk untuk
  browser sungguhan) setelah ronde ini ditutup. **Keduanya kini selesai**:
  10.6 (item 10.6, Catatan Teknis № 50) dan 8.3 dua tahap (Catatan Teknis
  № 53 & 59), termasuk hutang teknis yang harus diterima eksplisit.
- **Fase 4 "2H Kelola Pengguna" dulu belum punya item** (Catatan Teknis
  № 49). Kini **8.4 & 8.5 selesai** (lihat sub-tahap "## 8.4 — Kelola
  Pengguna", "## 8.5 — CRUD Mata Pelajaran", dan Catatan Teknis № 51 & 52);
  **8.3 selesai dua tahap** — Tahap 1 (CSV) 2026-10-05 (sub-tahap "## 8.3",
  Catatan Teknis № 53) dan Tahap 2 (`.xlsx`/`.xlsm`) 2026-10-06 (sub-tahap
  "## 8.3 Tahap 2", Catatan Teknis № 59); dan **10.7 responsivitas halaman
  siswa selesai 2026-10-05** (item 10.7, Catatan Teknis № 57).
  **Fase 4 kini tuntas seluruhnya.** Pengecualian aturan stack untuk
  `phpoffice/phpspreadsheet` sudah diberikan pemilik proyek dan dipakai
  sesuai Catatan Teknis № 59; perubahan lain yang menutup Fase 4 adalah
  penargetan kelas untuk siswa (Catatan Teknis № 58).

### Verifikasi

**392 test / 1566 assertion hijau** (33 test `ViolationReportTest` baru + 1
test `EnumTest` baru + 358 test lama), `vendor\bin\pint --test` 126 file
bersih, `npm test` 24/24, `npm run build` sukses, `php artisan view:cache`
bersih.

Verifikasi live (dev server + `curl`/HTTP, sesi `admin`): `/reports/violations`
200 dengan keempat kartu terisi (Total Pelanggaran 2, Sesi Bermasalah 1, Di
Ambang Batas 0, Jenis Paling Sering 1), `data-rincian` dan `data-violation-row`
ter-render, filter `q`/`type` bekerja dan isiannya bertahan di form, `?type=bogus`
memunculkan peringatan "diabaikan" dengan status 200, `?exam=<id>-asing`
menghasilkan laporan kosong tanpa peringatan, drilldown
`/reports/sessions/32` menampilkan `Pelanggaran = 2 dihitung` dan daftar
riwayat, dan aset Vite termuat dari `public/build/assets/app-B7IdbiVI.css`
(`public/hot` sudah dihapus supaya halaman tidak lagi mencoba memanggil Vite
dev server yang tidak jalan).

### Berkas

`app/Services/ViolationReportService.php` (baru) ·
`app/Http/Requests/Report/ViolationReportRequest.php` (baru) ·
`app/Enums/ViolationType.php` (`countedValues()` + docblock) ·
`app/Http/Controllers/ReportController.php` (`violations()`, `showSession()`) ·
`routes/web.php` (`reports/violations` didaftarkan sebelum `reports/{exam}`) ·
`resources/views/reports/violations.blade.php` (baru) ·
`resources/views/reports/session.blade.php` (angka dihitung ulang + kartu riwayat) ·
`resources/views/reports/index.blade.php` (tombol pintasan) ·
`resources/views/partials/sidebar.blade.php` (menu dipecah dua) ·
`resources/views/components/stat.blade.php` (hook `data-stat-*`) ·
`resources/views/components/input.blade.php` (prop `value` opsional) ·
`tests/Feature/Exam/ViolationReportTest.php` (baru, 33 test) ·
`tests/Unit/EnumTest.php` (1 test `countedValues()`) ·
`tests/Feature/Exam/ExamReportTest.php` (helper `renderDrilldown()`) ·
`tests/Feature/Exam/ExamEntryTest.php` (assertion sidebar) ·
`tasklist.md`.

## 8.4 — Kelola Pengguna (Sub-tahap, Selesai — 2026-10-04)

> **Nol perubahan pada logika ujian, parser Word, scoring, atau `.env`.**
> Satu migrasi aditif (`users.is_active`, default `true`) dan satu
> penambahan validasi login. Tidak ada kolom yang diubah/dihapus.

### Keputusan inti: nonaktifkan, bukan hapus

`exam_sessions.user_id` memakai `cascadeOnDelete()`, jadi hard delete
memusnahkan riwayat nilai & pelanggaran. Soft delete ditolak karena
`session->user` menjadi null untuk baris ter-_trash_ sehingga semua query
laporan harus diubah ke `withTrashed()`. Dipilih kolom `is_active` boolean:
baris tetap hidup, relasi tetap utuh, hanya login yang diblokir. Alasan
lengkap di Catatan Teknis № 51.

### Backend

- **Migrasi** `2026_10_04_000003_add_is_active_to_users_table.php` —
  `boolean('is_active')->default(true)->after('class_name')->index()`.
  Default `true` supaya seluruh baris lama tetap aktif tanpa backfill.
- **Model `User`** — `is_active` masuk `#[Fillable]`, cast `boolean`,
  method `isActive()`. Factory dapat state `inactive()`.
- **`LoginRequest::authenticate()`** — akun nonaktif ditolak setelah
  kredensial benar, `Auth::logout()` mencabut sesi, pesan khusus.
- **`UserPolicy`** — tambah `deactivate` (admin & bukan diri sendiri) dan
  `activate` (admin saja); `resetPassword` sudah ada.
- **`UserManagementService`** — create/update/resetPassword/deactivate/
  activate; kelas hanya disimpan untuk siswa (`ClassLabel::normalize`),
  peran lain `null`.
- **`UserController`** (tipis) — index/create/store/edit/update/
  editPassword/resetPassword/deactivate/activate. Index pakai eager
  loading implisit (hanya tabel `users`), pencarian nama/NIS dengan
  `LIKE`, filter peran & status, `paginate(15)->withQueryString()`.
- **Form Requests** `User/StoreUserRequest`, `User/UpdateUserRequest`,
  `User/ResetUserPasswordRequest` — `username` unik (di-`ignore` saat
  update), `class_name` `required_if:role,siswa`, sandi `min:6 confirmed`.
- **Routes** `users.*` menggantikan `Route::view(..., 'coming-soon')`;
  "hapus" dipisah jadi `PUT {user}/deactivate` & `PUT {user}/activate`
  (bukan `DELETE`).

### Frontend (mengikuti DESIGN_SYSTEM.md)

- `resources/views/users/index.blade.php` — 4 `x-stat`, form filter,
  tabel dengan `x-badge` peran & status, aksi edit/reset/nonaktifkan.
- `resources/views/users/form.blade.php` — mode tambah/ubah, sandi hanya
  di mode tambah, field Kelas disembunyikan JS saat peran non-siswa.
- `resources/views/users/password.blade.php` — reset sandi terpisah.
- `resources/js/users/form.js` (entry Vite baru) — toggle field Kelas.
- `dashboard/admin.blade.php` — 4 kartu placeholder diganti angka nyata
  dari `DashboardController` (pengguna, mapel, ujian berjalan,
  pelanggaran). Nol komponen baru; semua memakai `x-stat`/`x-card` yang
  sudah ada.

### Verifikasi

`php artisan test` **411 hijau / 1624 assertion** (17 test
`UserManagementTest` baru: RBAC, tambah, unik, wajib kelas, min sandi,
non-siswa tanpa kelas, ubah, sandi tak berubah, reset, nonaktifkan tanpa
hapus, login ditolak, aktifkan kembali, admin tak bisa nonaktifkan diri,
filter peran, cari nama, buka form). `pint --test` 13 berkas bersih.
`npm run build` sukses dengan entry `form-GqZwkXsQ.js` (users).

### Berkas

`database/migrations/2026_10_04_000003_add_is_active_to_users_table.php`
(baru) · `app/Models/User.php` · `database/factories/UserFactory.php` ·
`app/Http/Requests/Auth/LoginRequest.php` · `app/Policies/UserPolicy.php` ·
`app/Services/UserManagementService.php` (baru) ·
`app/Http/Controllers/UserController.php` (baru) ·
`app/Http/Requests/User/{StoreUserRequest,UpdateUserRequest,ResetUserPasswordRequest}.php`
(baru) · `routes/web.php` · `resources/views/users/{index,form,password}.blade.php`
(baru) · `resources/js/users/form.js` (baru) · `vite.config.js` ·
`app/Http/Controllers/DashboardController.php` ·
`resources/views/dashboard/admin.blade.php` ·
`tests/Feature/User/UserManagementTest.php` (baru) · `tasklist.md`.

## 8.5 — CRUD Mata Pelajaran (Sub-tahap, Selesai — 2026-10-05)

> **Nol migrasi, nol perubahan skema, nol perubahan pada logika soal/ujian.**
> Yang berubah hanya-additif: satu controller, satu service, satu helper
> normalisasi, dua Form Request, dua view, enam route, dan policy yang
> sebelumnya wildcard `true`.

### Keputusan inti: hapus hanya kalau belum terpakai, tanpa status

`questions.subject_id` dan `exams.subject_id` sudah `cascadeOnDelete()`.
Soft delete tidak melindungi apa pun (baris soal/ujian tetap ikut hilang),
sedangkan kolom status justru membuka celah baru: ketiga form yang mengisi
dropdown mapel memanggil `Subject::query()->orderBy('name')` tanpa filter,
jadi mapel nonaktif akan tetap bisa dipilih. Kedua alternatif ditolak;
dipilih **tolak hapus** (403) untuk mapel terpakai. Alasan lengkap di
Catatan Teknis № 52.

### Backend

- **Helper `App\Support\SubjectCode`** — `normalize()`: `trim` + huruf besar.
- **`SubjectService`** (baru) — create/update/delete; `code` selalu
  dinormalisasi, `description` kosong disimpan `null`.
- **Form Requests** `Subject/StoreSubjectRequest`,
  `Subject/UpdateSubjectRequest` — `name` & `code` unik, `code`
  dinormalisasi di `prepareForValidation()`, pesan berbahasa Indonesia.
- **`SubjectController`** (baru, tipis) — index/create/store/edit/update/
  destroy. Index: `scopeSearch()` (nama/kode), `withCount(['questions',
'exams'])`, `paginate(15)->withQueryString()`, kartu ringkasan dihitung
  dari seluruh data (`whereHas('questions')->orWhereHas('exams')`).
- **`Subject`** — `scopeSearch()`, `hasUsage()` (dua jalur: pakai
  `*_count` yang sudah termuat, fallback query).
- **`SubjectPolicy`** — `viewAny`/`view` berubah dari `true` menjadi
  admin-saja; `delete` memakai `hasUsage()`.
- **`routes/web.php`** — grup `role:admin` untuk `subjects.*` digeser
  **DI ATAS** grup `role:admin,guru` (urutan middleware adalah kontrak).

### Frontend

- `resources/views/subjects/index.blade.php` (baru) — 2 `x-stat`, form
  filter, tabel (nama · kode sebagai `<code>` · deskripsi · jumlah
  soal/ujian sebagai `x-badge`), aksi ubah/hapus. Hook `data-subject-delete`.
- `resources/views/subjects/form.blade.php` (baru) — mode tambah/ubah,
  kartu "Pemakaian" pada mode ubah.
- `resources/views/partials/sidebar.blade.php` — entri "Mata Pelajaran"
  dipindah ke blok `@role('admin')`.
- Nol komponen baru; seluruhnya `x-stat`/`x-card`/`x-badge`/`x-button`/
  `x-input` yang sudah ada.

### Verifikasi

`php artisan test` **436 hijau / 1692 assertion** — 22 test
`SubjectCrudTest` baru + 3 test `RoleAccessTest` baru (guru forbidden,
admin boleh, mapel terpakai tidak boleh dihapus). `pint --test` 145 file
bersih. `php artisan view:cache` bersih. `npm run build` sukses. 6 route
`subjects.*` terverifikasi lewat `route:list` — semuanya
`middleware: web, auth, role:admin`.

### Berkas

`app/Http/Controllers/SubjectController.php` (baru) ·
`app/Services/SubjectService.php` (baru) ·
`app/Support/SubjectCode.php` (baru) ·
`app/Http/Requests/Subject/{StoreSubjectRequest,UpdateSubjectRequest}.php`
(baru) · `app/Models/Subject.php` · `app/Policies/SubjectPolicy.php` ·
`routes/web.php` · `resources/views/subjects/{index,form}.blade.php`
(baru) · `resources/views/partials/sidebar.blade.php` ·
`tests/Feature/Subject/SubjectCrudTest.php` (baru) ·
`tests/Feature/RoleAccessTest.php` · `tasklist.md`.

## 8.3 - Impor Massal Pengguna (Sub-tahap, TUNTAS - 2026-10-06)

> **Tahap 2 (`.xlsx`) selesai 2026-10-06** dengan pengecualian aturan stack
> yang sudah disetujui: `phpoffice/phpspreadsheet` ^5.10 + `ext-gd`.
>
> **Janji Tahap 1 ("cukup menambah satu kelas parser") setengah terpenuhi,
> dan itu dicatat jujur.** Yang benar: **kedua Form Request tidak perlu
> disentuh sama sekali** — aturan `mimes` dan pesannya sudah membaca daftar
> dari parser yang terikat. Yang tidak benar: `BulkUserImportService`
> (satu baris), interface `parse()`, `UserImportController`, `routes/web.php`,
> dan kedua halaman ikut berubah — karena **path berkas upload di server tidak
> punya ekstensi** (`/tmp/php1234`), jadi parser tidak bisa menebak formatnya
> dan harus menerimanya dari klien. Detail dan alasannya di Catatan Teknis
> № 59.

### Keputusan inti: alur 4 langkah, data baris tinggal di server

1. **Unggah -> pratinjau + validasi per baris -> pilih baris -> simpan.**
   Bukan insert langsung. CSV tidak bertipe kolom, jadi `role` dan
   `class_name` wajib diperiksa baris demi baris; insert langsung akan
   menggagalkan seluruh impor pada baris ke-47 tanpa memberi tahu baris
   mana yang salah.
2. **Formulir hanya boleh mengirim NOMOR BARIS.** Isi baris selalu diambil
   dari session pratinjau. Kalau formulir mengirim isi baris, `unique`
   bisa dilewati karena validasi dijalankan atas nilai yang dikendalikan
   klien - dan pratinjau bisa menampilkan isi berbeda dari yang tersimpan.
3. **Tanpa kolom kata sandi di CSV.** Sandi ditetapkan admin sekali untuk
   seluruh impor. Kolom sandi di CSV berarti kredensial ikut tersebar ke
   semua orang yang menerima berkasnya.
4. **Akses: admin saja**, seperti seluruh `users.*` (middleware
   `role:admin` + `UserPolicy`), dengan entri sidebar di blok
   `@role('admin')`.

### Backend

- **`App\Contracts\BulkUserParser`** (baru) - interface parse: `extensions()`,
  `parse()`, plus konstanta `MAX_ROWS` / `MAX_KILOBYTES`. Ada supaya Tahap 2
  tidak menyentuh pemanggil mana pun. Parser tidak pernah menyentuh
  database; format tak terbaca dilempar sebagai `RuntimeException` berbahasa
  Indonesia, bukan ditelan diam-diam.
- **`App\Services\CsvUserParser`** (baru) - `fgetcsv()` saja, nol dependensi
  baru. Deteksi delimiter otomatis (koma, titik koma, tab, garis tegak),
  buang BOM UTF-8, lewati baris kosong sambil mencatat nomornya, header
  dinormalisasi (trim + lowercase) dan di-_map_ per nama sehingga urutan
  kolom bebas.
- **`App\Support\UserProfileRules`** (baru) - SATU sumber aturan + pesan
  validasi profil pengguna, dipakai bersama oleh `StoreUserRequest`,
  `UpdateUserRequest`, dan importer. Menyertakan
  `IMPORT_COLUMNS` / `REQUIRED_IMPORT_COLUMNS` (tanpa kolom sandi).
- **`App\Services\BulkUserImportService`** (baru) - `preview()` memetakan
  kolom, menormalkan tiap sel, memvalidasi tiap baris, dan detecting NIS
  kembar di dalam berkas yang sama. `import()` menyimpan baris terpilih
  dalam SATU transaksi dan menolak nomor baris yang tidak dikenal atau
  baris yang masih punya `errors`.
- **`App\Http\Requests\User\{ImportUserParseRequest,ImportUserStoreRequest}`**
  (baru) - bentuk berkas saja di yang pertama; yang kedua sengaja tidak
  punya field data baris.
- **`App\Http\Controllers\UserImportController`** (baru, tipis) -
  `create`/`parse`/`preview`/`store`/`template`. Pratinjau disimpan di
  session bersama `user_id` pemanggil, dan dibuang setelah dipakai
  (menekan Simpan dua kali tidak menggandakan data).
- **`App\Providers\AppServiceProvider`** - `BulkUserParser` diikat ke
  `CsvUserParser`; ekstensi & batas yang dipakai Form Request diambil dari
  parser yang sama.
- **`StoreUserRequest` / `UpdateUserRequest`** - refactor kompatibel:
  aturan & pesan diambil dari `UserProfileRules` (`password` dibuang di
  yang kedua). 19 test `UserManagementTest` tetap hijau tanpa perubahan.
- **`routes/web.php`** - 5 rute `users.import.*`, semuanya
  `web, auth, role:admin`, tempelan SEBELUM `{user}/...` agar tidak
  tertangkap rute berparameter.

### Frontend (mengikuti DESIGN_SYSTEM.md)

- `resources/views/users/import.blade.php` (baru) - drop-zone yang menandai
  area ditolak saat `@error('file')` (markup disalin dari
  `questions/import.blade.php`; komponen baru untuk satu halaman belum
  layak jadi abstraksi), panduan kolom wajib/opsional, contoh isi berkas,
  unduh template, dan 4 peringatan yang paling sering terjadi di lapangan.
- `resources/views/users/import-preview.blade.php` (baru) - 3 `x-stat`,
  tabel baris (nomor baris ASLI, status, kolom data), checkbox HANYA pada
  baris valid, `x-alert` untuk kolom tak dikenal / baris kosong dilewati /
  "semua baris valid", dan satu kata sandi awal.
- `resources/js/users/import.js` (baru) - "pilih semua" + hitungan
  "N dari M baris akan disimpan", termasuk status `indeterminate`.
- `resources/views/partials/sidebar.blade.php` - entri "Impor Massal" di
  blok `@role('admin')`; active state narrowed (bukan `users.*`) supaya
  entri Kelola Pengguna tidak ikut menyala di halaman pratinjau.
- `vite.config.js` - entri `resources/js/users/import.js` (tanpa ini, view
  500 dengan `ViteException: Unable to locate file in Vite manifest`).
- Nol komponen baru; seluruhnya `x-stat`/`x-card`/`x-badge`/`x-button`/
  `x-alert`/`x-label` yang sudah ada.

### Verifikasi

`php artisan test` **466 hijau / 1798 assertion** (naik dari 436) - 30 test
`UserBulkImportTest` baru. `pint --test` **153 file bersih**.
`php artisan view:cache` bersih. `npm run build` sukses. 5 rute
`users.import.*` terverifikasi lewat `route:list`.

Yang dibuktikan test, bukan diasumsikan: unggah tidak menyimpan apa pun;
isi baris yang disuntik klien terabaikan; nomor baris di luar pratinjau
ditolak TANPA menyimpan sebagian; baris bermasalah tetap ditolak walau
formulir direkayasa; NIS kembar dalam satu berkas ditandai; `role` salah
menolak sebagai "tidak dikenali" (bukan "wajib dipilih"); kata sandi awal
ter-hash SATU kali dan bisa dipakai `Hash::check`; BOM + titik koma
terbaca; baris kosong tidak jadi baris data; sandi template ber-BOM.

### Berkas

`app/Contracts/BulkUserParser.php` (baru) -
`app/Services/CsvUserParser.php` (baru) -
`app/Services/BulkUserImportService.php` (baru) -
`app/Support/UserProfileRules.php` (baru) -
`app/Http/Controllers/UserImportController.php` (baru) -
`app/Http/Requests/User/ImportUserParseRequest.php` (baru) -
`app/Http/Requests/User/ImportUserStoreRequest.php` (baru) -
`app/Http/Requests/User/{StoreUserRequest,UpdateUserRequest}.php` -
`app/Providers/AppServiceProvider.php` - `routes/web.php` -
`resources/views/users/{import,import-preview}.blade.php` (baru) -
`resources/js/users/import.js` (baru) - `vite.config.js` -
`resources/views/partials/sidebar.blade.php` -
`tests/Feature/User/UserBulkImportTest.php` (baru) - `tasklist.md`.

---

## 8.3 Tahap 2 - Impor Massal dari Excel (`.xlsx`) (Sub-tahap, Selesai - 2026-10-06)

> **Pengecualian aturan stack yang dipakai:** `phpoffice/phpspreadsheet`
> ^5.10 -- bukan `maatwebsite/excel`, yang toh hanya membungkus phpspreadsheet
> dan menambah satu lapisan. Aplikasi ini hanya MEMBACA berkas, jadi lapisan
> authoring milik `maatwebsite/excel` tidak ada gunanya. Alasan lengkapnya di
> Catatan Teknis № 59.

### Lima keputusan, tiga di antaranya tidak ada di CSV

1. **Format: `.xlsx` + `.xlsm`. `.xls` lawas ditolak dengan disengaja** dan
   pesannya menyuruh admin menyimpan ulang dari Excel, bukan melempar galat
   pustaka. Mendukung format biner yang sama sekali berbeda hanya menambah
   permukaan bug yang harus dipelihara, bukan menghemat kode.
2. **Dispatch berdasarkan EKSTENSI dari klien, bukan isi berkas:**
   `parse(string $path, ?string $originalExtension = null)`. Path upload di
   server tidak punya ekstensi (`/tmp/php1234`), jadi menebak dari isi sama
   artinya dengan menebak. Ekstensi asal sudah divalidasi aturan `mimes`
   oleh Form Request.
3. **Header dicari dari NAMA KOLOMNYA, bukan dari posisinya.** "Baris pertama
   yang tidak kosong adalah header" adalah tebakan yang SALAH justru di kasus
   paling sering: berkas spreadsheet buatan manusia hampir selalu punya baris
   judul di atas header. Aturannya: baris pertama yang cocok di minimal dua
   nama kolom impor; kalau tidak ada, baris pertama yang tidak kosong dipakai
   sebagai tebakan supaya pesan errornya tetap menunjuk baris yang paling
   mungkin dimaksud.
4. **Nomor baris yang dikembalikan adalah nomor baris SEBENARNYA di
   spreadsheet.** "Baris 7" di pesan berarti baris 7 di layar Excel admin,
   bukan indeks mulai dari 2 seperti di CSV.
5. **Sel dibaca apa adanya (`getValue()`), bukan hasil format.** Pemisah
   ribuan `"24.001"` dan float `24001.0` merusak NIS tanpa bisa ditebak
   admin. Angka float diratakan; notasi ilmiah tidak pernah muncul.

### Yang TIDAK berubah (dan itu memang tujuannya)

- **`ImportUserParseRequest` nol perubahan.** Aturan `mimes` dan pesannya
  membaca `extensions()` dari parser yang terikat, jadi `.xlsx` ikut
  tercakup begitu `MultiFormatBulkUserParser` diikat.
- **`ImportUserStoreRequest` nol perubahan.** Pratinjau tetap menyimpan isi
  baris di server; formulir tetap hanya mengirim nomor baris.
- **`BulkUserImportService` hampir nol perubahan** -- satu baris untuk
  meneruskan ekstensi asli ke parser.
- **Nol komponen UI baru.** Dua halaman tetap memakai `x-stat`/`x-card`/
  `x-badge`/`x-button`/`x-alert` yang sudah ada; yang berubah hanya TEKS
  format (drop-zone tidak lagi menulis "Format CSV", plus tombol template
  kedua).

### Verifikasi

`php artisan test` **500 hijau / 1920 assertion** (naik dari 475) -- 25 test
`UserBulkImportXlsxTest` baru. `pint --test` **159 file bersih**.
`php artisan view:cache` bersih. `npm run build` sukses.

Berkas `.xlsx` pada test SELALU dibuat pakai `phpoffice/phpspreadsheet`, bukan
disimpan sebagai fixture biner di repositori. Fixture yang sekali dibuat lalu
tidak pernah diperbarui membuat test berhenti menguji apa pun begitu versi
pustaka berubah, dan tidak ada yang mengetahuinya sampai impor benar-benar
rusak di lapangan.

Yang dibuktikan test, bukan diasumsikan:

- **Alur ujung-ke-ujung** unggah → pratinjau → pilih baris → simpan,
  termasuk kata sandi awal yang bisa dipakai `Hash::check`.
- **`24001.0` dan `19800101` tidak merusak NIS/NIP** -- nol baris tersimpan
  berbentuk `"...E+..."` atau berakhiran `"0"`.
- **Nomor baris = nomor baris di layar Excel**: `data-import-row="4"` dan
  `"5"` muncul, `"1"`/`"2"`/`"3"` (judul, catatan, header) tidak.
- **Baris judul di atas header DILEWATI** -- ini test yang menangkap bug
  desperation di bawah, yang tidak akan pernah terlihat dari membaca kode.
- **Baris kosong di atas dan di bawah** dilewati tanpa jadi baris ber-error.
- **Kolom tak dikenal = peringatan**, kolom wajib kurang = error yang menyebut
  nama sheet-nya.
- **Dua kegagalan sheet punya dua pesan berbeda**: header tanpa data vs sheet
  benar-benar kosong.
- **Batas keras ditegakkan**: `MAX_ROWS` (tepat di batas diterima, satu baris
  lebih ditolak) dan `MAX_KILOBYTES`.
- **Template `.xlsx` bisa diunduh DAN langsung diimpor ulang** (round-trip),
  termasuk NIS/NIP di dalamnya yang sengaja ditulis sebagai teks.
- **`accept` dan pesan error berasal dari parser yang terikat** -- dibuktikan
  dengan membandingkannya ke `extensions()` parser, bukan ke string literal.

### Dua bug nyata yang ditemukan oleh test ini

1. **Blok `use` di `XlsxUserParser.php` kehilangan awalan `PhpOffice\`.**
   `use Spreadsheet;` dan `use PhpSpreadsheet\IOFactory;` membuat PHP
   resolve keduanya ke namespace sendiri, lalu melempar
   `Error: Class PhpSpreadsheet\IOFactory not found`. Impor `.xlsx` gagal
   TOTAL, tanpa jejak, karena tidak ada satu pun pemanggil yang pernah
   menjalankan parser itu.
   Yang lebih buruk: `catch (Throwable)` di `load()` menyamarkan galat
   koding kita sebagai "simpan ulang dari Excel sebagai .xlsx", jadi admin
   disuruh melakukan sesuatu yang tidak akan pernah memperbaiki masalahnya.
   `catch` sekarang `Exception` saja: `Error` (kode kita salah) naik apa
   adanya ke log, sementara kegagalan pustaka (berkas admin salah) tetap
   jadi pesan yang ramah.
2. **Deteksi header "baris pertama tidak kosong" tidak pernah bekerja** untuk
   kasus yang justru dirancang untuknya. Diperbaiki seperti keputusan 3 di
   atas, dan dibuktikan dengan sabotase balik ke perilaku lama.

### Test yang sengaja TIDAK memakai workbook 2 MB sungguhan

Batas ukuran diuji dengan berkas dummy. Versi pertama membangun workbook `.xlsx`
asli yang digelembungi, dan gagal DUA kali. Pertama: satu sel tidak bisa
menampung 2 MB, jadi isinya dipangkas diam-diam dan berkasnya cuma sekitar
7 KB -- test hijau karena mengukur berkas kecil. Kedua: setelah isinya
disehbar ke 200 sel, suite penuh kehabisan memori karena batas 128 MB sudah
terpakai oleh ratusan test sebelumnya. Test yang bisa mati tergantung urutan
test sebelumnya adalah test yang salah, bukan bukti yang lebih kuat. Yang
benar-benar diuji di sini cuma aturan `max:`, yang melihat `getSize()` dan
tidak melihat isi.

### Berkas

`app/Support/ImportRow.php` (baru) -
`app/Services/XlsxUserParser.php` (baru) -
`app/Services/MultiFormatBulkUserParser.php` (baru) -
`app/Services/BulkUserImportService.php` -
`app/Services/CsvUserParser.php` -
`app/Contracts/BulkUserParser.php` -
`app/Providers/AppServiceProvider.php` -
`app/Http/Controllers/UserImportController.php` -
`app/Http/Requests/User/ImportUserParseRequest.php` -
`routes/web.php` -
`resources/views/users/{import,import-preview}.blade.php` -
`tests/Feature/User/UserBulkImportXlsxTest.php` (baru) -
`composer.json` + `composer.lock` - `README.md` - `tasklist.md`.

---

## 10.7 - Responsivitas Antarmuka (Sub-tahap, Halaman Siswa Selesai - 2026-10-05)

> **Ronde ini sengaja sempit: TIGA halaman siswa** -- dasbor, daftar ujian,
> dan ruang ujian. Itu halaman yang benar-benar dibuka di ponsel, dan ruang
> ujian adalah yang paling tidak boleh gagal (siswa yang tidak bisa menekan
> "Kumpulkan" kehilangan ujiannya). Halaman internal (bank soal, kelola
> ujian, laporan, admin) menyusul di ronde lain.
>
> **Diukur, bukan dibaca.** Aturan § 23 (sidebar jadi drawer, tabel bergulir
> mendatar, timer tetap terlihat, tombol tetap besar untuk ditekan) semuanya
> menyangkut HASIL hitungan CSS -- `scrollWidth`, tinggi tombol, posisi timer
> SETELAH digulir. Membaca kelas Tailwind tidak membuktikan apa pun. Karena
> itu semuanya diukur lewat Dusk di viewport sungguhan.

### Tiga ukuran

| Ukuran  | Nilai      | Alasan                                                                  |
| ------- | ---------- | ----------------------------------------------------------------------- |
| Mobile  | 375 x 812  | batas bawah yang masih masuk akal (iPhone SE/8/12 mini)                 |
| Tablet  | 768 x 1024 | TEPAT di breakpoint `md` Tailwind, jadi aturan `md:` benar-benar teruji |
| Desktop | 1440 x 900 | pembanding: overflow di sini berarti masalahnya bukan responsivitas     |

### Cara mengukur: satu probe, viewport lewat CDP

- **`tests/Browser/Concerns/InteractsWithViewport.php`** (baru) -
  `probe()` adalah SATU-SATUNYA sumber angka; assertion-nya
  `assertNoHorizontalOverflow`, `assertTapTargetHeight`,
  `assertStaysInViewportWhileScrolled`, `assertElementOutsideViewport`,
  `assertElementInsideViewport`. Satu probe berarti dua test tidak mungkin
  melaporkan angka yang berbeda.
- **Viewport lewat `Emulation.setDeviceMetricsOverride`** (CDP), bukan
  `resize()`. `resize()` mentok di lebar minimum jendela OS (489px) dan
  berlaku asinkron sehingga bisa menimpa override. CDP bekerja di tingkat
  Halaman: persis angka yang diminta, bertahan melewati navigasi. Dikirim
  lewat `ChromeDevToolsDriver` (`/goog/cdp/execute`), BUKAN
  `driver->execute()` yang hanya menerima perintah W3C.
- **Gagal keras kalau viewport meleset.** `waitUntil(window.innerWidth ===
N)` -- memakai `innerWidth`, bukan `clientWidth` yang menyusut selebar
  scrollbar (360px untuk viewport 375px). Diam-diam mengukur lebar yang
  salah jauh lebih berbahaya daripada gagal.
- **Elemen yang memang boleh meluber tidak dihitung.** Drawer `-translate-x-full`,
  elemen `position: fixed`, elemen di dalam wrapper `overflow-x: auto/scroll/hidden`,
  dan elemen berukuran nol dikecualikan -- supaya tabel yang sengaja
  bergulir mendatar dan drawer yang sengaja di luar layar tidak jadi alarm
  palsu.

### Bug nyata yang ditemukan dan diperbaiki

1. **Header ruang ujian tidak sticky, timer ikut ter-scroll keluar layar**
   (terukur `top = -138px` di 375px) -- melanggar § 23 "Timer must remain
   visible". `resources/views/components/layouts/exam.blade.php` header
   diubah jadi `sticky top-0 z-20`.
2. **Efek samping:** karena header kini opaque, panel "Daftar Nomor Soal"
   di layar besar akan tersembunyi di baliknya. `resources/views/exam/room.blade.php`
   offset aside `lg:top-6` → `lg:top-28`, dikunci test regresi yang
   membandingkan offset terselesaikan dengan tinggi header.

> **Footer (sebelumnya/berikutnya/Kumpulkan) sengaja TIDAK dibuat sticky.**
> Ronde keamanan ujian berikutnya akan menambah jenis soal & tombol, jadi
> mengunci tombol Kumpulkan di layar sekarang mengubah target ketuk tanpa
> masukan produk. Dicatat sebagai pertimbangan ronde mendatang.

### Verifikasi

`php artisan dusk` **13 test PASS** (2 smoke + 2 flow + 9 responsiv).
`php artisan test` **466 hijau / 1798 assertion**. `pint --test` 155 file
bersih. `npm run build` sukses.

Harness dibuktikan TIDAK hijau-palsu dengan tiga sabotase yang masing-masing
gagal seperti seharusnya: menyuntikkan `<div>` selebar 2000px (probe
menangkapnya), melepas `sticky` dari header (test timer gagal), dan
mengembalikan `lg:top-6` (test aside gagal).

### Berkas

`tests/Browser/Concerns/InteractsWithViewport.php` (baru) -
`tests/Browser/StudentPagesResponsiveTest.php` (baru) -
`resources/views/components/layouts/exam.blade.php` -
`resources/views/exam/room.blade.php` - `tasklist.md`.

---

## 8.6 - Ganti Kata Sandi & Pemulihan Akun (Sub-tahap, TUNTAS - 2026-10-06)

> **Masalahnya bukan fitur yang gagal, melainkan fitur yang tidak pernah
> dibuat.** 8.3 membuat ratusan akun berbagi satu kata sandi; 8.4 hanya
> menyediakan ganti sandi dari sisi admin. Hasilnya: siswa tidak punya satu
> pun cara mengganti sandinya sendiri, dan "lupa kata sandi" berakhir di
> "hubungi admin" tanpa halaman mana pun yang menjelaskan itu. NIS/NIP
> tercetak di kartu dan dibagikan di kelas, jadi sandi bersama itu bukan
> rahasia.
>
> Seluruh keputusan teknis ada di **Catatan Teknis № 60**. Yang dicatat di
> sini adalah alur dan berkasnya.

### Tiga alur pengguna

| #   | Situasi                                  | Yang terjadi                                                                                                                          |
| --- | ---------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Admin membuat / mereset / mengimpor akun | `users.must_change_password = true`                                                                                                   |
| 2   | Pemilik akun masuk (atau sudah masuk)    | Login → langsung ke `/account/password`; setiap halaman lain → redirect ke form (HTML) atau **403** (JSON)                            |
| 3   | Sandi diganti dengan benar               | Flag turun ke `false`, `logoutOtherDevices` + `session()->regenerate()`, pengguna diantar ke beranda perannya, seluruh sistem terbuka |

Halaman **Lupa Kata Sandi?** (`/forgot-password`) sengaja tanpa form apa
pun: kolom `email` nullable (template impor tidak memintanya) dan
`MAIL_MAILER=log`, sehingga form email hanya akan menipu pengguna; form
"NIS/NIP + email" yang membalas beda untuk akun yang ada/tidak ada adalah
account enumeration. Yang ada murni penjelasan jalur resmi: wali kelas →
admin mengeset sandi sementara lewat Kelola Pengguna → pemilik masuk dan
dipaksa mengganti.

### Keputusan yang dikunci

- **Entri sidebar grup AKUN** (ikon `lock`, "Ganti Kata Sandi") untuk
  **semua** peran, plus identitas pengguna di topbar menjadi tautan.
  Dua pintu, tidak saling bergantung (topbar hilang di bawah `sm`,
  sidebar hilang saat drawer tertutup).
- **Sidebar terkunci** hanya menampilkan grup AKUN + Log Out, karena
  seluruh menu lain sudah pasti ditolak middleware.
- **`min:6` dipertahankan** lewat `UserProfileRules::MIN_PASSWORD_LENGTH`
  (satu sumber), dan hint di tiga form kini membaca konstanta itu --
  bukan angka 6 yang ditulis ulang.
- **Tidak ada angka pelanggaran, tidak ada elemen distraksi** di halaman
  ganti sandi: kartu biasa, tiga field, tombol biasa (§ 5, § 16).
- **Flash `warning`** ditambahkan ke `app.js` + kedua layout; tanpa ini
  banner "wajib ganti sandi" tampil sebagai pesan info biru.

### Berkas

**Baru:**
`database/migrations/2026_10_06_000001_add_must_change_password_to_users_table.php` -
`app/Http/Middleware/EnsurePasswordChanged.php` -
`app/Http/Controllers/Auth/PasswordController.php` -
`app/Http/Controllers/Auth/ForgotPasswordController.php` -
`app/Http/Requests/Auth/ChangePasswordRequest.php` -
`resources/views/account/password.blade.php` -
`resources/views/auth/forgot-password.blade.php` -
`resources/views/components/password-toggle.blade.php` -
`tests/Feature/Auth/ChangePasswordTest.php` -
`tests/Feature/Auth/ForgotPasswordTest.php`.

**Diubah:**
`app/Models/User.php` - `app/Services/UserManagementService.php` -
`app/Support/UserProfileRules.php` - `app/Providers/AppServiceProvider.php`
(rate limiter `account-password`) - `bootstrap/app.php` (alias middleware) -
`routes/web.php` - `app/Http/Controllers/Auth/LoginController.php` -
`app/Http/Controllers/UserImportController.php` (pesan sukses impor) -
`database/factories/UserFactory.php` (state + nilai bawaan) -
`resources/views/partials/{sidebar,topbar}.blade.php` -
`resources/views/auth/login.blade.php` -
`resources/views/users/{password,form,index,import-preview}.blade.php` -
`resources/js/app.js` - `resources/views/components/layouts/{app,guest}.blade.php`

- `prd.md` (satu bullet § 2H) -
  `tests/Feature/User/{UserManagementTest,UserBulkImportTest}.php` -
  `tests/Feature/Exam/ExamEntryTest.php` (daftar entri sidebar) -
  `tasklist.md`.

### Verifikasi

`php artisan migrate` (MySQL) 1 migrasi baru. `php artisan test`
**517 hijau / 1988 assertion** -- 17 test baru: `ChangePasswordTest` (11),
`ForgotPasswordTest` (5), `UserBulkImportTest` (1), ditambah asersi flag di
`UserManagementTest` (2 test yang ada). `vendor/bin/pint --test` 166 file
bersih. `npm run build` sukses.

---

## Dasbor Guru - Ujian Terakhir & Ujian Mendatang (Selesai - 2026-10-22)

Kartu **Mulai Menulis** dan **Akun Anda** di dasbor guru diganti dengan
informasi ujian yang lebih berguna (DESIGN_SYSTEM.md § 7: dasbor guru
memuat *"Upcoming/recent exam information"*). Pintasan Tambah Soal / Buat
Ujian dihapus dari kartu, tetapi akses fitur tetap ada di sidebar (Bank
Soal & Kelola Ujian). Informasi akun tetap tersedia di topbar dan halaman
akun.

### Keputusan yang dikunci

- **Cakupan data = ujian milik guru sendiri** (`created_by`), sama dengan
  `ExamController::index()` dan alert "Cakupan akses". Ujian guru lain
  tidak muncul.
- **5 item per kartu.** "Ujian Terakhir" = `end_time < now()` urut
  `end_time` terbaru; "Ujian Mendatang" = `start_time > now()` urut
  `start_time` terdekat. Keduanya memakai jadwal, bukan kolom `status`.
- **Ujian yang sedang berlangsung tidak masuk dua kartu itu** — ia bukan
  "terakhir" maupun "mendatang".
- **Isi baris**: Ujian Terakhir = judul, mapel, kelas, tanggal/jam selesai,
  badge "Selesai". Ujian Mendatang = nama mapel, judul, kelas, tanggal/jam
  mulai, badge "Terjadwal".
- **Eager loading** `subject:id,name` + `classTags` mencegah N+1; tanpa itu
  5 baris = 10 query ekstra.
- **Pola visual** mengikuti daftar `exam/index.blade.php` (kartu
  `padded=false`, header `border-b`, `ul.divide-y`, `x-badge`,
  `x-class-tags`). Tidak ada komponen atau warna baru.
- **Tautan "Lihat semua"** memakai filter status yang sudah ada
  (`?status=finished` / `?status=scheduled`).

### Berkas

**Baru:**
`tests/Feature/Dashboard/GuruDashboardTest.php`.

**Diubah:**
`app/Http/Controllers/DashboardController.php` -
`resources/views/dashboard/guru.blade.php` - `tasklist.md`.

### Verifikasi

`php artisan test` **529 hijau / 2071 assertion**, termasuk 2 test baru
(`GuruDashboardTest`: isi kartu, ujian guru lain & ujian berlangsung tidak
tampil). `vendor/bin/pint --test` bersih. `php artisan view:cache` sukses.
Tidak ada perubahan database, route, policy, atau logika ujian.

---

## Blokir Senyap - Menyorot Teks Tidak Lagi Dicatat (Selesai - 2026-10-22)

`selectstart` terpicu juga saat siswa sekadar mengklik teks untuk
menempatkan kursor, bukan hanya saat menyeret seleksi. Selama ini kejadian
itu memunculkan toast "Menyorot teks dinonaktifkan" dan menulis baris
`selection_blocked` ke tabel `violations`, sehingga laporan pengawas
dipenuhi false positive. Pencegahan seleksi sendiri sudah berlapis:
`preventDefault()` di `guard.js` + `user-select: none` di `app.css`.

### Keputusan yang dikunci

- **Seleksi tetap diblokir, pencatatan dihentikan.** `selectstart` kini
  bertanda `silent: true`: `preventDefault()` tetap jalan, tetapi tidak ada
  toast dan tidak ada `throttle.record()`.
- **Percobaan menyalin tetap dicatat.** `copy`, `cut`, `paste`, dan klik
  kanan tidak berubah -- itu sinyal eksfiltrasi yang sebenarnya.
- **`ViolationType::SelectionBlocked` dipertahankan sebagai LEGACY.**
  Ada 19 baris historis di database; `Violation::violation_type` di-cast ke
  enum, jadi menghapus case tanpa migrasi akan membuat halaman laporan
  melempar `ValueError`. Filter laporan tetap bisa dipakai untuk riwayat.
- **Tidak ada perubahan CSS/skema/route.** `user-select: none` dan
  pengecualian `textarea` tetap persis seperti sebelumnya.

### Berkas

**Diubah:**
`resources/js/exam/guard.js` (flag `silent` + handler),
`app/Enums/ViolationType.php` (docblock legacy), `tasklist.md`.

### Verifikasi

`npm test` **28 lulus**, `npm run build` sukses, `php artisan test`
**529 hijau / 2071 assertion**, `vendor/bin/pint --test` bersih. Alur
`selectstart`: `preventDefault()` tetap dijalankan, lalu cabang `silent`
melewati toast dan `throttle.record()`; 19 baris historis tetap dirender
oleh case legacy.

---

## Sidebar & Topbar Persisten Saat Konten Digulir (Selesai - 2026-10-23)

Sidebar navy dan topbar ikut ter-scroll keluar layar saat halaman panjang
dibuka (mis. `users/index`, `reports/violations`). Permintaan: keduanya
tetap terlihat selama konten digulir, juga di ponsel.

### Keputusan yang dikunci

- **`position: sticky`, bukan shell `h-screen overflow-hidden`.** Body
  tetap menjadi scroll container, jadi body-lock yang sudah ada
  (`modal.js` dan `sidebar.js` memakai `body.overflow-hidden`) tetap
  menghentikan scroll latar. Memindahkan scroll ke `<main>` akan membuat
  lock itu tidak lagi berfungsi.
- **Sidebar `lg:sticky lg:top-0 lg:h-screen`** (menggantikan `lg:static`).
  `h-screen` mengunci tinggi panel setinggi viewport; `top-0` menahannya
  selama body digulir. Mobile TIDAK berubah: tetap drawer `fixed
  inset-y-0 z-50 -translate-x-full`.
- **`<aside>` kini `flex` (bukan hanya `flex-col`).** Sebelumnya `flex-1`
  di `<nav>` tidak pernah berlaku karena tidak ada `display: flex`;
  sekarang `<nav class="flex-1 overflow-y-auto">` benar-benar menjadi
  area gulir internal, sehingga di layar pendek menu tetap bisa diakses
  dan blok identitas/Log Out tidak terdorong keluar layar.
- **Topbar `sticky top-0 z-30 shrink-0`, berlaku di semua breakpoint.**
  `z-30` di atas konten tetapi di bawah overlay drawer (`z-40`), modal
  (`z-40`), sidebar & toast (`z-50`) -- drawer ponsel tetap menutupi
  navbar. `bg-neutral` sudah solid di mode terang/gelap, jadi konten
  tidak tembus. `shrink-0` menjaga tinggi `h-16` tetap utuh walau kolom
  kanan menjadi flex column.
- **Tidak ada perubahan skema, route, controller, atau logika ujian.**
  Aturan `@media print` yang menyembunyikan `#app-sidebar`/`#app-topbar`
  tetap berlaku apa adanya.
- **Perilaku didokumentasikan** di `DESIGN_SYSTEM.md` § 4 ("Persistent
  chrome") sebagai aturan layout, bukan gaya visual baru.

### Berkas

**Diubah:**
`resources/views/partials/sidebar.blade.php` (kelas sticky + `flex`),
`resources/views/partials/topbar.blade.php` (kelas sticky `z-30`),
`resources/views/components/layouts/app.blade.php` (docblock scroll
container), `DESIGN_SYSTEM.md` (§ 4 Persistent chrome), `tasklist.md`.

### Verifikasi

`npm run build` sukses -- CSS hasil build memuat `.sticky`, `.top-0`,
`.z-30`, `.shrink-0`, `.lg\:sticky`, `.lg\:h-screen`, `.lg\:top-0`.
`php artisan view:cache` sukses dan `php artisan test`
**529 hijau / 2071 assertion**. `vendor/bin/pint --test` masih melaporkan
`app/Models/Exam.php` (berkas PHP yang TIDAK disentuh pada tugas ini;
kegagalan sudah ada sebelum perubahan), sementara seluruh berkas lain
bersih.

---

## Kartu "Rata-rata Nilai" Dasbor Guru Dihapus (Selesai - 2026-10-23)

Dasbor guru menampilkan tiga kartu statistik, dan yang ketiga berbunyi
"Rata-rata Nilai" dengan angka "—" serta hint "Tersedia pada Fase 3
(PRD)". Itu placeholder yang tidak pernah menjadi data nyata: controller
hanya mengirim `questionCount` dan `examCount`, tidak ada perhitungan
rata-rata untuk guru sama sekali. Fase 3 sendiri sudah selesai, jadi
janji "tersedia pada Fase 3" berubah menjadi informasi yang menyesatkan.

### Keputusan yang dikunci

- **Kartu dihapus, bukan diisi angka.** Angka rata-rata yang sebenarnya
  sudah punya rumah: halaman Rekap Nilai (`/reports`), lengkap dengan
  filter kelas/ujian. Menghitung rata-rata baru di dasbor berarti
  menduplikasi metrik yang sudah ada.
- **Grid `sm:grid-cols-3` -> `sm:grid-cols-2`.** Dua kartu tersisa
  ("Soal Milik Saya", "Total Ujian") mengisi baris penuh, pola yang sama
  dengan baris kartu di dasbor siswa. Tidak ada slot kosong yang
  menyiratkan "kartu ketiga hilang".
- **Tidak ada perubahan backend.** `DashboardController::index()` tidak
  menyentuh rata-rata; tidak ada query, route, atau skema yang dibuang.
  Dasbor siswa (`averageScore`, `averageHidden`) dan detail rekap tidak
  berubah -- rata-rata di sana memang data nyata dengan aturan visibilitas
  `exams.show_score`.
- **Test regresi ditambahkan** supaya placeholder itu tidak muncul lagi.
- **DESIGN_SYSTEM.md tidak diubah.** § 7 hanya mewajibkan adanya kartu
  statistik; tidak menetapkan jumlah atau isinya.

### Berkas

**Diubah:**
`resources/views/dashboard/guru.blade.php` (hapus `<x-stat>` ketiga +
grid dua kolom + komentar alasan), `tests/Feature/Dashboard/GuruDashboardTest.php`
(test `test_kartu_placeholder_rata_rata_nilai_tidak_ditampilkan`),
`tasklist.md`.

### Verifikasi

`php artisan test --filter=GuruDashboardTest` **3 hijau / 19 assertion**
(termasuk test regresi baru), lalu `php artisan test`
**530 hijau / 2076 assertion**. `php artisan view:cache` sukses,
`npm run build` sukses, `vendor/bin/pint --test
tests/Feature/Dashboard/GuruDashboardTest.php` bersih.

Catatan build: CSS hasil build turun dari 82,37 kB menjadi 65,78 kB
setelah `view:cache` lalu `npm run build`. Penyebabnya bukan perubahan
tugas ini: `resources/css/app.css` ikut memindai
`storage/framework/views/*.php`, dan sebelum cache diperbarui berkas
tampilan lama (era UI pra-DESIGN_SYSTEM) masih ikut terbaca sehingga
banyak kelas mati masuk ke hasil build. Tidak ada kelas yang dipakai
sekarang yang hilang -- `.sticky`, `.z-30`, `.lg\:sticky`,
`.lg\:h-screen`, dan `.sm\:grid-cols-2` sudah dicek ada di CSS baru.
