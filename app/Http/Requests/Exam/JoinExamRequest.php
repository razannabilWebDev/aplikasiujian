<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi kode token saat siswa ingin masuk ruang ujian (PRD 2E).
 *
 * Token adalah satu-satunya bukti identitas ujian yang diberikan pengawas
 * secara lisan, jadi aturannya harus ketat: tepat 6 karakter dan huruf
 * besar. Normalisasi dilakukan di prepareForValidation() supaya pesan
 * error yang muncul tetap mengacu ke apa yang benar-benar diketik siswa.
 */
class JoinExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        /*
         * Peran sudah dijamin middleware `role:siswa` pada route-nya, dan
         * kecocokan token + ability policy `join` baru bisa dicek setelah
         * baris ujian ditemukan -- itu tugas controller.
         */
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => [
                'required',
                'string',
                'size:6',
                // Tanpa aturan ini siswa bisa menebak token dengan
                // huruf kecil / campuran huruf besar-kecil tanpa batas
                // percobaan yang berarti.
                'regex:/^[A-Z0-9]{6}$/',
                'not_in:000000,111111,123456,654321',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => 'Masukkan kode token ujian dari pengawas.',
            'token.size' => 'Kode token terdiri dari 6 karakter.',
            'token.regex' => 'Kode token hanya boleh berisi huruf A-Z dan angka.',
            'token.not_in' => 'Kode token tidak valid.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'token' => 'kode token',
        ];
    }

    /**
     * Rapikan input sebelum validasi: buang spasi di tepi, jadi huruf besar.
     *
     * Aman dilakukan di sini (bukan di view) karena hasilnya hanya dipakai
     * sebagai nilai query berparameter, tidak pernah disisipkan ke HTML.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->token)) {
            $this->merge(['token' => strtoupper(trim($this->token))]);
        }
    }
}
