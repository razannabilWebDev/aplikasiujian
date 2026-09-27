<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class GuruSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['username' => 'guru'],
            [
                'name' => 'Budi Santoso, S.Pd.',
                'email' => 'guru@ujian.local',
                'password' => Hash::make('password'),
                'role' => UserRole::Guru,
                'class_name' => null,
                'email_verified_at' => now(),
            ],
        );
    }
}
