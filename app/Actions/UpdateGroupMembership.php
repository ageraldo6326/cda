<?php

namespace App\Actions;

use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateGroupMembership
{
    /** @param array<string, mixed> $data */
    public function handle(GroupMembership $membership, array $data, User $operator): GroupMembership
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $data['ends_on'] = blank($data['ends_on'] ?? null) ? null : $data['ends_on'];

        $validated = Validator::make($data, [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'ends_on.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha de inicio.',
        ])->validate();

        return DB::transaction(function () use ($membership, $validated): GroupMembership {
            $lockedMembership = GroupMembership::query()
                ->with(['group:id,name', 'member:id,full_name'])
                ->whereKey($membership->id)
                ->lockForUpdate()
                ->firstOrFail();
            $overlap = GroupMembership::query()
                ->with('group:id,name')
                ->where('member_id', $lockedMembership->member_id)
                ->whereKeyNot($lockedMembership->id)
                ->when($validated['ends_on'] !== null, function (Builder $query) use ($validated): void {
                    $query->whereDate('starts_on', '<=', $validated['ends_on']);
                })
                ->where(function (Builder $query) use ($validated): void {
                    $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $validated['starts_on']);
                })
                ->lockForUpdate()
                ->first();

            if ($overlap instanceof GroupMembership) {
                throw ValidationException::withMessages([
                    'membershipPeriod' => sprintf(
                        'La nueva vigencia se cruza con %s del %s al %s.',
                        $overlap->group->name,
                        $overlap->starts_on->format('d/m/Y'),
                        $overlap->ends_on?->format('d/m/Y') ?? 'sin fecha final',
                    ),
                ]);
            }

            $uncoveredParticipant = OperationParticipant::query()
                ->with('operation:id,name,planned_start_at,planned_end_at')
                ->where('member_id', $lockedMembership->member_id)
                ->where('group_id', $lockedMembership->group_id)
                ->whereHas('operation', function (Builder $query) use ($validated): void {
                    $query->whereNull('cancelled_at')
                        ->where(function (Builder $period) use ($validated): void {
                            $period->whereDate('planned_start_at', '<', $validated['starts_on']);

                            if ($validated['ends_on'] !== null) {
                                $period->orWhereDate('planned_end_at', '>', $validated['ends_on']);
                            }
                        });
                })
                ->lockForUpdate()
                ->first();

            if ($uncoveredParticipant instanceof OperationParticipant) {
                throw ValidationException::withMessages([
                    'membershipPeriod' => sprintf(
                        'La vigencia debe cubrir el operativo “%s”, al que %s ya está asignado.',
                        $uncoveredParticipant->operation->name,
                        $lockedMembership->member->full_name,
                    ),
                ]);
            }

            $lockedMembership->update($validated);

            $member = Member::query()->whereKey($lockedMembership->member_id)->lockForUpdate()->firstOrFail();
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

            return $lockedMembership->refresh()->load(['group:id,name', 'member:id,full_name']);
        }, attempts: 3);
    }
}
