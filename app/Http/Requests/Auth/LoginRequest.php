<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Validasi & proses autentikasi (identifier = `username` / NIS-NIP).
 *
 * Rate limiting dikunci pada kombinasi username + IP supaya satu penyerang
 * tidak bisa mengunci akun siswa lain dari IP berbeda, dan sebaliknya.
 */
class LoginRequest extends FormRequest
{
    /** Maksimal percobaan gagal sebelum dikunci sementara. */
    private const MAX_ATTEMPTS = 5;

    /** Lama penguncian dalam detik. */
    private const DECAY_SECONDS = 60;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'username.required' => 'NIS/NIP wajib diisi.',
            'username.max' => 'NIS/NIP maksimal 50 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (! Auth::attempt($this->only('username', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'username' => 'NIS/NIP atau kata sandi tidak cocok dengan data kami.',
            ]);
        }

        /*
         * Akun nonaktif (PRD § 2H). Ditolak SETELAH kredensial terbukti benar
         * dan sesi login dicabut kembali: `attempt()` sudah menulis sesi, jadi
         * `Auth::logout()` wajib dipanggil sebelum melempar error.
         *
         * Pesannya sengaja berbeda dari "kata sandi salah" supaya pengguna
         * yang dinonaktifkan tahu harus menghubungi administrator, bukan
         * mengira lupa sandi. Trade-off ini diterima karena NIS/NIP bukan
         * rahasia — daftar siswa memang dibagikan ke kelas.
         */
        $user = Auth::user();

        if ($user instanceof User && ! $user->isActive()) {
            Auth::guard('web')->logout();

            RateLimiter::hit($this->throttleKey(), self::DECAY_SECONDS);

            throw ValidationException::withMessages([
                'username' => 'Akun ini dinonaktifkan. Hubungi administrator.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'username' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('username')).'|'.$this->ip());
    }
}
