<?php

namespace App\Actions;

use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationParticipant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class BuildOperationControlDashboard
{
    /**
     * @return array{
     *   operation: Operation,
     *   participants: Collection<int, OperationParticipant>,
     *   metrics: array<string, int>,
     *   group_indicators: Collection<int, array<string, mixed>>
     * }
     */
    public function handle(Operation $operation, ?int $groupId = null, string $search = ''): array
    {
        $operation->load([
            'requirement.groupQuotas.group:id,name',
            'createdBy:id,name',
        ]);
        $participants = $operation->participants()
            ->when($groupId, fn ($query, int $id) => $query->where('group_id', $id))
            ->with([
                'member:id,full_name,identification_number,military_rank_id',
                'member.militaryRank:id,name',
                'group:id,name',
                'attendances:id,operation_participant_id,checked_in_at,checked_in_by_user_id,checked_out_at',
                'attendances.checkedInBy:id,name',
                'lodgingAssignment.unit:id,name',
                'attendanceEvents.recordedBy:id,name',
            ])
            ->get();

        foreach ($participants as $participant) {
            $participant->setAttribute('attendances_count', $participant->attendances->count());
            $participant->setRelation(
                'openAttendance',
                $participant->attendances->first(fn ($attendance): bool => $attendance->checked_out_at === null),
            );
        }
        $required = $groupId === null
            ? $operation->requirement->required_capacity
            : $operation->requirement->groupQuotas->where('group_id', $groupId)->sum('required_capacity');
        $registered = $participants->count();
        $withAttendance = $participants->filter(
            fn (OperationParticipant $participant): bool => $participant->attendances_count > 0,
        );
        $inService = $participants->filter(
            fn (OperationParticipant $participant): bool => $participant->openAttendance !== null,
        );
        $lodgingParticipants = $participants->where('requires_lodging', true);

        $metrics = [
            'required' => $required,
            'registered' => $registered,
            'missing' => max($required - $registered, 0),
            'excess' => max($registered - $required, 0),
            'pending_first_arrival' => $participants->filter(
                fn (OperationParticipant $participant): bool => $participant->attendances_count === 0 && $participant->no_show_at === null,
            )->count(),
            'no_shows' => $participants->whereNotNull('no_show_at')->count(),
            'attended' => $withAttendance->count(),
            'in_service' => $inService->count(),
            'retired' => $withAttendance->whereNotIn('id', $inService->pluck('id'))->count(),
            'lodging_not_required' => $participants->where('requires_lodging', false)->count(),
            'lodging_unassigned' => $lodgingParticipants->filter(
                fn (OperationParticipant $participant): bool => $participant->lodgingAssignment === null,
            )->count(),
            'lodging_assigned' => $lodgingParticipants->filter(
                fn (OperationParticipant $participant): bool => $participant->lodgingAssignment !== null,
            )->count(),
        ];

        $groupIds = $operation->requirement->groupQuotas->pluck('group_id')
            ->merge($participants->pluck('group_id'))
            ->unique();
        $groupIndicators = $groupIds->map(function (int $indicatorGroupId) use ($operation, $participants): array {
            $quota = $operation->requirement->groupQuotas->firstWhere('group_id', $indicatorGroupId);
            $registeredForGroup = $participants->where('group_id', $indicatorGroupId)->count();
            $requiredForGroup = (int) ($quota?->required_capacity ?? 0);

            return [
                'group_id' => $indicatorGroupId,
                'group_name' => $quota?->group?->name ?? $participants->firstWhere('group_id', $indicatorGroupId)?->group?->name,
                'required' => $requiredForGroup,
                'registered' => $registeredForGroup,
                'missing' => max($requiredForGroup - $registeredForGroup, 0),
                'excess' => max($registeredForGroup - $requiredForGroup, 0),
            ];
        })->values();

        $normalizedSearch = Str::lower(trim($search));
        $normalizedIdentification = Member::normalizeIdentification($search);

        if ($normalizedSearch !== '') {
            $participants = $participants->filter(function (OperationParticipant $participant) use ($normalizedIdentification, $normalizedSearch): bool {
                return Str::contains(Str::lower($participant->member->full_name), $normalizedSearch)
                    || Str::contains($participant->member->identification_number, $normalizedIdentification);
            })->values();
        }

        return [
            'operation' => $operation,
            'participants' => $participants,
            'metrics' => $metrics,
            'group_indicators' => $groupIndicators,
        ];
    }
}
