<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\UserRole;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Satu-satunya sumber aturan validasi profil pengguna (tasklist 8.4 & 8.3).
 *
 * **Kenapa diekstrak dari `StoreUserRequest`:** impor massal CSV (8.3)
 * memvalidasi baris per baris, bukan lewat Form Request. Kalau aturan
 * diduplikasi di service impor, saat `class_name` atau batas panjang berubah
 * di form, impor akan diam-diam tetap memakai aturan lama — dan keduanya
 * bisa berbeda tanpa ada yang salah. Menarik keduanya ke sini membuat
 * ketidakcocokan itu mustahil terjadi.
 *
 * `class_name` wajib untuk siswa karena tanpa kelas siswa tidak akan pernah
 * tertanding oleh penandaan kelas di Bank Soal & Kelola Ujian (PRD § 2D):
 * ia bisa masuk ujian yang bukan untuknya, atau tidak menemukan ujiannya
 * sama sekali.
 */
final class UserProfileRules
{
    /**
     * Panjang minimum kata sandi — satu angka untuk semua jalur.
     *
     * Dipakai form admin, form ganti sandi mandiri, dan impor massal, supaya
     * batasnya tidak bisa berbeda di satu tempat. Nilai 6 dipertahankan dari
     * aturan yang sudah ada sejak 8.3/8.4; menaikkan ke 8 cukup mengubah
     * angka ini di sini.
     */
    public const MIN_PASSWORD_LENGTH = 6;

    /**
     * Daftar kolom CSV yang boleh dipakai.
     *
     * Sengaja TIDAK ada kolom kata sandi. Berkas CSV lebih sering dibagikan
     * (ke wali kelas, ke kepala sekolah, lewat grup pesan) daripada `.docx`,
     * dan satu kolom `password` di dalamnya berarti kredensial ikut tersebar —
     * lalu setiap akun perlu reset manual. Kata sandi ditetapkan admin sekali
     * di halaman impor, bukan per baris.
     *
     * @var array<int, string>
     */
    public const IMPORT_COLUMNS = ['name', 'username', 'role', 'class_name', 'email'];

    /**
     * Kolom yang WAJIB ada di header CSV.
     *
     * Tanpa ini, berkas dengan header `nis,nama,peran` (salah nama kolom,
     * tapi penamaan yang wajar) akan lolos parse lalu gagal di seluruh
     * barisnya dengan pesan yang tidak menjelaskan apa yang salah.
     *
     * @var array<int, string>
     */
    public const REQUIRED_IMPORT_COLUMNS = ['name', 'username', 'role'];

    /**
     * Aturan pembuatan pengguna.
     *
     * `password` ikut di sini karena form tambah memang butuh; pemanggil
     * impor membuang kunci itu lewat {@see withoutPassword()} — kata sandi
     * ditetapkan admin sekali untuk seluruh impor, bukan per baris.
     *
     * @param  bool|null  $ignoreId  ID pengguna yang sedang diubah (untuk `unique`)
     * @return array<string, mixed>
     */
    public static function store(?int $ignoreId = null): array
    {
        // Tipe kembalian adalah `Rules\Unique`, bukan `Rule`: yang terakhir
        // adalah kelas statis yang memanggilnya, bukan tipe objek hasilnya.
        $unique = static fn (string $column): Unique => Rule::unique('users', $column)->ignore($ignoreId);

        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', $unique('username')],
            'email' => ['nullable', 'email', 'max:150', $unique('email')],
            'role' => ['required', Rule::in(UserRole::values())],
            'class_name' => [
                'nullable',
                'string',
                'max:'.ClassLabel::MAX_LENGTH,
                'required_if:role,'.UserRole::Siswa->value,
            ],
            // Kata sandi awal ditetapkan admin; minimal 6 karakter.
            'password' => ['required', 'string', 'min:'.self::MIN_PASSWORD_LENGTH, 'confirmed'],
        ];
    }

    /**
     * Aturan yang sama tanpa `password` — untuk impor CSV, di mana kata sandi
     * bukan data baris.
     *
     * @return array<string, mixed>
     */
    public static function withoutPassword(?int $ignoreId = null): array
    {
        $rules = self::store($ignoreId);

        unset($rules['password']);

        return $rules;
    }

    /**
     * Aturan penggantian kata sandi mandiri (tasklist 8.6).
     *
     * **Kenapa `current_password` dan bukan `Hash::check()` manual.** Rule
     * bawaan Laravel itu membandingkan langsung dengan hash pada pengguna yang
     * sedang login, jadi hashing-nya harus sama dengan `cast('hashed')` di
     * model. Menulis `Hash::check()` sendiri di controller berarti ada dua
     * tempat yang harus remember aturan itu, dan begitu salah satu berubah
     * (bcrypt → argon, cost/hash berbeda) satu jalur diam-diam berhenti
     * menerima sandi lama yang sebenarnya masih benar.
     *
     * **Kenapa `different:current_password`.** Tanpa itu siswa bisa "mengganti"
     * kata sandi dengan mengetik ulang sandi yang sama persis — setelah masuk,
     * flag `must_change_password` tetap turun dan middleware melepas,
     * padahal sandinya masih sandi bersama milik 500 orang. Form sudah diisi,
     * langkah sudah "selesai", dan lubang yang seharusnya tertutup tetap
     * terbuka. Menolaknya di sini satu-satunya tempat yang bisa menutupnya.
     *
     * @return array<string, mixed>
     */
    public static function changePassword(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [
                'required',
                'string',
                'min:'.self::MIN_PASSWORD_LENGTH,
                'confirmed',
                'different:current_password',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Nama pengguna wajib diisi.',
            'name.max' => 'Nama pengguna maksimal 100 karakter.',
            'username.required' => 'NIS/NIP wajib diisi.',
            'username.max' => 'NIS/NIP maksimal 50 karakter.',
            'username.unique' => 'NIS/NIP ini sudah dipakai pengguna lain.',
            'email.email' => 'Format email tidak sah.',
            'email.max' => 'Email maksimal 150 karakter.',
            'email.unique' => 'Email ini sudah dipakai pengguna lain.',
            'role.required' => 'Peran wajib dipilih.',
            'role.in' => 'Peran tidak dikenali.',
            'class_name.required_if' => 'Kelas wajib diisi untuk pengguna dengan peran Siswa.',
            'class_name.max' => 'Nama kelas maksimal '.ClassLabel::MAX_LENGTH.' karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal '.self::MIN_PASSWORD_LENGTH.' karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.different' => 'Kata sandi baru harus berbeda dari kata sandi sekarang.',
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak cocok dengan data kami.',
        ];
    }
}
