<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Halaman "Lupa kata sandi?" (tasklist 8.6).
 *
 * Hanya satu halaman penjelasan, tanpa form dan tanpa email. Dua jalur
 * pemulihan yang lazim dipakai di aplikasi lain sama-sama tidak bisa dipakai
 * di sini:
 *
 *  - Tautan lewat email butuh alamat email yang bisa jadi tujuan kiriman.
 *    Pada impor
 *    massal kolom email sengaja tidak ada di CSV
 *    (`UserProfileRules::IMPORT_COLUMNS`), jadi sebagian besar akun siswa
 *    memang tidak punya email. Ditambah `MAIL_MAILER=log` dan aturan proyek
 *    yang melarang mengubah `.env`, tautannya hanya akan muncul di
 *    `storage/logs/laravel.log`.
 *  - Verifikasi sendiri (NIS + data pribadi) butuh data yang tidak ada di
 *    skema: tanggal lahir atau nomor induk. Menambahkannya berarti mengubah
 *    impor CSV dan menambah satu permukaan baru yang bisa salah.
 *
 * Yang tersisa adalah jalur yang memang dipakai di sekolah: wali kelas atau
 * administrator me-reset kata sandi lewat menu Kelola Pengguna, lalu siswa
 * masuk dan wajib menggantinya sendiri. Reset admin tanpa langkah berikutnya
 * tidak berarti apa-apa, dan itulah alasan `must_change_password` ada.
 *
 * Tidak ada input apa pun di halaman ini, dan itu pilihan sadar. Form
 * "NIS/NIP + email" yang diam-diam mencari tahu apakah sebuah akun ada adalah
 * enumeration: pesan berbeda untuk akun yang ada dan yang tidak ada sudah cukup
 * untuk memetakan siapa yang punya akun di sekolah. Halaman yang hanya
 * menjelaskan jalur resmi tidak bisa membocorkan apa pun.
 */
class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }
}
