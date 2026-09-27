<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->randomElement([
            'Matematika', 'Fisika', 'Kimia', 'Biologi', 'Bahasa Indonesia',
            'Bahasa Inggris', 'Sejarah', 'Geografi', 'Ekonomi', 'Sosiologi',
        ]).' '.fake()->unique()->numberBetween(100, 999);

        return [
            'name' => $name,
            'code' => Str::upper(Str::substr(Str::slug($name), 0, 3)).fake()->unique()->numberBetween(1, 99),
            'description' => fake()->sentence(),
        ];
    }
}
