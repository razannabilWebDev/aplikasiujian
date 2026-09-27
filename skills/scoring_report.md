# Skill: Grading Logic & Laporan

**Trigger:** Gunakan saat memproses perhitungan nilai ujian akhir dan mengekspor data laporan.

## 1. Logika Perhitungan Nilai (Auto-Grading)
- **Kapan Dihitung?** Nilai dihitung hanya 1 kali, yaitu saat `exam_session` berubah status menjadi "finished" atau "force_submit".
- **Formula:** `(Jumlah Benar / Total Soal) * 100` (atau sesuaikan dengan bobot soal jika sistem mendukung bobot per soal).
- **Efisiensi:** Lakukan query *Join* antara tabel `student_answers` dan `questions` di database, lalu cocokkan `student_answers.answer` dengan `questions.correct_answer`. Hindari mengambil semua data ke memori PHP (hindari foreach ribuan data jika bisa diselesaikan di layer SQL).

## 2. Laporan & Ekspor
- Sediakan tombol "Export Excel". Gunakan package seperti `Maatwebsite/Laravel-Excel` atau generate file CSV bawaan PHP.
- Data yang diekspor: Nama, NIS, Total Benar, Total Salah, Nilai Akhir, dan Jumlah Pelanggaran.