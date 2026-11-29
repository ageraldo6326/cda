<?php

namespace App\Actions;

use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveGroupMembership
{
    public function handle(GroupMembership $membership, User $operator): void
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        DB::transaction(function () use ($membership): void {
            $lockedMembership = GroupMembership::query()
                ->with(['group:id,name', 'member:id,full_name'])
                ->whereKey($membership->id)
                ->lockForUpdate()
                ->firstOrFail();

            $assignedParticipant = OperationParticipant::query()
                ->with('operation:id,name,planned_start_at,planned_end_at')
                ->where('member_id', $lockedMembership->member_id)
                ->where('group_id', $lockedMembership->group_id)
                ->whereHas('operation', function (Builder $query) use ($lockedMembership): void {
                    $query->whereNull('cancelled_at')
                        ->whereDate('planned_end_at', '>=', $lockedMembership->starts_on);

                    if ($lockedMembership->ends_on !== null) {
                        $query->whereDate('planned_start_at', '<=', $lockedMembership->ends_on);
                    }
                })
                ->lockForUpdate()
                ->first();

            if ($assignedParticipant instanceof OperationParticipant) {
                throw ValidationException::withMessages([
                    'membershipRemoval' => sprintf(
                        'No puedes retirar a %s porque esta vigencia respalda el operativo “%s”.',
                        $lockedMembership->member->full_name,
                        $assignedParticipant->operation->name,
                    ),
                ]);
            }

            $member = Member::query()->whereKey($lockedMembership->member_id)->lockForUpdate()->firstOrFail();
            $lockedMembership->delete();

            $currentMembership = GroupMembership::query()
                ->where('member_id', $member->id)
                ->whereDate('starts_on', '<=', now()->toDateString())
                ->where(function (Builder $query): void {
                    $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString());
                })
                ->latest('starts_on')
                ->latest('id')
                ->first();

            $member->update(['group_id' => $currentMembership?->group_id]);
        }, attempts: 3);
    }
}
