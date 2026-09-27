<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Question>
 */
class QuestionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $options = [
            'A' => fake()->sentence(4),
            'B' => fake()->sentence(4),
            'C' => fake()->sentence(4),
            'D' => fake()->sentence(4),
        ];

        return [
            'subject_id' => Subject::factory(),
            'created_by' => User::factory()->guru(),
            'type' => QuestionType::MultipleChoice,
            'text' => fake()->sentence(12),
            'image_path' => null,
            'options_json' => $options,
            'correct_answer' => fake()->randomElement(array_keys($options)),
            'category' => fake()->randomElement(['Bab 1', 'Bab 2', 'Bab 3']),
            'default_points' => 1,
        ];
    }

    public function essay(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => QuestionType::Essay,
            'options_json' => null,
            'correct_answer' => null,
        ]);
    }
}
