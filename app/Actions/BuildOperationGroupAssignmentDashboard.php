<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\Operation;
use App\Models\OperationParticipant;
use Illuminate\Support\Collection;

class BuildOperationGroupAssignmentDashboard
{
    public function __construct(
        private FindOperationParticipantConflicts $findConflicts,
        private ResolveGroupMembersForOperation $resolveMembers,
    ) {}

    /**
     * @return array{
     *     operation: Operation,
     *     required: int,
     *     assigned: int,
     *     remaining: int,
     *     is_complete: bool,
     *     assigned_groups: Collection<int, array<string, mixed>>,
     *     group_options: Collection<int, array<string, mixed>>
     * }
     */
    public function handle(Operation $operation): array
    {
        $operation->load([
            'requirement.groupQuotas.group:id,name',
            'participants.member:id,full_name',
            'participants.group:id,name',
        ]);
        $groups = Group::query()->orderBy('name')->get()->toBase();
        $assignedGroupIds = $operation->requirement->groupQuotas->pluck('group_id')->toBase();
        $rosters = $groups->mapWithKeys(fn (Group $group): array => [
            $group->id => $this->resolveMembers->handle($operation, $group),
        ]);
        $unassignedMemberIds = $groups->whereNotIn('id', $assignedGroupIds)
            ->flatMap(fn (Group $group) => $rosters->get($group->id)['memberships']->pluck('member_id'))
            ->unique()
            ->values();
        $externalConflicts = $this->findConflicts->handle($operation, $unassignedMemberIds)->groupBy('member_id');
        $currentParticipants = $operation->participants->keyBy('member_id');
        $assigned = $operation->participants->count();
        $required = $operation->requirement->required_capacity;
        $remaining = max($required - $assigned, 0);
        $timezone = (string) config('hospitality.operational_timezone');

        $groupOptions = $groups->map(function (Group $group) use (
            $assignedGroupIds,
            $currentParticipants,
            $externalConflicts,
            $remaining,
            $rosters,
            $timezone,
        ): array {
            $isAssigned = $assignedGroupIds->contains($group->id);
            $roster = $rosters->get($group->id);
            $memberships = $roster['memberships'];
            $conflictMessages = $roster['coverage_errors'];

            if (! $isAssigned) {
                foreach ($memberships as $membership) {
                    $member = $membership->member;
                    $currentParticipant = $currentParticipants->get($member->id);

                    if ($currentParticipant instanceof OperationParticipant) {
                        $conflictMessages->push(sprintf(
                            '%s ya forma parte de este operativo mediante el grupo %s.',
                            $member->full_name,
                            $currentParticipant->group->name,
                        ));
                    }

                    foreach ($externalConflicts->get($member->id, collect()) as $conflict) {
                        $conflictMessages->push(sprintf(
                            '%s ya participa en “%s” del %s al %s.',
                            $member->full_name,
                            $conflict->operation->name,
                            $conflict->operation->planned_start_at->setTimezone($timezone)->format('d/m/Y H:i'),
                            $conflict->operation->planned_end_at->setTimezone($timezone)->format('d/m/Y H:i'),
                        ));
                    }
                }
            }

            return [
                'group' => $group,
                'is_assigned' => $isAssigned,
                'member_count' => $memberships->count(),
                'conflicts' => $conflictMessages->unique()->values(),
                'exceeds_remaining' => ! $isAssigned && $memberships->count() > $remaining,
                'can_assign' => ! $isAssigned
                    && $memberships->isNotEmpty()
                    && $memberships->count() <= $remaining
                    && $conflictMessages->isEmpty(),
            ];
        });

        $assignedGroups = $operation->requirement->groupQuotas->map(function ($quota) use ($operation): array {
            return [
                'group' => $quota->group,
                'assigned_capacity' => $operation->participants->where('group_id', $quota->group_id)->count(),
                'snapshot_capacity' => $quota->required_capacity,
            ];
        });

        return [
            'operation' => $operation,
            'required' => $required,
            'assigned' => $assigned,
            'remaining' => $remaining,
            'is_complete' => $assigned === $required,
            'assigned_groups' => $assignedGroups,
            'group_options' => $groupOptions,
        ];
    }
}
