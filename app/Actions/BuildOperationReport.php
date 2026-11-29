<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationParticipant;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class BuildOperationReport
{
    /**
     * @return array{
     *     operation: Operation,
     *     status: array{label: string, color: string},
     *     summary: array{required: int, registered: int, checked_in: int, without_check_in: int, no_shows: int, in_service: int, checked_out: int, lodging_assigned: int},
     *     lodging: null|array{name: string, address: ?string, units: int, capacity: int, assigned: int},
     *     groups: Collection<int, array{group_id: int, group_name: string, required: int, registered: int, checked_in: int, without_check_in: int, no_shows: int, participants: Collection<int, array<string, mixed>>}>,
     *     members_without_check_in: Collection<int, array<string, mixed>>
     * }
     */
    public function handle(Operation $operation): array
    {
        $operation->load([
            'requirement.groupQuotas.group:id,name',
            'createdBy:id,name',
            'lodging:id,operation_id,name,address',
            'lodging.units' => fn (HasMany $query): HasMany => $query
                ->select(['id', 'operation_lodging_id', 'name', 'type', 'capacity', 'location'])
                ->withCount('assignments'),
        ]);

        $participants = $operation->participants()
            ->select([
                'id',
                'operation_id',
                'operation_requirement_id',
                'member_id',
                'group_id',
                'requires_lodging',
                'no_show_at',
            ])
            ->with([
                'member:id,full_name,identification_number,military_rank_id',
                'member.militaryRank:id,name',
                'group:id,name',
                'attendances:id,operation_participant_id,checked_in_at,checked_out_at',
                'lodgingAssignment:id,operation_lodging_unit_id,operation_participant_id',
                'lodgingAssignment.unit:id,operation_lodging_id,name,type',
            ])
            ->get();

        $participantRows = $participants
            ->map(fn (OperationParticipant $participant): array => $this->participantRow(
                $participant,
                $operation->lodging?->name,
            ));
        $checkedIn = $participantRows->where('has_checked_in', true);
        $membersWithoutCheckIn = $participantRows->where('has_checked_in', false)->values();
        $groupIds = $operation->requirement->groupQuotas->pluck('group_id')
            ->merge($participants->pluck('group_id'))
            ->unique()
            ->values();

        $groups = $groupIds
            ->map(function (int $groupId) use ($operation, $participantRows): array {
                $quota = $operation->requirement->groupQuotas->firstWhere('group_id', $groupId);
                $groupParticipants = $participantRows->where('group_id', $groupId)
                    ->sortBy('member_name', SORT_NATURAL | SORT_FLAG_CASE)
                    ->values();
                $groupCheckedIn = $groupParticipants->where('has_checked_in', true)->count();

                return [
                    'group_id' => $groupId,
                    'group_name' => (string) ($quota?->group?->name ?? $groupParticipants->first()['group_name'] ?? 'Grupo sin identificar'),
                    'required' => (int) ($quota?->required_capacity ?? 0),
                    'registered' => $groupParticipants->count(),
                    'checked_in' => $groupCheckedIn,
                    'without_check_in' => $groupParticipants->count() - $groupCheckedIn,
                    'no_shows' => $groupParticipants->where('is_no_show', true)->count(),
                    'participants' => $groupParticipants,
                ];
            })
            ->sortBy('group_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        return [
            'operation' => $operation,
            'status' => $this->operationStatus($operation),
            'summary' => [
                'required' => (int) $operation->requirement->required_capacity,
                'registered' => $participantRows->count(),
                'checked_in' => $checkedIn->count(),
                'without_check_in' => $membersWithoutCheckIn->count(),
                'no_shows' => $membersWithoutCheckIn->where('is_no_show', true)->count(),
                'in_service' => $checkedIn->where('is_in_service', true)->count(),
                'checked_out' => $checkedIn->where('is_in_service', false)->count(),
                'lodging_assigned' => $participantRows->where('has_lodging_assignment', true)->count(),
            ],
            'lodging' => $operation->lodging === null ? null : [
                'name' => $operation->lodging->name,
                'address' => $operation->lodging->address,
                'units' => $operation->lodging->units->count(),
                'capacity' => (int) $operation->lodging->units->sum('capacity'),
                'assigned' => (int) $operation->lodging->units->sum('assignments_count'),
            ],
            'groups' => $groups,
            'members_without_check_in' => $membersWithoutCheckIn,
        ];
    }

    /** @return array<string, mixed> */
    private function participantRow(OperationParticipant $participant, ?string $lodgingName): array
    {
        $hasCheckedIn = $participant->attendances->isNotEmpty();
        $openAttendance = $participant->attendances->first(
            fn ($attendance): bool => $attendance->checked_out_at === null,
        );
        $lastClosedAttendance = $participant->attendances
            ->whereNotNull('checked_out_at')
            ->sortByDesc('checked_out_at')
            ->first();
        $lodgingAssignment = $participant->lodgingAssignment;
        $unit = $lodgingAssignment?->unit;

        return [
            'participant_id' => $participant->id,
            'member_name' => $participant->member->full_name,
            'identification_number' => $participant->member->identification_number,
            'military_rank' => $participant->member->militaryRank?->name,
            'group_id' => $participant->group_id,
            'group_name' => $participant->group->name,
            'has_checked_in' => $hasCheckedIn,
            'is_in_service' => $openAttendance !== null,
            'is_no_show' => ! $hasCheckedIn && $participant->no_show_at !== null,
            'first_check_in_at' => $participant->attendances->first()?->checked_in_at,
            'last_check_out_at' => $lastClosedAttendance?->checked_out_at,
            'attendance_status' => $this->attendanceStatus($participant, $hasCheckedIn, $openAttendance !== null),
            'requires_lodging' => $participant->requires_lodging,
            'has_lodging_assignment' => $lodgingAssignment !== null,
            'lodging_label' => $this->lodgingLabel($participant, $lodgingName, $unit?->type?->label(), $unit?->name),
        ];
    }

    /** @return array{label: string, color: string} */
    private function attendanceStatus(OperationParticipant $participant, bool $hasCheckedIn, bool $isInService): array
    {
        if ($isInService) {
            return ['label' => 'Check-in activo', 'color' => 'green'];
        }

        if ($hasCheckedIn) {
            return ['label' => 'Asistió · check-out', 'color' => 'blue'];
        }

        if ($participant->no_show_at !== null) {
            return ['label' => 'Inasistencia', 'color' => 'red'];
        }

        return ['label' => 'Sin check-in', 'color' => 'amber'];
    }

    private function lodgingLabel(
        OperationParticipant $participant,
        ?string $lodgingName,
        ?string $unitType,
        ?string $unitName,
    ): string {
        if (! $participant->requires_lodging) {
            return 'No requiere alojamiento';
        }

        if ($unitName === null) {
            return 'Pendiente de habitación';
        }

        $unitLabel = Str::startsWith(Str::lower($unitName), Str::lower($unitType ?? ''))
            ? $unitName
            : trim(($unitType ?? 'Unidad').' '.$unitName);

        return collect([$lodgingName, $unitLabel])
            ->filter()
            ->implode(' · ');
    }

    /** @return array{label: string, color: string} */
    private function operationStatus(Operation $operation): array
    {
        if ($operation->isCancelled()) {
            return ['label' => 'Cancelado', 'color' => 'red'];
        }

        if (now()->isBefore($operation->planned_start_at)) {
            return ['label' => 'Programado', 'color' => 'blue'];
        }

        if (now()->isAfter($operation->planned_end_at)) {
            return ['label' => 'Finalizado', 'color' => 'zinc'];
        }

        return ['label' => 'En curso', 'color' => 'green'];
    }
}
