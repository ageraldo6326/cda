<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\OperationGroupQuota;
use App\Models\OperationRequirement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationGroupQuota>
 */
class OperationGroupQuotaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operation_requirement_id' => OperationRequirement::factory(),
            'group_id' => Group::factory(),
            'required_capacity' => fake()->numberBetween(1, 20),
        ];
    }
}
