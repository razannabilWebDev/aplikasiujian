<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Support\ClassLabel;
use App\Support\UserProfileRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi pembuatan pengguna (PRD § 2H).
 *
 * Hanya Admin yang sampai ke sini (middleware `role:admin` + UserPolicy),
 * jadi request ini fokus pada bentuk input, bukan otorisasi.
 *
 * Aturannya TIDAK ditulis di sini, tapi diambil dari
 * {@see UserProfileRules} — sumber yang sama dipakai importer CSV (8.3).
 * Duplikatnya di sini berarti aturan form dan aturan impor bisa berbeda
 * tanpa ada yang salah; lihat penjelasan di kelas tersebut.
 */
class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return UserProfileRules::store();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UserProfileRules::messages();
    }

    /**
     * Rapikan kelas ke label kanonik sebelum validasi agar "x-a" dan "X-A"
     * dianggap sama — persis aturan ClassLabel yang dipakai fitur kelas.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('class_name')) {
            $this->merge(['class_name' => ClassLabel::normalize($this->input('class_name'))]);
        }
    }
}
