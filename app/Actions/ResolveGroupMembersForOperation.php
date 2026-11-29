<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Operation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ResolveGroupMembersForOperation
{
    /**
     * @return array{
     *   memberships: Collection<int, GroupMembership>,
     *   coverage_errors: Collection<int, string>
     * }
     */
    public function handle(Operation $operation, Group $group, bool $lockForUpdate = false): array
    {
        $timezone = (string) config('hospitality.operational_timezone');
        $startsOn = $operation->planned_start_at->setTimezone($timezone)->toDateString();
        $endsOn = $operation->planned_end_at->setTimezone($timezone)->toDateString();
        $query = GroupMembership::query()
            ->where('group_id', $group->id)
            ->where('starts_on', '<=', $startsOn.' 23:59:59')
            ->where(function (Builder $query) use ($startsOn): void {
                $query->whereNull('ends_on')->orWhere('ends_on', '>=', $startsOn.' 00:00:00');
            })
            ->with(['member.militaryRank:id,name'])
            ->orderBy('member_id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        $memberships = $query->get()->toBase();
        $coverageErrors = $memberships
            ->filter(fn (GroupMembership $membership): bool => $membership->ends_on !== null && $membership->ends_on->toDateString() < $endsOn)
            ->map(fn (GroupMembership $membership): string => sprintf(
                '%s pertenece al grupo solo hasta el %s y el operativo termina el %s.',
                $membership->member->full_name,
                $membership->ends_on->format('d/m/Y'),
                $operation->planned_end_at->setTimezone($timezone)->format('d/m/Y H:i'),
            ))
            ->values();

        return [
            'memberships' => $memberships,
            'coverage_errors' => $coverageErrors,
        ];
    }
}
