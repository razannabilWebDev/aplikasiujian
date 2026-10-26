# Skill: Import Soal dari Word (.docx)

**Trigger:** Gunakan saat membangun fitur unggah dan baca otomatis template soal dari Microsoft Word.

## 1. Konteks
Guru ingin mengunggah file `.docx` dan sistem secara otomatis mengekstrak teks soal, opsi jawaban (A, B, C, D), kunci jawaban, dan gambar.

## 2. Aturan Ekstraksi
- **Library:** Gunakan library terpercaya seperti `phpword` (PhpOffice) untuk membaca struktur dokumen.
- **Regex & Parsing:** Gunakan Regular Expressions (Regex) untuk mendeteksi penomoran soal dan opsi jawaban.
- **Image Extraction:** Jika `phpword` mengekstrak gambar, simpan gambar ke `storage/app/public/questions` dan ganti referensi di teks dengan URL gambar lokal.
- **Sanitasi HTML:** Bersihkan semua *style* tersembunyi bawaan Word (`mso-style`, `xml` tags) menggunakan `strip_tags` dengan *allowed tags* yang ketat (seperti `<b>`, `<i>`, `<u>`, `<p>`, `<img>`).

## 3. Format yang Diterima (Fleksibel)

Template baku hanya contoh; parser `App\Services\WordQuestionParser` menerima variasi umum berikut. Batas keras yang TIDAK boleh dilonggarkan tanpa mengubah validasi/Bank Soal: opsi maksimal **A–E**, hanya tipe **PG/Uraian**, maksimal **100 soal**, berkas **.docx maks 5 MB**.

- **Nomor soal:** `1. Teks`, `1) Teks`, `1.Teks`, `1)Teks`, `1 - Teks`, `Soal 1.`, `Nomor 1)`, `No. 1`, `Q1.`; penanda nomor boleh berdiri sendiri lalu teks di baris berikutnya; nomor tidak harus berurutan. Desimal seperti `3.14` tidak dianggap soal.
- **Opsi:** `A.`, `A)`, `(A)`, `A:`, `A -`, `a.`/`a)` (dinormalkan ke huruf besar), `A.Teks` tanpa spasi, bullet `• A.`, dan sel tabel 2 kolom `A   Teks`.
- **Kunci inline:** `Kunci Jawaban: B`, `Kunci: b`, `Jawaban: (B)`, `Jawaban Benar: B`, `Answer: B`, `Kunci Jawaban: B. 96` (penjelasan setelah kunci diabaikan).
- **Kunci di baris opsi:** `B. 96 (kunci)`, `B. 96 *`, `B. 96 ✓` — penanda dibuang dari teks opsi.
- **Kunci global urut:** `Kunci Jawaban: B, C, D` dipasang berurutan ke soal yang belum punya kunci.
- **Kunci global bernomor:** `Kunci Jawaban: 1. B, 2. C`, `1-B; 2-C`, atau blok `KUNCI JAWABAN` berisi `1. B` / `1 B`. Dipetakan ke **nomor soal asli**, jadi aman untuk nomor tidak berurutan. Kunci bernomor/inline tidak menggeser daftar kunci urut.
- **Tabel:** isi tabel diratakan per baris (sel dipisah dua spasi) dan menjadi bagian teks soal; tabel opsi 2 kolom dikenali. Baris tabel data seperti `1   Buku   0,5` tidak dianggap awal soal karena tidak memakai pemisah nomor.
- **Daftar otomatis Word (Format > Numbering):** nomor/huruf daftar tidak ada di teks paragraf, melainkan di metadata `w:numPr`. Parser membacanya lewat `ListItemRun`/`ListItem` (`getStyle()->getNumStyle()` + `getDepth()`, format level dari registry `Style`).
  - Format `upperLetter`/`lowerLetter` → opsi. Label diberikan **berurutan A–E per soal**, bukan dari counter Word, sehingga daftar huruf yang tersambung antar-soal tetap mulai dari A.
  - Format `decimal…` → nomor soal, dengan counter per `style|depth` (level dalam di-reset saat level dangkal muncul). Daftar baru (`numId` baru) yang mulai saat soal sudah ada dilanjutkan dari nomor soal terakhir, supaya soal 6–10 tidak kembali jadi 1–5.
  - **Heuristik opsi bernomor:** daftar `decimal` baru (belum pernah dipakai sebagai nomor soal) di tengah soal yang **belum punya opsi & kunci**, panjang **2–5 butir**, teks ≤ 300 karakter → dianggap opsi A–E. Di luar itu tetap soal baru. Ini kompromi: soal uraian yang langsung diikuti daftar soal baru 2–5 butir bisa salah terbaca, jadi opsi berhuruf tetap paling aman.
  - `bullet`/format lain tetap menjadi teks soal.
  - Batasan PhpWord: `w:lvlOverride/w:startOverride` tidak dibaca, dan penomoran yang hanya didefinisikan lewat *paragraph style* tidak terdeteksi. Daftar di dalam sel tabel juga tidak membawa metadata (tetap teks).
- **Gambar:** gambar pertama tiap soal disimpan sebagai `image_path`; gambar berikutnya diabaikan.

## 4. Titik Rawan
- Hanya tambahkan toleransi di lapisan parser. Jangan mengubah skema/DB, route, atau aturan validasi simpan hanya untuk melonggarkan format.
- Jangan menambahkan penghapusan baris tabel secara umum — isi tabel adalah bagian teks soal (dipakai contoh soal tabel di template).
- Setiap perubahan pola wajib disertai test di `tests/Feature/Question/QuestionImportTest.php` (termasuk regresi template baku dan sanitasi XSS).