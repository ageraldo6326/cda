<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AddOperationParticipants
{
    public function __construct(private FindOperationParticipantConflicts $findConflicts) {}

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return Collection<int, OperationParticipant>
     */
    public function handle(Operation $operation, array $rows, User $operator): Collection
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make(['rows' => $rows], [
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'rows.*' => ['array:member_id,group_id,requires_lodging'],
            'rows.*.member_id' => ['required', 'integer', 'distinct', Rule::exists(Member::class, 'id')],
            'rows.*.group_id' => ['sometimes', 'required', 'integer', Rule::exists(Group::class, 'id')],
            'rows.*.requires_lodging' => ['required', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($operation, $validated, $operator): Collection {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'rows' => 'No puedes agregar miembros a un operativo cancelado.',
                ]);
            }

            $requirement = OperationRequirement::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->firstOrFail();
            $memberIds = collect($validated['rows'])->pluck('member_id')->map(fn (mixed $id): int => (int) $id);
            $members = Member::query()->whereKey($memberIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($members->count() !== $memberIds->count()) {
                throw ValidationException::withMessages(['rows' => 'Una de las personas ya no está disponible.']);
            }

            $existingMemberIds = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->whereIn('member_id', $memberIds)
                ->lockForUpdate()
                ->pluck('member_id');
            $newMemberIds = $memberIds->diff($existingMemberIds);
            $registeredCount = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->count();

            if ($registeredCount + $newMemberIds->count() > $requirement->required_capacity) {
                throw ValidationException::withMessages([
                    'rows' => sprintf(
                        'La asignación supera el total requerido de %d miembros. Quedan %d cupos disponibles.',
                        $requirement->required_capacity,
                        max($requirement->required_capacity - $registeredCount, 0),
                    ),
                ]);
            }

            $conflicts = $this->findConflicts->handle($lockedOperation, $newMemberIds);

            if ($conflicts->isNotEmpty()) {
                $timezone = (string) config('hospitality.operational_timezone');
                $rowIndexes = collect($validated['rows'])->mapWithKeys(
                    fn (array $row, int $index): array => [(int) $row['member_id'] => $index],
                );
                $messages = [];

                foreach ($conflicts as $conflict) {
                    $messages['rows.'.$rowIndexes->get($conflict->member_id).'.member_id'][] = sprintf(
                        '%s no está disponible: ya participa en “%s” del %s al %s.',
                        $conflict->member->full_name,
                        $conflict->operation->name,
                        $conflict->operation->planned_start_at->setTimezone($timezone)->format('d/m/Y H:i'),
                        $conflict->operation->planned_end_at->setTimezone($timezone)->format('d/m/Y H:i'),
                    );
                }

                throw ValidationException::withMessages($messages);
            }

            $participants = collect();

            foreach ($validated['rows'] as $row) {
                $member = $members->get((int) $row['member_id']);
                $participant = OperationParticipant::query()->firstOrCreate(
                    ['operation_id' => $lockedOperation->id, 'member_id' => $member->id],
                    [
                        'operation_requirement_id' => $requirement->id,
                        'group_id' => (int) ($row['group_id'] ?? $member->group_id),
                        'requires_lodging' => $row['requires_lodging'],
                        'registered_by_user_id' => $operator->id,
                        'registered_at' => now(),
                    ],
                );
                $participants->push($participant);
            }

            return OperationParticipant::query()
                ->whereKey($participants->pluck('id'))
                ->with(['member.militaryRank', 'group'])
                ->orderBy('id')
                ->get();
        }, attempts: 3);
    }
}
