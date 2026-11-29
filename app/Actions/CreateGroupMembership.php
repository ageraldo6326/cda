<?php

namespace App\Actions;

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateGroupMembership
{
    /** @param array<string, mixed> $data */
    public function handle(Group $group, Member $member, array $data, User $operator): GroupMembership
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $data['ends_on'] = blank($data['ends_on'] ?? null) ? null : $data['ends_on'];

        $validated = Validator::make($data, [
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ], [
            'starts_on.required' => 'Indica la fecha de inicio de la pertenencia.',
            'ends_on.after_or_equal' => 'La fecha final debe ser igual o posterior a la fecha de inicio.',
        ])->validate();

        return DB::transaction(function () use ($group, $member, $validated, $operator): GroupMembership {
            $lockedGroup = Group::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $lockedMember = Member::query()->whereKey($member->id)->lockForUpdate()->firstOrFail();
            $overlap = GroupMembership::query()
                ->with('group:id,name')
                ->where('member_id', $lockedMember->id)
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
                        '%s ya pertenece a %s del %s al %s. Edita esa vigencia antes de asignarlo a otro grupo.',
                        $lockedMember->full_name,
                        $overlap->group->name,
                        $overlap->starts_on->format('d/m/Y'),
                        $overlap->ends_on?->format('d/m/Y') ?? 'sin fecha final',
                    ),
                ]);
            }

            $membership = GroupMembership::query()->create([
                'group_id' => $lockedGroup->id,
                'member_id' => $lockedMember->id,
                'starts_on' => $validated['starts_on'],
                'ends_on' => $validated['ends_on'],
                'created_by_user_id' => $operator->id,
            ]);

            if (
                $validated['starts_on'] <= now()->toDateString()
                && ($validated['ends_on'] === null || $validated['ends_on'] >= now()->toDateString())
            ) {
                $lockedMember->update(['group_id' => $lockedGroup->id]);
            }

            return $membership->load(['group:id,name', 'member:id,full_name']);
        }, attempts: 3);
    }
}
