<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Exam>
 */
class ExamFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now()->addHour();

        return [
            'subject_id' => Subject::factory(),
            'created_by' => User::factory()->guru(),
            'title' => 'Ulangan Harian '.fake()->randomElement(['Matematika', 'Fisika', 'Kimia']),
            'description' => fake()->sentence(10),
            'duration_minutes' => 90,
            'start_time' => $start,
            'end_time' => $start->copy()->addDays(1),
            'token' => Str::upper(Str::random(6)),
            'max_violations' => 3,
            'random_questions' => false,
            'random_options' => false,
            'show_score' => true,
            'status' => ExamStatus::Scheduled,
        ];
    }

    public function ongoing(): static
    {
        return $this->state(fn (array $attributes) => [
            'start_time' => now()->subHour(),
            'end_time' => now()->addHour(),
            'status' => ExamStatus::Ongoing,
        ]);
    }
}
