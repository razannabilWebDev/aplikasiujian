<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SessionStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExamSession>
 */
class ExamSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = now();

        return [
            'exam_id' => Exam::factory(),
            'user_id' => User::factory()->siswa(),
            'start_time' => $start,
            'deadline' => $start->copy()->addMinutes(90),
            'submit_time' => null,
            'status' => SessionStatus::Ongoing,
            'score' => null,
            'max_score' => null,
            'violation_count' => 0,
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SessionStatus::Submitted,
            'submit_time' => now(),
            'score' => 75.00,
            'max_score' => 100.00,
        ]);
    }
}
