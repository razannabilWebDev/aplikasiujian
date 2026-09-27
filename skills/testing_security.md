# Skill: Security Checklist & Testing

**Trigger:** Gunakan saat melakukan finalisasi kode, review keamanan, atau menulis automated tests.

## 1. Security Checklist (Wajib)
- **XSS Prevention:** Gunakan `{{ $var }}` di Blade (jangan `{!! $var !!}` kecuali teks soal dari Rich Text Editor yang sudah di-sanitize).
- **CSRF:** Pastikan semua request POST/PUT/DELETE memiliki token CSRF (Grup web middleware) atau disesuaikan untuk API.
- **Rate Limiting:** Terapkan di route `/api/exam/answer` untuk mencegah *spamming* atau serangan *DDoS* sederhana (misal: maks 60 request per menit per user).

## 2. Testing Guidelines (Jika diminta)
- Tulis *Feature Test* (PHPUnit/Pest) untuk alur paling kritikal: Pendaftaran Ujian, Validasi Token, Submit Jawaban (termasuk test limit waktu), dan Kalkulasi Nilai.