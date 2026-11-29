<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SetOperationParticipantsLodgingRequirement
{
    /** @param list<int|string> $participantIds */
    public function handle(Operation $operation, array $participantIds, bool $requiresLodging, User $operator): void
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make(['participant_ids' => $participantIds], [
            'participant_ids' => ['required', 'array', 'min:1', 'max:100'],
            'participant_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists(OperationParticipant::class, 'id')->where('operation_id', $operation->id),
            ],
        ])->validate();

        DB::transaction(function () use ($operation, $validated, $requiresLodging): void {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'selectedParticipantIds' => 'No puedes cambiar el hospedaje desde un operativo cancelado.',
                ]);
            }

            $participants = OperationParticipant::query()
                ->where('operation_id', $operation->id)
                ->whereKey($validated['participant_ids'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (! $requiresLodging && $participants->contains(
                fn (OperationParticipant $participant): bool => $participant->lodgingAssignment()->exists(),
            )) {
                throw ValidationException::withMessages([
                    'selectedParticipantIds' => 'No puedes quitar el hospedaje a una persona que ya tiene una plaza vinculada.',
                ]);
            }

            foreach ($participants as $participant) {
                if ($participant->requires_lodging !== $requiresLodging) {
                    $participant->requires_lodging = $requiresLodging;
                    $participant->save();
                }
            }
        }, attempts: 3);
    }
}
