<?php

namespace Database\Factories;

use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationLodging>
 */
class OperationLodgingFactory extends Factory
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
            'name' => fake()->company().' - alojamiento operativo',
            'address' => fake()->address(),
            'created_by_user_id' => User::factory()->operator(),
        ];
    }
}
