<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SiswaSeeder extends Seeder
{
    public function run(): void
    {
        $siswa = [
            ['24001', 'Andi Prasetyo', 'X-A'],
            ['24002', 'Bunga Lestari', 'X-A'],
            ['24003', 'Citra Dewi', 'X-B'],
        ];

        foreach ($siswa as [$username, $name, $kelas]) {
            User::query()->updateOrCreate(
                ['username' => $username],
                [
                    'name' => $name,
                    // Siswa umumnya tidak punya email -> dikosongkan
                    'email' => null,
                    'password' => Hash::make('password'),
                    'role' => UserRole::Siswa,
                    'class_name' => $kelas,
                    'email_verified_at' => now(),
                ],
            );
        }
    }
}
