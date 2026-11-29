<?php

namespace App\Actions;

use App\Models\OperationAttendance;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckInOperationParticipant
{
    public function handle(OperationParticipant $participant, User $operator): OperationAttendance
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        return DB::transaction(function () use ($participant, $operator): OperationAttendance {
            $lockedParticipant = OperationParticipant::query()
                ->with('operation')
                ->whereKey($participant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedParticipant->operation->isCancelled()) {
                throw ValidationException::withMessages([
                    'participant' => 'No puedes registrar entradas en un operativo cancelado.',
                ]);
            }

            if ($lockedParticipant->no_show_at !== null) {
                throw ValidationException::withMessages([
                    'participant' => 'Corrige primero la inasistencia antes de registrar la entrada.',
                ]);
            }

            $openAttendance = OperationAttendance::query()
                ->where('operation_participant_id', $lockedParticipant->id)
                ->whereNull('checked_out_at')
                ->lockForUpdate()
                ->first();

            if ($openAttendance instanceof OperationAttendance) {
                return $openAttendance;
            }

            return $lockedParticipant->attendances()->create([
                'checked_in_at' => now(),
                'checked_in_by_user_id' => $operator->id,
            ]);
        }, attempts: 3);
    }
}
