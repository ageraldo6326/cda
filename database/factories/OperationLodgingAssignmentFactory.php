<?php

namespace Database\Factories;

use App\Models\OperationLodgingAssignment;
use App\Models\OperationLodgingUnit;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationLodgingAssignment>
 */
class OperationLodgingAssignmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operation_lodging_unit_id' => OperationLodgingUnit::factory(),
            'operation_participant_id' => OperationParticipant::factory(),
            'created_by_user_id' => User::factory()->operator(),
        ];
    }
}
