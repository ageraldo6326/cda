<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\Member;
use App\Models\MilitaryRank;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'identification_number' => fake()->unique()->numerify('###########'),
            'phone' => fake()->phoneNumber(),
            'military_rank_id' => MilitaryRank::factory(),
            'group_id' => Group::factory(),
            'user_id' => null,
        ];
    }
}
