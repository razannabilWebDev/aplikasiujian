<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            // Identifier login utama adalah `username`, bukan email.
            'username' => fake()->unique()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Siswa,
            'class_name' => null,
            'is_active' => true,
            // Ikut ditulis supaya model hasil factory langsung lengkap:
            // kolom ini tidak ikut di `INSERT`, dan model yang tidak
            // di-refresh akan membacanya sebagai `null` (lihat
            // `User::mustChangePassword()`).
            'must_change_password' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
            'class_name' => null,
        ]);
    }

    public function guru(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Guru,
            'class_name' => null,
        ]);
    }

    public function siswa(string $className = 'X-A'): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Siswa,
            'class_name' => $className,
        ]);
    }

    /**
     * Akun nonaktif (PRD § 2H). Dipakai test login ditolak & laporan yang
     * tetap menampilkan nama siswa nonaktif.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Akun yang kata sandinya masih ditetapkan orang lain (tasklist 8.6):
     * hasil impor massal, akun baru buatan admin, atau hasil reset admin.
     *
     * Bawaan factory tetap `false` (lihat `definition()`), supaya seluruh
     * test lama (login, ujian, Dusk) tidak berubah sama sekali. State ini
     * hanya dipakai test yang memang menguji perilaku terkunci.
     */
    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'must_change_password' => true,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
