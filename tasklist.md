# Tasklist — Ujian Digital Aman (CBT)

> Sumber kebenaran fitur: `prd.md` · Referensi UI/UX: `design.md` · Aturan agent: `AGENTS.md`
>
> **Progress: 41 dari 55 item selesai (75%)** — Fase 0 tuntas, Fase 1 (PRD): backend
> 1A, masuk token + halaman ruang ujian (1B1), dan auto-save + heartbeat +
> tombol Kumpulkan (1B2) selesai. Deteksi client (1B3a/1B3b) dan enforcement
> client-diam (1C) masih terbuka.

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
| **Fase 1** | Pelaksanaan & Pengawasan Ujian | § 2 **A** Ruang Ujian · **B** Anti-Cheat | 4.3 · 5.4–5.6 · 7.4–7.7 · 9.1 | 🟡 Sebagian (5 selesai · 1 sebagian · 3 terbuka) |
| **Fase 2** | Manajemen Soal & Ujian | § 2 **C** Import Word · **D** Bank Soal · **E** Kelola Ujian | 4.1 · 4.2 · 6.7 · 9.2 | ⬜ Belum (4 item) |
| **Fase 3** | Penilaian & Pelaporan | § 2 **F** Hasil & Rekap Nilai · **G** Laporan Pelanggaran | 4.4 · 8.1 · 8.2 · 10.6 | ⬜ Belum (4 item) |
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
| **1 (PRD)** | Ruang Ujian Siswa & Anti-Cheat | 🟡 1A + 1B1 + 1B2 selesai · 1B3 (deteksi client) berikutnya |
| **2 (PRD)** | Bank Soal, Kelola Ujian, Import Word | ⬜ Belum |
| **3 (PRD)** | Auto-Grading, Rekap Nilai, Laporan Pelanggaran | ⬜ Belum |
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
| **1B3a** | Blokir ringan berbobot 0: klik kanan / copy / paste / F12 / Ctrl+Shift+I,J,C | 5.6 · 7.5 · 7.6 | ⬜ Berikutnya |
| **1B3b** | Deteksi berat berbobot 1: Page Visibility · fullscreen · blur | 5.6 · 7.5 | ⬜ Tertunda |
| **1C** | Enforcement: auto-submit saat client diam & polish | pelunasan 9.1 | ⬜ Tertunda |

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
> `violation` tidak ada di sini karena 1B2 tidak pernah mengirimnya; 1B3a
> akan menambahkannya.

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

- [ ] ⬜ 4.1 Controller Bank Soal (CRUD) — *Fase 2 (PRD)*
- [ ] ⬜ 4.2 Controller Kelola Ujian (CRUD + token) — *Fase 2 (PRD)*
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
- [ ] ⬜ 4.4 Endpoint kalkulasi nilai otomatis — *Fase 3 (PRD)*
- [x] ✅ 4.5 Logika inti ExamSession & token `[Sedang]`
  > `ExamSession::remainingSeconds()` / `isExpired()` / `acceptsAutoSave()` / `remainingViolationAllowance()`
  > `Exam::generateUniqueToken()` (alfabet tanpa karakter ambigu 0/O, 1/I)
  > **Fase 1A menambah:** `markHeartbeat()` / `silentSeconds()` / `isClientAlive()`
  > + konstanta `HEARTBEAT_GRACE_SECONDS = 60` (2× interval heartbeat 20 dtk, jadi
  > satu request hilang di tengah jaringan tidak langsung dianggap curang)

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

- [ ] ⬜ 5.6 Deteksi Pindah Tab / Fullscreen / blokir klik kanan — *Fase 1 (PRD)*
  > Endpoint lognya sudah siap (5.5); yang belum adalah sisi client-nya
  > → **1B3a** (blokir ringan, bobot 0) lalu **1B3b** (deteksi berat, bobot 1).
  > Nol perubahan backend.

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
  > `resources/views/coming-soon.blade.php` — dipakai `/users`, `/subjects`, `/questions`, `/exams`, `/reports`

- [ ] ⬜ 6.7 Halaman pratinjau hasil ekstraksi soal Word — *Fase 2 (PRD)*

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

- [ ] ⬜ 7.5 Page Visibility API + Fullscreen API — *Fase 1 (PRD)*
  > → **1B3b**, bobot **1**: `visibilitychange` (dokumen tersembunyi) ·
  > `fullscreenchange` (keluar fullscreen) · `blur` (tab kehilangan fokus).
  > Ketiganya menaikkan `violation_count`; **tidak** ada yang menutup sesi.
  > `visibilitychange` juga dipakai `timer.js` untuk `resync()` — satu event,
  > dua tujuan: soal-cheat dan akurasi jam.
  > Server sudah siap menerima ketiganya (5.5) dan bobotnya sudah dipisah di
  > `ViolationType` (9.3). Sisi client-nya belum ada.

- [ ] ⬜ 7.6 Blokir klik kanan / copy / paste / DevTools — *Fase 1 (PRD)*
  > → **1B3a**, bobot **0**: `contextmenu` / `copy` / `cut` / `paste` /
  > `selectstart` + `user-select: none` + F12 + Ctrl+Shift+I/J/C.
  > Dicegah **total** di sisi client, dan tetap dikirim sebagai log bobot 0
  > supaya ada jejaknya. Tidak pernah menutup sesi, tidak pernah menambah
  > counter — ini satu-satunya jalur "toleransi kecurangan nol" lewat
  > pemblokiran, bukan lewat penghitungan; lihat Catatan Teknis № 25.
  > ⚠️ Wajib menyertakan pengecualian `paste` pada `textarea` soal uraian —
  > tanpa itu siswa tidak bisa menempelkan jawaban yang sudah diketik di tempat
  > lain. Tiga pengaman nyata yang menggantikannya: `random_questions`,
  > `deadline` server, dan `paste` yang tetap di-log bobot 0.
  > ⚠️ Jangan kirim satu request per event (lihat Catatan Teknis № 24).
  > Berkas: `resources/js/exam/guard.js` (baru) — **nol perubahan backend**.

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

- [ ] ⬜ 8.1 Ekspor rekap nilai ke Excel/CSV — *Fase 3 (PRD)*
- [ ] ⬜ 8.2 Laporan & visualisasi pelanggaran — *Fase 3 (PRD)*
- [ ] ⬜ 8.3 Impor masal akun siswa/guru — *Fase 4 (PRD)*

## 9. System Automation & Enforcement

- [~] 🟡 9.1 Auto-submit paksa (batas pelanggaran / waktu habis) — *Fase 1 (PRD)*
  > **Waktu habis: ✅ selesai (1A).** Middleware `exam.active` menutup sesi paksa
  > begitu `now() > deadline`, dan setiap request berikutnya 403/409.
  > **Batas pelanggaran: ✅ selesai sebagai penghitung, ⛔ sebagai pemicu.** 1A
  > masih menutup sesi saat `violation_count` menyentuh `max_violations`;
  > **1B2 menghapus pemicunya** (lihat 5.5 dan Catatan Teknis № 19). Yang
  > tersisa sekarang: counter naik, sesi **tidak pernah** tertutup, dan
  > `exams.max_violations` berubah peran menjadi **ambang tanda merah** di
  > laporan pengawas (Fase 3) — tanpa perlu migrasi.
  > Pemicu auto-submit yang tersisa ada tepat satu: deadline habis (1A) +
  > client diam > 60 dtk (1C).
  > **Client diam > 60 dtk: ⬜ tertunda ke 1C.** `ExamSession::isClientAlive()` sudah
  > ada dan testified, tapi belum ada job/command yang menutup sesi diam — sengaja
  > ditahan supaya tidak ikut berubah tiap kali UI anti-cheat berubah.
  > ⚠️ Konsekuensi yang harus diingat: `max_violations` kini **tidak membatasi
  > apa pun yang bisa dilihat siswa**, dan field `remaining_violations` masih
  > dikirim di `state()` untuk kebutuhan Fase 3 — ruang ujian sengaja tidak
  > merendernya (ada test yang mengunci itu).
- [ ] ⬜ 9.2 Sanitasi teks hasil import Word — *Fase 2 (PRD)*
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
  > **99 test / 488 assertion PHP + 10 test JS — hijau**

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

## Topik Berikutnya — Fase 1B3a: Blokir Ringan (bobot 0)

> Cakupan: 5.6 (bagian ringan) · 7.5 (sebagian) · 7.6
> **Nol perubahan backend.** Endpoint `POST .../violation`, enum bobot, dan
> rate limiter sudah siap sejak 1A — yang belum ada murni sisi client.

1. **`resources/js/exam/guard.js` (baru).** Modul per tanggung jawab, seperti
   `autosave.js`: pasang listener, kirim log, jangan pernah menyentuh state
   jawaban. Satu-satunya berkas baru yang wajib ada di 1B3a.
2. **Blokir yang dicegah total di client:** `contextmenu` · `copy` · `cut` ·
   `paste` (kecuali di `textarea`) · `selectstart` · `F12` ·
   `Ctrl+Shift+I/J/C` · `user-select: none` pada area soal.
   Semuanya dicegah dengan `preventDefault()`, dan tetap `POST` log bobot 0
   supaya ada jejaknya.
3. **WAJIB: `paste` tidak diblokir di `<textarea>` soal uraian.** Alasannya bukan
   sekadar rasa enak saat memakai aplikasi: `random_questions` + `deadline` server +
   `paste` yang tetap di-log bobot 0 adalah tiga pengaman nyata yang
   menggantikan pemblokiran, dan ketiganya sudah ada. Yang ditolak `paste`
   cuma di luar field jawaban.
4. **Throttle client-side, bukan satu request per event.** Lihat Catatan № 24:
   `exam-poll` 30/menit dibagi dengan heartbeat, jadi violation harus dibatasi
   ~1 per 3 detik per jenis + satu `sendBeacon` saat `pagehide`.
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
