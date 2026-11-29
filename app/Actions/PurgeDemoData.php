<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\MilitaryRank;
use App\Models\Operation;
use Illuminate\Support\Facades\DB;

final class PurgeDemoData
{
    /** @return array{operations: int, memberships: int, members: int, groups: int, military_ranks: int} */
    public function execute(): array
    {
        return DB::transaction(function (): array {
            $operations = Operation::query()->where('is_demo', true)->get();

            foreach ($operations as $operation) {
                $operation->delete();
            }

            $demoMemberIds = Member::query()->where('is_demo', true)->pluck('id');
            $memberships = GroupMembership::query()->whereIn('member_id', $demoMemberIds)->get();

            foreach ($memberships as $membership) {
                $membership->delete();
            }

            $members = Member::query()
                ->whereKey($demoMemberIds)
                ->whereDoesntHave('operationParticipants')
                ->get();

            foreach ($members as $member) {
                $member->delete();
            }

            $groups = Group::query()
                ->where('is_demo', true)
                ->whereDoesntHave('members')
                ->whereDoesntHave('operationGroupQuotas')
                ->whereDoesntHave('operationParticipants')
                ->get();

            foreach ($groups as $group) {
                $group->delete();
            }

            $militaryRanks = MilitaryRank::query()
                ->where('is_demo', true)
                ->whereDoesntHave('members')
                ->get();

            foreach ($militaryRanks as $militaryRank) {
                $militaryRank->delete();
            }

            return [
                'operations' => $operations->count(),
                'memberships' => $memberships->count(),
                'members' => $members->count(),
                'groups' => $groups->count(),
                'military_ranks' => $militaryRanks->count(),
            ];
        });
    }
}
