<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Akun Admin default.
 *
 * Email dibiarkan kosong karena login memakai `username`.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator Sistem',
                'email' => 'admin@ujian.local',
                'password' => Hash::make('password'),
                'role' => UserRole::Admin,
                'class_name' => null,
                'email_verified_at' => now(),
            ],
        );
    }
}
