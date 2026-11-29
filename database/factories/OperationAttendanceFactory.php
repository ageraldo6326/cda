<?php

namespace Database\Factories;

use App\Models\OperationAttendance;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperationAttendance>
 */
class OperationAttendanceFactory extends Factory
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
            'checked_in_at' => now(),
            'checked_in_by_user_id' => User::factory()->operator(),
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'checked_out_at' => now()->addHour(),
            'checked_out_by_user_id' => $attributes['checked_in_by_user_id'],
        ]);
    }
}
