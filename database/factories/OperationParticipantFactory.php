<?php

namespace Database\Factories;

use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationParticipant>
 */
class OperationParticipantFactory extends Factory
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
            'operation_requirement_id' => OperationRequirement::factory(),
            'member_id' => Member::factory(),
            'group_id' => Group::factory(),
            'requires_lodging' => false,
            'registered_by_user_id' => User::factory()->operator(),
            'registered_at' => now(),
        ];
    }
}
