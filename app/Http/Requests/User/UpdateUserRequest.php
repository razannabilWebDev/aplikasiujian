<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Support\ClassLabel;
use App\Support\UserProfileRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi perubahan pengguna (PRD § 2H).
 *
 * Kata sandi TIDAK diubah di sini — reset sandi punya aksi & form sendiri
 * (`resetPassword`) supaya tidak ada jalur di mana kata sandi lama ikut
 * terkirim dan ter-hash ulang tanpa disadari.
 *
 * Aturan diambil dari {@see UserProfileRules} dengan `password` dibuang,
 * persis seperti yang dilakukan importer CSV (8.3): sumbernya sama, aturan
 * `password` memang tidak berlaku untuk jalur ini.
 */
class UpdateUserRequest extends FormRequest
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
        $userId = $this->route('user')?->id;

        return UserProfileRules::withoutPassword($userId === null ? null : (int) $userId);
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
