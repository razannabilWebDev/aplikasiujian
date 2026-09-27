# Skill: Laravel 13 Architecture Standards

**Trigger:** Gunakan saat membuat struktur file, Controller, Model, atau Service Class baru.

## 1. Konteks
Terapkan pola "Thin Controllers, Fat Models/Services" agar kode mudah di-maintain dan di-test.

## 2. Aturan Arsitektur
- **Controllers:** Hanya bertugas menerima Request, memanggil Service/Model, dan mengembalikan Response (View/JSON). Dilarang menaruh logika bisnis yang panjang di Controller.
- **Form Requests:** Gunakan Form Request khusus (contoh: `StoreQuestionRequest`) untuk semua validasi input. Jangan gunakan `$request->validate()` di dalam Controller.
- **Services:** Buat folder `app/Services` untuk logika bisnis kompleks (misal: `ExamGradingService`, `WordImportService`).
- **Responses:** Seragamkan format JSON untuk API: `{ "status": "success/error", "message": "...", "data": {...} }`.