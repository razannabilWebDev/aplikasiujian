<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ViolationType;
use App\Models\ExamSession;
use App\Models\Violation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Violation>
 */
class ViolationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'session_id' => ExamSession::factory(),
            'violation_type' => fake()->randomElement(ViolationType::cases()),
            'description' => fake()->sentence(6),
            'occurred_at' => now(),
            'ip_address' => fake()->ipv4(),
        ];
    }
}
