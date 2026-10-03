# Tasklist — Ujian Digital Aman (CBT)

> Sumber kebenaran fitur: `prd.md` · Referensi UI/UX: `DESIGN_SYSTEM.md` · Aturan agent: `AGENTS.md`
> (`design.md` lama diarsipkan sebagai `design.legacy.md` — lihat Catatan Teknis № 27)
>
> **Progress: 50 dari 55 item selesai (91%)** — Fase 0 tuntas, dan Fase 1 (PRD)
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
> Fase 2 tuntas. **Fase 3 berjalan: 3A Auto-grading (4.4) dan 3B Rekap Nilai
> + Ekspor (8.1) selesai** — nilai dihitung otomatis SEKALI saat sesi menjadi
> final; tombol Kumpulkan, waktu habis, dan client-diam sama-sama lewat satu
> titik (`submit()` → `grade()`), bobot memakai pivot `exam_questions.points`,
> uraian menunggu penilaian manual. Rekap per ujian (rata-rata/tertinggi/
> terendah/peserta, benar-salah-kosong, nilai, status KKM), ekspor CSV, dan
> halaman detail jawaban per siswa sudah hidup di `/reports`. Tinggal 3C
> (laporan pelanggaran), 3D (E2E), lalu Fase 4 (Ops).

## Dua Sumbu Penomoran (baca sebelum kerja)

Ada **dua penomoran berbeda** di proyek ini dan keduanya dipakai berdampingan. Jangan dicampur.

| Sumbu | Sumber | Dipakai untuk |
|---|---|---|
| **Kategori 1–10** | `task-instruction.md` § "Struktur Task Checklist" | *Urutan implementasi* per lapisan teknis (setup → DB → model → backend → security → frontend → JS → fitur → otomasi → polish). |
| **Fase 0–4** | `prd.md` § 2 "Fase Pengembangan & Fitur MVP" | *Bundel produk* yang didemokan ke stakeholder. |

### Pemetaan Fase → Kategori

| Label | Judul | Bundel PRD | Nomor item di tasklist ini | Status |
|---|---|---|---|---|
| **Fase 0** | Fondasi Teknis | — *(tidak ada di PRD)* | 1.1–1.5 · 2.1–2.8 · 3.1–3.4 · 4.5 · 5.1–5.3 · 6.1–6.6 · 7.1–7.3 · 9.3 · 10.1–10.5 | ✅ Selesai (36 item) |
| **Fase 1** | Pelaksanaan & Pengawasan Ujian | § 2 **A** Ruang Ujian · **B** Anti-Cheat | 4.3 · 5.4–5.6 · 7.4–7.7 · 9.1 | 🟢 Tuntas (5.6 = 1B3a + 1B3b selesai 2026-10-03) |
| **Fase 2** | Manajemen Soal & Ujian | § 2 **C** Import Word · **D** Bank Soal · **E** Kelola Ujian | 4.1 · 4.2 · 6.7 · 9.2 | ✅ Selesai (4 item) |
| **Fase 3** | Penilaian & Pelaporan | § 2 **F** Hasil & Rekap Nilai · **G** Laporan Pelanggaran | 4.4 · 8.1 · 8.2 · 10.6 | 🟡 Sebagian (3C penilaian manual uraian + 8.1 ekspor selesai — sisa 8.2 laporan pelanggaran, 10.6 E2E) |
| **Fase 4** | Administrasi Sistem | § 2 **H** Akun & Hak Akses | 8.3 · 10.7 | ⬜ Belum (2 item) |

> Item Fase 0 sengaja **tidak diberi tag satu per satu** — semuanya sudah `[x] ✅`.
> Tabel pemetaan di atas adalah sumber kebenaran tunggal; jangan diduplikasi di tiap baris.
>
> **Fase 1 dipecah menjadi enam sub-tahap** (lihat "Pembagian Fase 1" di bawah):
> 1A = kontrak backend (selesai), 1B1 = masuk token + halaman ruang ujian
> (selesai), 1B2 = auto-save + heartbeat + tombol Kumpulkan (selesai),
> 1B3a = blokir ringan berbobot 0, 1B3b = deteksi berat berbobot 1, 1C =
> enforcement client diam.

### Kenapa ada Fase 0 yang tidak ada di PRD

PRD § 2 adalah *roadmap produk*, bukan urutan implementasi — kalau dibaca mentah ada ketergantungan melingkar:

- **PRD Fase 1** (Ruang Ujian) butuh tabel `exams`, `questions`, `exam_sessions`, `student_answers` — yang secara nominal termasuk **PRD Fase 2** (Manajemen Soal & Ujian).
- **PRD Fase 4** memuat Autentikasi & RBAC — tapi tanpa itu tidak ada yang bisa login sama sekali.

Maka satu lapisan fondasi teknis harus dibangun lebih dulu. Diberi label **Fase 0** supaya jelas itu *prasyarat teknis*, bukan deliverable produk dan bukan fase PRD. Lihat Catatan Teknis № 9.

## Ringkasan Status

| Fase | Isi | Status |
|---|---|---|
| **0** | Project Setup, Database, Models, Auth + RBAC, Layout, Test | ✅ Selesai |
| **1 (PRD)** | Ruang Ujian Siswa & Anti-Cheat | 🟢 Fase 1 tuntas (1A · 1B1 · 1B2 · 1B3a · 1B3b · 1C) |
| **2 (PRD)** | Bank Soal, Kelola Ujian, Import Word | ✅ Selesai (2A Bank Soal + 2B Kelola Ujian + 2C Import Word) |
| **3 (PRD)** | Auto-Grading, Rekap Nilai, Laporan Pelanggaran | 🟡 3A auto-grading + 3B rekap/ekspor + 3C penilaian manual uraian + 3E visibilitas nilai selesai — tinggal 8.2 laporan pelanggaran, 8.3 impor massal, 10.6 E2E, 10.7 responsif |
| **4 (PRD)** | Manajemen Pengguna, Impor Masal, Polish | ⬜ Belum |

## Konvensi

- `[x] ✅` selesai · `[ ]` belum · `[~]` sedang dikerjakan
- Setiap task selesai dicatat file yang dibuat/diubah di bawahnya
- Tag fase memakai format `*Fase N (PRD)*`; `*Fase 0*` berarti prasyarat teknis di luar PRD

## Pembagian Fase 1 (PRD) menjadi enam sub-tahap

Fase 1 punya 9 item dengan empat sifat yang sangat berbeda: kontrak server yang
*dapat dibuktikan lewat test*, halaman yang *dapat dibuktikan lewat HTTP nyata*,
perilaku browser yang *tidak bisa dibuktikan*, dan politiknya *keputusan
produk yang tidak boleh dibiarkan tergerus oleh implementasi*. Mencampur
semuanya dalam satu putaran membuat verifikasi jadi setengah-setengah.

| Sub-tahap | Isi | Item | Status |
|---|---|---|---|
| **1A** | Kontrak backend: sesi, auto-save, log pelanggaran, gerbang middleware, rate limit | 4.3 · 5.4 · 5.5 · 9.1 | ✅ Selesai |
| **1B1** | Masuk token + halaman ruang ujian: daftar ujian, verifikasi token, render soal, grid navigasi, timer, ukuran teks | 5.4 · 7.4 · 7.7 | ✅ Selesai |
| **1B2** | Auto-save + heartbeat + Kumpulkan: simpan jawaban, sinkronkan ulang timer, penanganan 401/403/409/419/422/429 | pelunasan 7.4 · 7.7 | ✅ Selesai |
| **1B3a** | Blokir ringan berbobot 0: klik kanan / copy / paste / selectstart | 5.6 · 7.5 · 7.6 | ✅ Selesai |
| **1B3b** | Deteksi berat berbobot 1: Page Visibility · fullscreen · blur · DevTools | 5.6 · 7.5 | ✅ Selesai |
| **1C** | Enforcement: auto-submit saat client diam & polish | pelunasan 9.1 | ✅ Selesai |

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

| Rute | Nama | Middleware | Isi |
|---|---|---|---|
| `GET` | `/student/exams` | `auth` · `role:siswa` | Kartu masuk token + daftar ujian terbuka (**informatif, tanpa tombol Mulai**) + riwayat sesi siswa |
| `POST` | `/student/exams/start` | `auth` · `role:siswa` · `throttle:10,1` | Verifikasi token → `ExamSessionService::start()` → redirect ke ruang ujian |
| `GET` | `/exam/session/{session}` | `auth` · `role:siswa` · **`exam.active`** | Halaman ruang ujian |

Tiga keputusan yang tidak perlu diulang di 1B2/1B3:

1. **Daftar ujian tidak punya tombol "Mulai".** Kalau ada, token berhenti jadi
   syarat akses dan PRD § 2E kehilangan makna. Diuji dengan assert string.
2. **`exam.active` menjawab dengan dua bentuk.** `api/*` → JSON dengan kode status
   yang sudah ada; HTML → `redirect` ke `student.exams` + flash (dirender jadi
   toast). Satu gerbang untuk dua jenis request, supaya tidak ada halaman ruang
   ujian yang bisa dibuka untuk sesi milik orang lain / sudah final / lewat waktu.
3. **Kunci jawaban tidak pernah dirender.** Opsi di-*expand* di server lewat
   `StudentAnswer::displayOptions()`; `correct_answer`, `is_correct`, `score`,
   `option_map`, `ip_address`, dan `user_agent` tidak ikut ke HTML. Diuji dengan
   sentinel pada `questions.category` supaya view yang bocor sampai menyertakan
   seluruh atribut model langsung ketahuan.

### Atribut DOM ruang ujian (kontrak 1B1 + 1B2)

`resources/js/exam/room.js` (entry Vite terpisah, tidak ikut terunduh oleh
dashboard Admin/Guru) memakai atribut-atribut berikut. Kolom terakhir
menandai atribut mana yang ditambahkan 1B2.

| Atribut | Arti | Ditambahkan |
|---|---|---|
| `data-exam-room` + `data-question-total` | Akar ruang ujian | 1B1 |
| `data-question-block` + `data-position` | Satu blok soal; semua soal ter-render, satu yang tampil | 1B1 |
| `data-question-id` | ID soal (dikirim apa adanya ke endpoint auto-save) | 1B1 |
| `data-answered` / `data-doubtful` | Status soal untuk warna grid | 1B1 |
| `data-option` + `data-label` | Satu label pilihan | 1B1 |
| `data-essay` | Textarea soal uraian | 1B1 |
| `data-doubtful` | Checkbox ragu-ragu | 1B1 |
| `data-exam-nav` + `data-position` | Tombol grid nomor soal | 1B1 |
| `data-exam-prev` / `data-exam-next` / `data-exam-counter` | Navigasi antar soal | 1B1 |
| `data-timer` + `data-remaining` | Timer; nilai awal dari `remainingSeconds()` server | 1B1 |
| `data-text-size="0.9 \| 1 \| 1.15"` | Kontrol ukuran teks, disimpan di localStorage `exam:text-scale` | 1B1 |
| `data-progress-answered` / `data-progress-total` / `data-progress-doubtful-count` | Badge "Terjawab" ditulis ulang `autosave.js` setelah konfirmasi server | **1B2** |
| `data-exam-nav-saving` | Diredupkan (`opacity-50`) selagi request berjalan | **1B2** |
| `data-exam-submit` | Tombol Kumpulkan; menyalakan modal, bukan langsung POST | **1B2** |
| `data-modal-open="#exam-submit"` | Pemicu modal konfirmasi pengumpulan | **1B2** |
| `data-modal-close` / `data-modal-dismiss` | Tombol Batal dan area di luar panel | **1B2** |
| `data-exam-submit-confirm` | Persetujuan di dalam modal → `POST .../submit` | **1B2** |

> `data-exam-nav-saving` sengaja hanya **melemahkan** tombol grid, tidak
> menggubah warnanya. Warna grid HANYA berubah setelah server mengonfirmasi, jadi
> tidak ada jalur revert yang bisa salah — lihat Catatan Teknis № 21.

### Blok `#exam-config` (kontrak Blade ⇄ JS, baru di 1B2)

Satu `<script type="application/json" id="exam-config">` berisi seluruh
konfigurasi runtime. Alasannya: angka operasional (interval heartbeat, debounce
uraian, jumlah retry) harus bisa diubah **tanpa menyentuh berkas JS**, dan path
endpoint harus punya tepat satu definisi (`routes/web.php`).

| Kunci | Isi | Dipakai oleh |
|---|---|---|
| `session_id` | ID sesi | diagnostik |
| `endpoints.answer` · `.heartbeat` · `.submit` | `route()` dari server | `autosave.js` · `heartbeat.js` · `room.js` |
| `heartbeat_interval_ms` | 20000 | `heartbeat.js` |
| `essay_debounce_ms` | 500 | `autosave.js` |
| `max_retries` | 3 | `bridge.js` |
| `drift_threshold_seconds` | 3 | `timer.js` |
| `total` · `remaining_seconds` | Jumlah soal · sisa waktu server | grid · `timer.js` |
| `exams_url` · `login_url` | Tujuan redirect saat sesi selesai / login habis | `bridge.js` |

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
> Group `api` juga tidak punya session auth, sedangkan ruang ujian sangat *stateful*.
> Route berawalan `api/` tetap dibalas JSON karena `shouldRenderJsonWhen()` sudah
> mengecek `$request->is('api/*')`.

| Method | Path | Middleware | Balasan |
|---|---|---|---|
| `GET` | `/api/exam/session/{session}/heartbeat` | `role:siswa` · `exam.active` · `throttle:exam-poll` | state sesi + sisa waktu server |
| `POST` | `/api/exam/session/{session}/answer` | `role:siswa` · `exam.active` · `throttle:exam-autosave` | `Saved` + state |
| `POST` | `/api/exam/session/{session}/violation` | `role:siswa` · `exam.active` · `throttle:exam-poll` | `Pelanggaran tercatat` + state |
| `POST` | `/api/exam/session/{session}/submit` | `role:siswa` · `exam.active` · `throttle:exam-autosave` | `Ujian dikumpulkan` + state |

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

| Kode | Arti | Sikap UI |
|---|---|---|
| `401` | belum login / sesi habis | arahkan ke `/login` |
| `403` | bukan miliknya **atau** waktu habis | `403` dengan pesan "waktu habis" = tutup ruang ujian, pindah ke layar selesai |
| `404` | id sesi tidak ada | muat ulang dashboard siswa |
| `409` | sesi sudah final (submit/auto-submit) | kunci seluruh kontrol soal |
| `419` | token CSRF hilang/kedaluwarsa | **reload halaman** — jangan retry buta |
| `422` | label jawaban / `question_id` tidak sah | tampilkan toast, jangan diubah diam-diam |
| `429` | kena rate limit | hormati `Retry-After`, jeda auto-save |

### Yang sudah diputuskan dan tidak perlu diputuskan lagi di 1B

- Bentuk path mengikuti `skills/ajax_autosave.md` § 2 (`{session}/answer`), **bukan**
  contoh `/api/exam/answer` di `skills/exam_engine.md`.
- `random_questions` hanya boolean, tidak ada kolom jumlah soal → hanya mengacak
  **urutan**, bukan mengambil sebagian soal.
- `option_map` disimpan **per siswa** di `student_answers`, sudah di-*fix* saat sesi
  dibuat. Auto-grading selalu membandingkan label asli, jadi pengacakan tidak
  merusak kunci jawaban.
- Auto-grading **tidak** dijalankan di `submit` — endpoint itu hanya menutup sesi
  (auto-grading = Fase 3).
- Client-side anti-cheat (F12 / fullscreen / Page Visibility) dianggap *bypassable*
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

- [x] ✅ 4.1 Controller Bank Soal (CRUD) — *Fase 2 (PRD)* `[Selesai 2A]`
  > Sub-tahap **2A** — lihat bagian `## 2A — Bank Soal (Sub-tahap, Selesai)`.
  > CRUD + filter + editor rich-text vanilla + unggah gambar + soft delete;
  > sanitizer HTML bersama (`App\Support\HtmlSanitizer`) siap untuk 9.2.
- [x] ✅ 4.2 Controller Kelola Ujian (CRUD + token) — *Fase 2 (PRD)* `[Selesai 2B]`
  > Sub-tahap **2B** — lihat bagian `## 2B — Kelola Ujian (Sub-tahap, Selesai)`.
- [x] ✅ 4.3 Endpoint auto-save jawaban (AJAX) — *Fase 1 (PRD)* `[Sedang]`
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
- [x] ✅ 4.4 Endpoint kalkulasi nilai otomatis — *Fase 3 (PRD)* `[Selesai 3A]`
  > Sub-tahap **3A** — lihat bagian `## 3A — Auto-Grading & Nilai Sesi (Sub-tahap, Selesai)`.
- [x] ✅ 4.5 Logika inti ExamSession & token `[Sedang]`
  > `ExamSession::remainingSeconds()` / `isExpired()` / `acceptsAutoSave()` / `remainingViolationAllowance()`
  > `Exam::generateUniqueToken()` (alfabet tanpa karakter ambigu 0/O, 1/I)
  > **Fase 1A menambah:** `markHeartbeat()` / `silentSeconds()` / `isClientAlive()`
  > + konstanta `HEARTBEAT_GRACE_SECONDS` (awal 60; **1C menaikkannya ke 90** =
  > 4,5× interval heartbeat 20 dtk, lihat Catatan Teknis № 30).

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
  > ⚠️ `exam-poll` dipakai **bersama** oleh heartbeat *dan* violation. Batas
  > 30/menit berarti 1B3a **tidak boleh** mengirim satu `POST /violation` per
  > event klik-kanan — lihat Catatan Teknis № 24.

- [x] ✅ 5.4 Middleware validitas token & sisa waktu di server — *Fase 1 (PRD)*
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

- [x] ✅ 5.5 Endpoint pencatatan log pelanggaran — *Fase 1 (PRD)* `[Sedang]`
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

- [x] ✅ 5.6 Deteksi Pindah Tab / Fullscreen / blokir klik kanan — *Fase 1 (PRD)* `[Sedang]`
  > **1B3a** (blokir ringan, bobot 0) + **1B3b** (deteksi berat, bobot 1) sudah
  > selesai: `resources/js/exam-guard.js` (IIFE `window.ExamGuard`, tanpa
  > framework) + partial `resources/views/exam/_guard-scripts.blade.php`.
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

- [x] ✅ 6.7 Halaman pratinjau hasil ekstraksi soal Word — *Fase 2 (PRD)*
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

- [x] ✅ 7.4 Timer Ujian sinkronisasi server — *Fase 1 (PRD)* `[Sedang]`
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

- [x] ✅ 7.5 Page Visibility API + Fullscreen API — *Fase 1 (PRD)* `[Selesai 1B3b]`
  > → **1B3b**, bobot **1**: `visibilitychange` (dokumen tersembunyi) ·
  > `fullscreenchange` (keluar fullscreen) · `blur` (tab kehilangan fokus).
  > Ketiganya menaikkan `violation_count`; **tidak** ada yang menutup sesi.
  > `visibilitychange` juga dipakai `timer.js` untuk `resync()` — satu event,
  > dua tujuan: soal-cheat dan akurasi jam.
  > Server sudah siap menerima ketiganya (5.5) dan bobotnya sudah dipisah di
  > `ViolationType` (9.3). ✅ Sisi client ada di `resources/js/exam/guard.js`:
  > `visibilitychange → hidden` mencatat `tab_switch`, `fullscreenchange`
  > keluar mencatat `fullscreen_exit` (fullscreen **tidak** dipaksa — Catatan
  > № 28), `blur` mencatat `window_blur` dengan dedupe `setTimeout(0)`
  > terhadap `tab_switch`. Ketiganya lewat throttle global yang sama, senyap
  > tanpa toast (Catatan № 28).

- [x] ✅ 7.6 Blokir klik kanan / copy / paste / DevTools — *Fase 1 (PRD)* `[Selesai 1B3a]`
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

- [x] ✅ 7.7 Auto-save jawaban + indikator navigasi soal — *Fase 1 (PRD)* `[Sedang]`
  > **Indikator navigasi: ✅ 1B1.** Grid nomor soal 3 warna (belum / terjawab /
  > ragu-ragu, ragu-ragu menang), tombol Sebelumnya–Berikutnya, penanda soal
  > pada URL lewat `history.replaceState(#q<n>)` — bukan `location.hash` supaya
  > tidak menambah entry di tombol Back. Gridnya murni navigasi.
  > **Auto-save: ✅ 1B2.** `resources/js/exam/autosave.js`:
  >  - Pilihan ganda & checkbox ragu-ragu → `change` → langsung kirim (tanpa
  >    debounce). Satu klik = satu request; `confirmed` map menahan request
  >    yang isinya tidak berubah.
  >  - Uraian → `input` + debounce 500 ms, di-*flush* saat `change`/`blur`/
  >    `pagehide`. `pagehide` (bukan `beforeunload`) karena yang kedua memunculkan
  >    dialog browser yang bisa menggagalkan flush.
  >  - **Rantai request PER SOAL** dengan nomor urut. Reply basi diabaikan, dan
  >    satu soal gagal tidak mematikan soal lain.
  >  - **Warna grid hanya berubah setelah konfirmasi server.** Saat request
  >    berjalan tombolnya cuma diredupkan (`.exam-nav-saving`). Konsekuensinya
  >    tidak ada jalur revert yang bisa salah — lihat Catatan Teknis № 21.
  >  - **Jawaban siswa tidak pernah di-*revert*** saat save gagal. Yang hilang
  >    hanya status "menyimpan" di grid; isi textarea dan pilihan radio tidak
  >    disentuh. `skills/ajax_autosave.md` § 3 minta revert — keputusan ini
  >    menyimpang karena revert justru sumber kehilangan jawaban.
  >  - **Kumpulkan tidak diblokir** meski ada save gagal permanen:
  >    `flushPending()` ditunggu, submit tetap jalan, `Toast.sticky('danger')`
  >    yang memberi tahu siswa.
  > Berkas: `autosave.js` · `bridge.js` · `backoff.js` (baru) · `room.js`
  > (ditulis ulang, `bindSubmit()`), `resources/js/modal.js` (baru, driver
  > generik `<x-modal>` + focus trap), `resources/views/exam/room.blade.php`
  > (modal konfirmasi + blok `#exam-config`), `resources/css/app.css`
  > (`.exam-nav-saving`).

## 8. Additional Features

- [x] ✅ 8.1 Ekspor rekap nilai ke Excel/CSV — *Fase 3 (PRD)* `[Selesai 3B]`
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
  > *lokal* Excel ID, bukan standar; memakainya membuat file tidak bisa
  > dibuka benar oleh Excel EN/Numbers/Python/pandas. Kalau di satu mesin
  > kolom tetap menyatu, itu **Pengaturan Impor** lokal mesin itu yang
  > menentukannya — bukan format file-nya.
  > **Rekap (bukan cuma ekspor) ikut jadi.** Laporan tanpa layar rekap tidak
  > bisa dipakai untuk memutuskan remidial, jadi 8.1 menyelesaikan § 2F: halaman
  > rekap per ujian **dan** drilldown jawaban per siswa.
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
  >   1. `AVG(score / max_score * 100)` mengembalikan **0** di MariaDB —
  >      pembagian bulat pada `decimal / decimal`. Rata-rata kelas tampil
  >      0% padahal ada nilai. Diperbaiki dengan literal desimal
  >      `score * 100.0 / NULLIF(max_score, 0)` + `withCount` per sesi.
  >   2. `rtrim(number_format($n, 0, ',', ''), '0')` untuk format poin
  >      memakan nol di akhir bilangan bulat: skor **10 tampil "1 poin"**,
  >      100 tampil "1 poin". Angka yang paling menyesatkan justru untuk
  >      hitungan remidial. Diganti helper tunggal `App\Support\Poin::format()`
  >      (koma desimal, titik ribuan, nol di akhir bilangan utuh) dan diuji
  >      langsung di `tests/Unit/PoinTest.php`.
  >  Plus satu bug model yang baru terlihat di drilldown: `is_correct` di-cast
  >  `boolean`, jadi **NULL terbaca `false`** di level model — soal uraian yang
  >  belum dinilai tampil sebagai "Salah". Ditambah `StudentAnswer::isGraded()`
  >  yang membaca nilai mentah, dipakai view rekap.
  > Berkas: `app/Enums/ResultStatus.php` (baru) ·
  > `app/Services/ReportService.php` (baru) · `app/Support/Poin.php` (baru) ·
  > `app/Http/Controllers/ReportController.php` (baru) ·
  > `database/migrations/2026_10_02_000001_add_passing_score_to_exams_table.php`
  > (baru) · `resources/views/reports/{index,show,session}.blade.php` (baru) ·
  > `routes/web.php` · `app/Models/Exam.php` · `app/Models/StudentAnswer.php` ·
  > `app/Services/ExamManagementService.php` ·
  > `app/Http/Requests/Exam/{StoreExamRequest,UpdateExamRequest}.php` ·
  > `resources/views/exams/form.blade.php` · `resources/views/partials/topbar.blade.php`
  > (`id="app-topbar"` sebagai hook cetak) · `resources/css/app.css` ·
  > `tests/Feature/Exam/ExamReportTest.php` (baru, 22 test) ·
  > `tests/Feature/Exam/ExamCrudTest.php` (+5 test KKM) · `tests/Unit/PoinTest.php`
  > (baru).
  > Catatan cetak: `resources/css/app.css` membungkus blok `.dark` di
  > `@media screen` sehingga token cetak selalu memakai token terang (tanpa
  > daftar warna ganda), lalu `@media print` menyembunyikan `#app-sidebar`,
  > `#app-topbar`, dan `[data-print="hide"]` serta memberi
  > `print-color-adjust: exact` pada `[data-print="keep"]`.

- [ ] ⬜ 8.2 Laporan & visualisasi pelanggaran — *Fase 3 (PRD)*
  > Rekap 3B sudah menyiapkan kolom "Jumlah Pelanggaran" per sesi dan blok
  > ringkasan waktu/pelanggaran di drilldown. Yang tersisa: halaman laporan
  > untuk **pengawas** (`resources/views/dashboard/pengawas.blade.php` belum
  > ada — sekarang hanya ada `siswa`, `guru`, dan `admin`). Laporan ini
  > sudah punya datanya lengkap di server: test 3B memastikan angka
  > pelanggaran sengaja tidak dirender ke siswa, bukan dihapus dari database.
- [ ] ⬜ 8.3 Impor masal akun siswa/guru — *Fase 4 (PRD)*

## 9. System Automation & Enforcement

- [x] ✅ 9.1 Auto-submit paksa (batas pelanggaran / waktu habis) — *Fase 1 (PRD)*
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
- [x] ✅ 9.2 Sanitasi teks hasil import Word — *Fase 2 (PRD)*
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
  > kalau `options_json` terisi, `option_map` ikut ter-*expand* dan auto-save
  > akan memperlakukan jawaban bebas sebagai label pilihan (gejala 422 yang
  > sangat membingungkan).

- [x] ✅ 10.4 Verifikasi matriks RBAC end-to-end via HTTP `[Sedang]`
  > Admin 6/6 modul · Guru 5/6 (403 di `/users`) · Siswa 1/7 (403 di semua modul internal)
  > **Fase 1A menambah:** siswa lain 403 di sesi milik orang · guru 403 di endpoint
  > ujian · belum login 401 · tanpa token CSRF 419 · label ilegal & soal luar paket 422 ·
  > deadline habis 403 + sesi jadi `auto_submitted` · batas pelanggaran memicu
  > `auto_submitted` lalu semua request berikutnya 409
  > **Fase 1B1 menambah (33 pemeriksaan, semua hijau):** halaman daftar ujian tidak
  > punya tombol "Mulai Ujian" · ujian belum dibuka tidak tampil · token ` demo01 `
  > (huruf kecil + spasi) tetap masuk · 6 blok soal + 6 tombol grid + 24 radio
  > ter-render *(angka ini dari saat seed masih 6 pilihan ganda saja; setelah
  > 1B2 paket demo jadi 9 soal)* · `correct_answer` / `is_correct` / `score` / `option_map` /
  > `ip_address` / `user_agent` / token ujian **tidak ada** di HTML · sesi milik
  > siswa lain dan sesi lewat deadline → `redirect` + flash, bukan 403 · guest →
  > `/login` · statistik dasbor siswa berubah nyata antara siswa yang sudah punya
  > sesi dan yang belum (`ExamSessionService` dipakai langsung untuk memaksa
  > deadline lewat agar cabang `auto_submitted` bisa diuji di HTTP nyata)
  > **Fase 1B2 menambah (78–79 pemeriksaan, 3× berturut-turut semua hijau):** 9 blok
  > soal = 6 pilihan ganda + 3 uraian · pilihan ganda punya 4 opsi di-*expand* ·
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

- [ ] ⬜ 10.6 Pengujian E2E siswa menjawab sampai nilai keluar — *Fase 3 (PRD)*
- [ ] ⬜ 10.7 Pengecekan responsivitas antarmuka — *Fase 4 (PRD)*

---

## Akun Demo (`php artisan db:seed`)

| Username | Peran | Kata sandi |
|---|---|---|
| `admin` | Administrator | `password` |
| `guru` | Guru | `password` |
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
   fitur sebagai *bundel produk*, dan urutannya punya ketergantungan melingkar:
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
    pertama: seluruh POST kena **419**. Endpoint di grup `web` justru *wajib*
    punya meta tag ini. Sekarang sudah ada di `layouts/app` dan `layouts/exam`.
    Meta ini adalah bagian dari kontrak API, bukan sekadar sugar frontend.
14. **Skeleton Laravel tidak datang dengan `<meta name="csrf-token">`, dan
    `RefreshDatabase` tidak mengujinya.** `ValidateCsrfToken` otomatis dilewati
    saat PHPUnit jalan, jadi tidak bisa diuji dengan memancing status 419.
    Yang bisa diuji (dan yang dikunci di `ExamApiTest`) adalah *stack middleware*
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
    Opsi soal di-*expand* di server (`StudentAnswer::displayOptions()`) supaya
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
    jawaban tidak pernah di-*revert*, teks itu tertahan di textarea sampai
    reload. Kalau lebih kecil, siswa diam-diam kehilangan karakter.
21. **Warna grid tidak boleh berubah sebelum server mengonfirmasi.** Percaya
    Optimistic UI untuk *isian* (teks yang diketik) — mem-*revert* isi textarea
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
24. ⚠️ **`exam-poll` (30/menit) dipakai BERSAMA oleh heartbeat dan violation.**
    Ini yang harus diingat sebelum nulis 1B3a: **jangan kirim satu
    `POST /violation` per event klik-kanan.** Siswa yang kesal karena klik
    kanannya diblokir bisa menghasilkan 30+ event dalam sem menit, dan
    setelahnya limiter diam-diam membuang sebagian log — laporan pengawas
    (Fase 3) jadi tidak bisa dipercaya, dan itu lebih buruk daripada
    hilangnya satu catatan. Solusi yang direncanakan: *throttle* sisi client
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
    item 7.6; `preventDefault()` tetap dipanggil. (b) **Fullscreen TIDAK
    dipaksa** — "Mode Layar Penuh Paksa" di `prd.md` tidak diimplementasikan
    (butuh `requestFullscreen()` lewat user gesture dan tetap bisa di-escape);
    yang aktif hanya deteksi `fullscreen_exit`. (c) **Deteksi senyap** —
    `tab_switch`, `fullscreen_exit`, `window_blur` dicatat tanpa toast: siswa
    tidak boleh melihat jatahnya (keputusan № 25) dan deretan notifikasi hanya
    menambah distraksi; hanya `devtools` (yang dapat ditahan) yang mendapat
    satu toast per sesi, seragam dengan blok lain. (d) **Dedupe `blur` vs
    `visibilitychange`** — pindah tab memicu keduanya hampir bersamaan; `blur`
    ditunda `setTimeout(0)` dan dibatalkan kalau dokumen ternyata tersembunyi,
    supaya satu aksi fisik tidak menggandakan counter (double-log).
29. **`MAX_DRAIN_PER_FLUSH` TETAP 5 meski `ViolationType` jadi 9 jenis.**
    Anggaran `exam-poll`: 20/menit (jeda global 3 detik) + 3 heartbeat = 23,
    headroom hanya ±7. Burst 9 di menit yang sama = maks 32/menit, limiter
    membuang sebagian, dan yang terbuang bisa jadi heartbeat → sub-tahap 1C
    menutup sesi yang sedang dikerjakan dengan benar. Cap 5 → maks 28, aman.
    Konsekuensi: di kasus ekstrem 9 jenis tertunda saat halaman ditutup, 4
    jenis paling akhir dibuang — diterima, karena jalur throttle normal sudah
    mengirim tiap jenis dalam 3 detik (sisa yang menumpuk saat tutup hanyalah
    kejadian detik-detik terakhir). Naikkan cap HANYA bersamaan dengan naiknya
    kuota limiter. Diuji di `tests/js/exam-logic.test.mjs` (9 jenis → 5 keluar,
    4 menunggu jalur normal).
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
    menjadi "A  teks" (deteksi spasi ganda). (e) **Kunci: baris di dalam soal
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
>     ^1.1`. (b) **Instruksi template kini menyebut aturan gambar** ("gambar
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

## 1B0 — Migrasi UI ke `DESIGN_SYSTEM.md` (Sub-tahap, Selesai)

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
  penyimpangan dari PRD — yang ditulis PRD adalah *bentuk* experience-nya, dan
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
   kunci; baris tersembunyi di-*disable* agar tidak ter-submit), kategori,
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
   per mapel (input baris tak relevan di-*disable* agar tidak ter-submit),
   ringkasan "N soal · total M poin" live, uncheck otomatis saat ganti mapel
   + toast; tanpa JS form tetap berfungsi penuh (server yang memvalidasi).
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
> end_time)`), jadi tidak disentuh.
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
> di-*reinterpretasi*, bukan dikonversi (tanpa migrasi): #1 dan #3 jadi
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
> Label mengikuti `DESIGN_SYSTEM.md` § 4 (item sidebar: *Dashboard · Ujian ·
> Monitoring · Nilai*); judul halamannya tetap "Ujian Tersedia".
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
> (`Dasbor, Mata Pelajaran, Bank Soal, Kelola Ujian, Rekap & Pelanggaran`),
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
> + `outline-2 outline-danger/40` + `aria-invalid` + ikon/label merah saat
> `@error('file')`. `import-preview.blade.php` — kartu butir yang bermasalah
> dapat outline merah penuh + `id="soal-N"` + badge "Perbaiki dulu"; field
> penyebab (teks, tiap opsi, poin) dapat `border-danger` + outline + pesan
> dengan `aria-invalid`/`aria-describedby`; grup opsi+kunci diberi satu
> outline (kunci wajib menunjuk opsi terisi); plus `x-alert` ringkasan di
> kepala halaman yang mengait nomor butir bermasalah ke kartunya.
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
>     opsi A–E dan hanya mengisi yang berisi; slot kosong ikut terkirim
>     sebagai `""` → middleware `ConvertEmptyStringsToNull` menjadikannya
>     `null` → rule `string` polos gagal dengan pesan teknis *"The
>     questions.0.options.E field must be a string."* Rule
>     `questions.*.options.*` kini `nullable`; `filledOptions()` sudah
>     menyaringnya lagi.
> (b) **Pesan kustom `after()` hilang diam-diam.** `keptQuestions()` memakai
>     `validated()`, yang melempar `ValidationException` begitu **satu saja**
>     rule dasar gagal — sehingga seluruh pesan kustom ("opsi kurang",
>     "kunci salah", "pilih minimal satu soal") tidak pernah sempat
>     ditambahkan. kini membaca input mentah lewat `validationData()`.
> (c) **`max_input_vars`.** PHP memotong `$_POST` diam-diam di atas 1000
>     variabel; tiap butir memakai ±9–10 field, jadi dokumen 100 soal
>     menyentuh batas itu. Tanpa guard, separuh soal akan tersimpan tanpa
>     jejak dan guru diberi laporan "berhasil". `store()` kini membandingkan
>     jumlah butir terkirim vs jumlah butir di sesi pratinjau dan menolak
>     dengan pesan Indonesia yang bisa ditindaklanjuti. `validSession()`
>     juga menolak sesi dengan `questions === []` (sebelumnya `[] === null`
>     bernilai false, jadi pratinjau tanpa satu pun input lolos).
>
> **Regresi dikunci lewat parser PHP sungguhan.** Test baru mengambil
> *successful controls* dari HTML hasil render (DOMDocument + DOMXPath,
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
> → `npm run build`, dan bagian *Troubleshooting: Import Word (.docx) tidak
> jalan* dengan 5 pemeriksaan berurutan. (d) `.env.example` diberi komentar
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

| File | Isi |
| --- | --- |
| `app/Services/ManualGradingService.php` | **Baru.** `gradeEssay()`, `pointsMap()`, `maxPoints()`, penjaga `DomainException` |
| `app/Http/Requests/Report/GradeEssayRequest.php` | **Baru.** Validasi batas atas, `answerId()`, `errorKey()`, `score()`, `after()`, `messages()` |
| `app/Http/Controllers/ReportController.php` | `updateEssay()` + `showSession()` mengirim `$petaPoin` |
| `routes/web.php` | `POST reports/sessions/{session}/answers/{answer}/grade` |
| `resources/views/reports/session.blade.php` | Form penilaian per soal uraian + alert yang menempel di form yang benar |
| `app/Services/ExamSessionService.php` | Cabang auto-0 untuk uraian kosong di `grade()` |
| `app/Models/StudentAnswer.php` | `trashedQuestion()` + `isGraded()` baca atribut mentah |
| `tests/Feature/Exam/ExamReportTest.php` | 22 test 3C |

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

> Cakupan: butir terakhir PRD § 2F — *"Visibilitas Nilai: opsi bagi guru untuk
> langsung memperlihatkan atau menyembunyikan nilai dari dashboard siswa."*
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

| Skenario | Riwayat Ujian Saya | Dasbor |
|---|---|---|
| A tampil, B ditahan | A: "Nilai 37 dari 100 poin · 37,0%" + badge **Remidial** · B: "Nilai belum dipublikasikan guru" + badge **Lulus** | rata-rata **—** + "Nilai belum dipublikasikan guru"; tidak ada 37/80 yang bocor |
| Saklar B dibuka | A: "Nilai 37 dari 100 poin · 37,0%" · B: "Nilai 80 dari 100 poin · 80,0%" | rata-rata **58,5%** = (37+80)/2 dari persentase |
| Guru buka `/reports/{B}` dengan `show_score=false` | — | rekap tetap menampilkan **80,0% · 80 / 100** + badge Lulus |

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
   dan `fputcsv` sudah berdeprecation: *"the $escape parameter must be provided
   as its default value will change"*. Kosongkan escape → quoting RFC 4180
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
