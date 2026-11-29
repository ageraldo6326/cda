<?php

namespace Database\Factories;

use App\Enums\VillaType;
use App\Models\OperationLodging;
use App\Models\OperationLodgingUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationLodgingUnit>
 */
class OperationLodgingUnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operation_lodging_id' => OperationLodging::factory(),
            'name' => fake()->unique()->bothify('Unidad ##??'),
            'type' => fake()->randomElement(VillaType::cases()),
            'capacity' => fake()->numberBetween(1, 20),
            'location' => fake()->optional()->sentence(4),
        ];
    }
}
