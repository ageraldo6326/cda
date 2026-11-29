<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveGroupFromOperation
{
    public function handle(Operation $operation, Group $group, User $operator): void
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        DB::transaction(function () use ($operation, $group): void {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'group_id' => 'Las asignaciones de un operativo cancelado se conservan como historial.',
                ]);
            }

            $requirement = OperationRequirement::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->firstOrFail();
            $quota = $requirement->groupQuotas()
                ->where('group_id', $group->id)
                ->lockForUpdate()
                ->first();

            if ($quota === null) {
                throw ValidationException::withMessages([
                    'group_id' => "El grupo {$group->name} no está asignado a este operativo.",
                ]);
            }

            $participantsQuery = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->where('group_id', $group->id)
                ->lockForUpdate();
            $hasStarted = (clone $participantsQuery)
                ->where(function (Builder $query): void {
                    $query->whereNotNull('no_show_at')
                        ->orWhereHas('attendances')
                        ->orWhereHas('attendanceEvents')
                        ->orWhereHas('lodgingAssignment');
                })
                ->exists();

            if ($hasStarted) {
                throw ValidationException::withMessages([
                    'group_id' => "El grupo {$group->name} ya tiene asistencia o hospedaje registrado y no puede retirarse.",
                ]);
            }

            $participants = $participantsQuery->get();

            foreach ($participants as $participant) {
                $participant->delete();
            }

            $quota->delete();
        }, attempts: 3);
    }
}
