<?php

namespace Database\Factories;

use App\Enums\OperationRequirementSource;
use App\Models\Operation;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationRequirement>
 */
class OperationRequirementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operation_id' => Operation::factory(),
            'source' => OperationRequirementSource::Internal,
            'requester_name' => fake()->company(),
            'required_capacity' => fake()->numberBetween(1, 500),
            'registered_by_user_id' => User::factory()->operator(),
            'registered_at' => now(),
        ];
    }
}
