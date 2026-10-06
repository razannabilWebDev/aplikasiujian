<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Support\UserProfileRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Form request ganti kata sandi mandiri (tasklist 8.6).
 *
 * **Kenapa `authorize()` selalu benar.** Rutenya tidak punya parameter
 * pengguna — `/account/password` selalu menyangkut `$request->user()` yang
 * sedang login. Otorisasi di sini adalah "kamu hanya boleh mengubah sandimu
 * sendiri", dan itu otomatis terpenuhi karena tidak ada jalur untuk menulis
 * `users.id` dari formulir. Menulis ability `update` di `UserPolicy` untuk
 * kasus ini justru membukaoseconds jalan: policy itu mengizinkan admin
 * menyunting akun orang lain, sementara halaman ini sama sekali tidak punya
 * kemampuan menyentuh akun orang lain.
 *
 * Aturan `current_password` membandingkan hash di server terhadap hash pada
 * `$request->user()` — lihat {@see UserProfileRules::changePassword()}.
 */
class ChangePasswordRequest extends FormRequest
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
        return UserProfileRules::changePassword();
    }

    /**
     * Pesan diambil dari sumber yang sama dengan form admin, supaya
     * "konfirmasi tidak cocok" berarti hal yang persis sama di dua tempat.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return UserProfileRules::messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => 'kata sandi saat ini',
            'password' => 'kata sandi baru',
        ];
    }
}
