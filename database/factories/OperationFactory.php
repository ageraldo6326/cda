<?php

namespace Database\Factories;

use App\Models\Operation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Operation>
 */
class OperationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(3),
            'reason' => fake()->sentence(),
            'location' => fake()->city(),
            'planned_start_at' => now()->addDay()->startOfHour(),
            'planned_end_at' => now()->addDays(2)->startOfHour(),
            'created_by_user_id' => User::factory()->operator(),
        ];
    }
}
