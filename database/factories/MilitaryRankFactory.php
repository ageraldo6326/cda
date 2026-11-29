<?php

namespace Database\Factories;

use App\Models\MilitaryRank;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MilitaryRank>
 */
class MilitaryRankFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->numerify('Rango ###'),
        ];
    }
}
