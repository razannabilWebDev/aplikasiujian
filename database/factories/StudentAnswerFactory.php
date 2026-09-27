<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ExamSession;
use App\Models\Question;
use App\Models\StudentAnswer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentAnswer>
 */
class StudentAnswerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_id' => ExamSession::factory(),
            'question_id' => Question::factory(),
            'answer' => fake()->randomElement(['A', 'B', 'C', 'D']),
            'is_doubtful' => false,
            'is_correct' => null,
            'score' => null,
            'position' => fake()->numberBetween(1, 50),
            'option_map' => null,
        ];
    }

    public function doubtful(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_doubtful' => true,
        ]);
    }
}
