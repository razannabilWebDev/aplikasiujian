# Skill: Import Soal dari Word (.docx)

**Trigger:** Gunakan saat membangun fitur unggah dan baca otomatis template soal dari Microsoft Word.

## 1. Konteks
Guru ingin mengunggah file `.docx` dan sistem secara otomatis mengekstrak teks soal, opsi jawaban (A, B, C, D), kunci jawaban, dan gambar.

## 2. Aturan Ekstraksi
- **Library:** Gunakan library terpercaya seperti `phpword` (PhpOffice) untuk membaca struktur dokumen.
- **Regex & Parsing:** Gunakan Regular Expressions (Regex) untuk mendeteksi penomoran soal (misal: `1. `, `2. `) dan opsi jawaban (misal: `A. `, `B. `).
- **Image Extraction:** Jika `phpword` mengekstrak gambar, simpan gambar ke `storage/app/public/questions` dan ganti referensi di teks dengan URL gambar lokal.
- **Sanitasi HTML:** Bersihkan semua *style* tersembunyi bawaan Word (`mso-style`, `xml` tags) menggunakan `strip_tags` dengan *allowed tags* yang ketat (seperti `<b>`, `<i>`, `<u>`, `<p>`, `<img>`).