<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\Operation;
use App\Models\OperationGroupQuota;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignGroupToOperation
{
    public function __construct(
        private AddOperationParticipants $addParticipants,
        private FindOperationParticipantConflicts $findConflicts,
        private ResolveGroupMembersForOperation $resolveMembers,
    ) {}

    public function handle(Operation $operation, Group $group, User $operator): OperationGroupQuota
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        return DB::transaction(function () use ($operation, $group, $operator): OperationGroupQuota {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'group_id' => 'No puedes asignar grupos a un operativo cancelado.',
                ]);
            }

            $requirement = OperationRequirement::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedGroup = Group::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $roster = $this->resolveMembers->handle($lockedOperation, $lockedGroup, lockForUpdate: true);
            $memberships = $roster['memberships'];
            $members = $memberships->pluck('member');

            if ($members->isEmpty()) {
                throw ValidationException::withMessages([
                    'group_id' => "El grupo {$lockedGroup->name} no tiene miembros vigentes al inicio de este operativo.",
                ]);
            }

            if ($roster['coverage_errors']->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'group_id' => $roster['coverage_errors']->all(),
                ]);
            }

            if ($requirement->groupQuotas()->where('group_id', $lockedGroup->id)->exists()) {
                throw ValidationException::withMessages([
                    'group_id' => "El grupo {$lockedGroup->name} ya está asignado a este operativo.",
                ]);
            }

            $memberIds = $members->pluck('id');
            $alreadyAssigned = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->whereIn('member_id', $memberIds)
                ->with(['member:id,full_name', 'group:id,name'])
                ->lockForUpdate()
                ->get();

            if ($alreadyAssigned->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'group_id' => $alreadyAssigned->map(
                        fn (OperationParticipant $participant): string => sprintf(
                            '%s ya está asignado a este operativo mediante el grupo %s.',
                            $participant->member->full_name,
                            $participant->group->name,
                        ),
                    )->all(),
                ]);
            }

            $registeredCount = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->count();

            if ($registeredCount + $members->count() > $requirement->required_capacity) {
                throw ValidationException::withMessages([
                    'group_id' => sprintf(
                        'El grupo %s tiene %d miembros y solo quedan %d por asignar.',
                        $lockedGroup->name,
                        $members->count(),
                        max($requirement->required_capacity - $registeredCount, 0),
                    ),
                ]);
            }

            $conflicts = $this->findConflicts->handle($lockedOperation, $memberIds);

            if ($conflicts->isNotEmpty()) {
                $timezone = (string) config('hospitality.operational_timezone');

                throw ValidationException::withMessages([
                    'group_id' => $conflicts->map(
                        fn (OperationParticipant $conflict): string => sprintf(
                            '%s no está disponible: ya participa en “%s” del %s al %s.',
                            $conflict->member->full_name,
                            $conflict->operation->name,
                            $conflict->operation->planned_start_at->setTimezone($timezone)->format('d/m/Y H:i'),
                            $conflict->operation->planned_end_at->setTimezone($timezone)->format('d/m/Y H:i'),
                        ),
                    )->all(),
                ]);
            }

            $this->addParticipants->handle(
                $lockedOperation,
                $members->map(fn ($member): array => [
                    'member_id' => $member->id,
                    'group_id' => $lockedGroup->id,
                    'requires_lodging' => false,
                ])->all(),
                $operator,
            );

            return $requirement->groupQuotas()->create([
                'group_id' => $lockedGroup->id,
                'required_capacity' => $members->count(),
            ])->load('group');
        }, attempts: 3);
    }
}
