<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Ganti kata sandi sendiri (tasklist 8.6).
 *
 * Satu halaman untuk Admin, Guru, dan Siswa. Alasannya bukan sekadar
 * kesederhanaan: sandi yang ditetapkan orang lain (dari impor massal atau
 * dari reset admin) adalah masalah yang sama persis untuk ketiga peran, dan
 * memisahkannya menjadi tiga halaman berarti tiga tempat berbeda yang harus
 * mengingat aturan yang sama.
 *
 * Controller tetap tipis: validasi di Form Request, penulisan sandi di
 * `UserManagementService` (satu-satunya tempat yang boleh menyentuh kolom
 * `password`), dan penanganan sesi di sini.
 */
class PasswordController extends Controller
{
    public function __construct(private readonly UserManagementService $users) {}

    /**
     * Form ganti kata sandi.
     *
     * Halaman ini yang dibiarkan terbuka oleh middleware
     * `password.changed`, jadi ia harus bisa dirender baik saat pengguna
     * sedang dipaksa mengganti sandi maupun saat ia datang ke sini sendiri
     * dari sidebar.
     */
    public function edit(): View
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            // Tak mungkin terjadi (rute berada di grup `auth`), tapi
            // pengembalian tipe View tidak boleh bergantung pada harapan.
            abort(403);
        }

        return view('account.password', [
            // Sumber kebenaran untuk banner "wajib". View tidak memanggil
            // `mustChangePassword()` sendiri supaya tidak mungkin ada halaman
            // yang menampilkan banner tanpa middleware juga memaksa.
            'forced' => $user->mustChangePassword(),
            // Tujuan tombol Batal. `url()->previous()` tidak bisa dipakai:
            // Laravel menulis URL request berjalan ke sesi tepat sebelum
            // controller ini, jadi ia akan menunjuk ke halaman ini sendiri.
            'cancelUrl' => $this->homeFor($user),
        ]);
    }

    /**
     * Simpan kata sandi baru.
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();
        $plain = (string) $request->validated('password');

        $this->users->changeOwnPassword($user, $plain);

        /*
         * Sesi lain dicabut. Kalau sandi diganti karena sandi lama bocor
         * (sandi awal yang dipakai banyak akun, atau reset admin), sesi
         * yang login memakai sandi lama itu harus ikut mati, bukan hanya sesi
         * yang sedang dipakai. `logoutOtherDevices()` menulis ulang
         * `password_hash_web` di sesi sehingga remember-token lama tidak
         * berlaku lagi.
         */
        Auth::guard('web')->logoutOtherDevices($plain);

        // Cegah session fixation, sama seperti setelah login.
        $request->session()->regenerate();

        return redirect()
            ->intended($this->homeFor($user))
            ->with('success', 'Kata sandi berhasil diganti.');
    }

    /**
     * Tujuan setelah ganti sandi mengikuti peran, sama seperti setelah login.
     */
    private function homeFor(User $user): string
    {
        return $user->role === UserRole::Siswa
            ? route('student.dashboard')
            : route('dashboard');
    }
}
