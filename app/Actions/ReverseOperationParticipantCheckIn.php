<?php

namespace App\Actions;

use App\Enums\OperationAttendanceEventType;
use App\Models\OperationAttendance;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReverseOperationParticipantCheckIn
{
    public function handle(OperationParticipant $participant, User $operator): OperationParticipant
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        return DB::transaction(function () use ($participant, $operator): OperationParticipant {
            $lockedParticipant = OperationParticipant::query()
                ->with('operation')
                ->whereKey($participant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedParticipant->operation->isCancelled()) {
                throw ValidationException::withMessages([
                    'participant' => 'No puedes corregir entradas en un operativo cancelado.',
                ]);
            }

            $openAttendance = OperationAttendance::query()
                ->where('operation_participant_id', $lockedParticipant->id)
                ->whereNull('checked_out_at')
                ->lockForUpdate()
                ->first();

            if (! $openAttendance instanceof OperationAttendance) {
                throw ValidationException::withMessages([
                    'participant' => 'Esta persona no tiene un check-in activo para revertir.',
                ]);
            }

            $lockedParticipant->attendanceEvents()->create([
                'type' => OperationAttendanceEventType::CheckInRecorded,
                'occurred_at' => $openAttendance->checked_in_at,
                'recorded_by_user_id' => $openAttendance->checked_in_by_user_id,
            ]);
            $lockedParticipant->attendanceEvents()->create([
                'type' => OperationAttendanceEventType::CheckInReversed,
                'occurred_at' => now(),
                'recorded_by_user_id' => $operator->id,
            ]);
            $openAttendance->delete();

            return $lockedParticipant->refresh();
        }, attempts: 3);
    }
}
