<?php

namespace App\Actions;

use App\Models\OperationAttendance;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckOutOperationParticipant
{
    public function handle(OperationParticipant $participant, User $operator): OperationAttendance
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        return DB::transaction(function () use ($participant, $operator): OperationAttendance {
            $lockedParticipant = OperationParticipant::query()
                ->whereKey($participant->id)
                ->lockForUpdate()
                ->firstOrFail();
            $latestAttendance = OperationAttendance::query()
                ->where('operation_participant_id', $lockedParticipant->id)
                ->latest('checked_in_at')
                ->lockForUpdate()
                ->first();

            if (! $latestAttendance instanceof OperationAttendance) {
                throw ValidationException::withMessages([
                    'participant' => 'Esta persona todavía no tiene una entrada registrada.',
                ]);
            }

            if ($latestAttendance->checked_out_at !== null) {
                return $latestAttendance;
            }

            $latestAttendance->update([
                'checked_out_at' => now(),
                'checked_out_by_user_id' => $operator->id,
            ]);

            return $latestAttendance->refresh();
        }, attempts: 3);
    }
}
