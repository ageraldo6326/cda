<?php

namespace Database\Factories;

use App\Enums\OperationAttendanceEventType;
use App\Models\OperationAttendanceEvent;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationAttendanceEvent>
 */
class OperationAttendanceEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operation_participant_id' => OperationParticipant::factory(),
            'type' => OperationAttendanceEventType::NoShowMarked,
            'occurred_at' => now(),
            'recorded_by_user_id' => User::factory()->operator(),
        ];
    }
}
