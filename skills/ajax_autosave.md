# Skill: Implementasi AJAX Auto-Save Jawaban

**Trigger:** Gunakan skill ini setiap kali Anda diminta untuk membuat, memperbaiki, atau mengoptimalkan fitur penyimpanan jawaban siswa saat ujian berlangsung.

## 1. Konteks
Sistem CBT tidak boleh menggunakan tombol "Simpan" manual untuk setiap soal. Jawaban harus disimpan secara otomatis di latar belakang tanpa me-reload halaman agar fokus siswa tidak terganggu.

## 2. Aturan Backend (Laravel)
- **Endpoint:** Gunakan metode `POST` ke route `/api/exam/session/{session_id}/answer`.
- **Validation:** Pastikan `question_id`, `answer`, dan `is_doubtful` tervalidasi dengan ketat.
- **Security:** Endpoint ini harus dilindungi oleh middleware `auth`, verifikasi kepemilikan sesi ujian, dan pengecekan apakah waktu ujian masih tersisa.
- **Response:** Kembalikan JSON dengan format:
  `{ "success": true, "message": "Saved", "timestamp": "..." }`

## 3. Aturan Frontend (JavaScript)
- **Method:** Gunakan `axios` atau `fetch`.
- **Debounce:** Jika input berupa teks (essay), wajib gunakan *debounce* 500ms. Jika pilihan ganda (radio button), trigger *on-change* langsung.
- **State Management:** 
  - Saat me-request: Ubah warna nomor soal di navigasi menjadi warna loading/abu-abu.
  - Saat sukses: Ubah indikator navigasi soal menjadi Hijau (Terjawab) atau Kuning (Ragu-ragu).
  - Saat gagal: Tampilkan *Toast error* kecil di pojok layar "Gagal menyimpan, periksa koneksi" dan kembalikan warna navigasi ke semula.
- **Silent Retry:** Jika gagal karena jaringan, buat mekanisme *retry* otomatis maksimal 3 kali sebelum menampilkan peringatan.

## 4. Contoh Implementasi Frontend
Gunakan pola ini untuk mengirim data:
```javascript
async function saveAnswer(questionId, answer, isDoubtful = false) {
    try {
        const response = await axios.post(`/api/exam/answer`, {
            question_id: questionId,
            answer: answer,
            is_doubtful: isDoubtful
        });
        updateNavigationGrid(questionId, isDoubtful ? 'warning' : 'success');
    } catch (error) {
        showToast('Koneksi terputus. Menyimpan ulang...', 'error');
        // Trigger retry logic
    }
}