<?php

namespace App\Actions;

use App\Enums\OperationAttendanceEventType;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkOperationParticipantNoShow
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
                    'participant' => 'No puedes registrar inasistencias en un operativo cancelado.',
                ]);
            }

            if ($lockedParticipant->no_show_at !== null) {
                return $lockedParticipant;
            }

            if (now()->lessThan($lockedParticipant->operation->planned_start_at)) {
                throw ValidationException::withMessages([
                    'participant' => 'La inasistencia solo puede registrarse después de la hora prevista de presentación.',
                ]);
            }

            if ($lockedParticipant->attendances()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'participant' => 'No se puede marcar inasistencia porque esta persona ya asistió al operativo.',
                ]);
            }

            $occurredAt = now();
            $lockedParticipant->update([
                'no_show_at' => $occurredAt,
                'no_show_by_user_id' => $operator->id,
            ]);
            $lockedParticipant->attendanceEvents()->create([
                'type' => OperationAttendanceEventType::NoShowMarked,
                'occurred_at' => $occurredAt,
                'recorded_by_user_id' => $operator->id,
            ]);

            return $lockedParticipant->refresh();
        }, attempts: 3);
    }
}
