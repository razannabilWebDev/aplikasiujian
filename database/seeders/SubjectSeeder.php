<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;

class SubjectSeeder extends Seeder
{
    public function run(): void
    {
        $subjects = [
            ['Matematika', 'MTK', 'Pelajaran Matematika SMA'],
            ['Bahasa Indonesia', 'BID', 'Pelajaran Bahasa dan Sastra'],
            ['Fisika', 'FIS', 'Pelajaran Fisika SMA'],
        ];

        foreach ($subjects as [$name, $code, $description]) {
            Subject::query()->updateOrCreate(
                ['code' => $code],
                ['name' => $name, 'description' => $description],
            );
        }
    }
}
