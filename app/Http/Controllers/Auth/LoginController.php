<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * @throws ValidationException
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // Cegah session fixation: id sesi di-regenerate setelah login berhasil.
        $request->session()->regenerate();

        /*
         * Akun yang sandinya ditetapkan orang lain (hasil impor massal, atau
         * reset oleh admin) langsung diarahkan ke form ganti kata sandi.
         *
         * `intended` sengaja dilewati di cabang ini: memakainya akan
         * Menghabiskan URL `intended` yang tersimpan, lalu middleware
         * `password.changed` memantulkan siswa ke form ganti sandi — dua
         * redirect untuk hal yang sama. Isi `intended` tetap utuh di sini,
         * jadi siswa otomatis melanjutkan ke halaman yang tadi dituju begitu
         * sandinya diganti.
         */
        $user = $request->user();

        if ($user instanceof User && $user->mustChangePassword()) {
            return redirect()
                ->route('account.password.edit')
                ->with('warning', 'Ganti kata sandi Anda terlebih dahulu sebelum memakai sistem.');
        }

        return redirect()->to($this->homeFor($request));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Tujuan setelah login bergantung pada peran pengguna.
     */
    private function homeFor(Request $request): string
    {
        $user = $request->user();

        // Menggunakan string value dari Enum atau helper
        $role = $user->role instanceof UserRole ? $user->role->value : $user->role;

        return $role === 'siswa'
            ? route('student.dashboard')
            : route('dashboard');
    }
}
