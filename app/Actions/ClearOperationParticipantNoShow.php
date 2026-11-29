<?php

namespace App\Actions;

use App\Enums\OperationAttendanceEventType;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ClearOperationParticipantNoShow
{
    public function handle(OperationParticipant $participant, User $operator): OperationParticipant
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        return DB::transaction(function () use ($participant, $operator): OperationParticipant {
            $lockedParticipant = OperationParticipant::query()
                ->whereKey($participant->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedParticipant->no_show_at === null) {
                return $lockedParticipant;
            }

            $occurredAt = now();
            $lockedParticipant->update([
                'no_show_at' => null,
                'no_show_by_user_id' => null,
            ]);
            $lockedParticipant->attendanceEvents()->create([
                'type' => OperationAttendanceEventType::NoShowCleared,
                'occurred_at' => $occurredAt,
                'recorded_by_user_id' => $operator->id,
            ]);

            return $lockedParticipant->refresh();
        }, attempts: 3);
    }
}
