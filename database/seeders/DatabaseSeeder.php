<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Data awal aplikasi.
 *
 * Akun demo:
 *   admin  / password  -> Administrator
 *   guru   / password  -> Guru
 *   siswa  / password  -> Siswa
 *   24001  / password  -> Siswa contoh (Andi Prasetyo, X-A)
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            GuruSeeder::class,
            SiswaSeeder::class,
            SubjectSeeder::class,
            // Harus setelah GuruSeeder + SubjectSeeder: ExamSeeder
            // mengambil user "guru" dan subject MTK/FIS dari keduanya.
            ExamSeeder::class,
        ]);
    }
}
