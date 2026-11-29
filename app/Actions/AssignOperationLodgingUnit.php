<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationLodgingAssignment;
use App\Models\OperationLodgingUnit;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AssignOperationLodgingUnit
{
    /**
     * @param  list<int|string>  $participantIds
     * @return Collection<int, OperationLodgingAssignment>
     */
    public function handle(
        Operation $operation,
        OperationLodgingUnit $unit,
        array $participantIds,
        User $operator,
    ): Collection {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make(['participant_ids' => $participantIds], [
            'participant_ids' => ['required', 'array', 'min:1', 'max:500'],
            'participant_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(OperationParticipant::class, 'id')->where('operation_id', $operation->id),
            ],
        ], [
            'participant_ids.required' => 'Selecciona al menos un miembro.',
        ])->validate();

        return DB::transaction(function () use ($operation, $unit, $validated, $operator): Collection {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'assignment' => 'No puedes distribuir miembros en un operativo cancelado.',
                ]);
            }

            $lockedUnit = OperationLodgingUnit::query()
                ->whereHas('lodging', fn ($query) => $query->where('operation_id', $lockedOperation->id))
                ->whereKey($unit->id)
                ->lockForUpdate()
                ->firstOrFail();
            $participants = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->whereKey($validated['participant_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($participants->count() !== count($validated['participant_ids'])) {
                throw ValidationException::withMessages([
                    'participant_ids' => 'Uno de los miembros no pertenece a este operativo.',
                ]);
            }

            $selectedIds = $participants->modelKeys();
            $occupiedByOthers = OperationLodgingAssignment::query()
                ->where('operation_lodging_unit_id', $lockedUnit->id)
                ->whereNotIn('operation_participant_id', $selectedIds)
                ->lockForUpdate()
                ->count();

            if ($occupiedByOthers + $participants->count() > $lockedUnit->capacity) {
                throw ValidationException::withMessages([
                    'assignment' => sprintf(
                        '%s tiene %d plazas disponibles y seleccionaste %d miembros.',
                        $lockedUnit->name,
                        max($lockedUnit->capacity - $occupiedByOthers, 0),
                        $participants->count(),
                    ),
                ]);
            }

            $assignments = collect();

            foreach ($participants as $participant) {
                $assignments->push(OperationLodgingAssignment::query()->updateOrCreate(
                    ['operation_participant_id' => $participant->id],
                    [
                        'operation_lodging_unit_id' => $lockedUnit->id,
                        'created_by_user_id' => $operator->id,
                    ],
                ));
            }

            foreach ($participants as $participant) {
                if (! $participant->requires_lodging) {
                    $participant->requires_lodging = true;
                    $participant->save();
                }
            }

            return OperationLodgingAssignment::query()
                ->whereKey($assignments->pluck('id'))
                ->with(['participant.member:id,full_name', 'unit:id,name'])
                ->orderBy('id')
                ->get();
        }, attempts: 3);
    }
}
