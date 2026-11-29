<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationParticipant;
use Illuminate\Support\Collection;

class BuildOperationMonitoringDashboard
{
    /**
     * @return array{
     *     operation: Operation,
     *     status: array{label: string, color: string},
     *     metrics: array{
     *         required: int,
     *         registered: int,
     *         groups: int,
     *         attended: int,
     *         pending_check_in: int,
     *         no_shows: int,
     *         missing_attendance: int,
     *         excess_attendance: int,
     *         attendance_percentage: int
     *     },
     *     groups: Collection<int, array{
     *         group_id: int,
     *         group_name: string,
     *         required: int,
     *         registered: int,
     *         attended: int,
     *         pending_check_in: int,
     *         no_shows: int,
     *         missing_attendance: int,
     *         excess_attendance: int,
     *         attendance_percentage: int,
     *         members_without_check_in: Collection<int, OperationParticipant>
     *     }>
     * }
     */
    public function handle(Operation $operation): array
    {
        $operation->load([
            'requirement.groupQuotas.group:id,name',
            'createdBy:id,name',
        ]);

        $participants = $operation->participants()
            ->select([
                'id',
                'operation_id',
                'operation_requirement_id',
                'member_id',
                'group_id',
                'no_show_at',
            ])
            ->withCount('attendances')
            ->with([
                'member:id,full_name,identification_number,military_rank_id',
                'member.militaryRank:id,name',
                'group:id,name',
            ])
            ->get();

        $attendedParticipants = $participants->filter(
            fn (OperationParticipant $participant): bool => $participant->attendances_count > 0,
        );
        $participantsWithoutCheckIn = $participants->filter(
            fn (OperationParticipant $participant): bool => $participant->attendances_count === 0,
        );
        $required = (int) $operation->requirement->required_capacity;
        $attended = $attendedParticipants->count();
        $groupIds = $operation->requirement->groupQuotas->pluck('group_id')
            ->merge($participants->pluck('group_id'))
            ->unique()
            ->values();

        return [
            'operation' => $operation,
            'status' => $this->operationStatus($operation),
            'metrics' => [
                'required' => $required,
                'registered' => $participants->count(),
                'groups' => $groupIds->count(),
                'attended' => $attended,
                'pending_check_in' => $participantsWithoutCheckIn->count(),
                'no_shows' => $participantsWithoutCheckIn->whereNotNull('no_show_at')->count(),
                'missing_attendance' => max($required - $attended, 0),
                'excess_attendance' => max($attended - $required, 0),
                'attendance_percentage' => $this->attendancePercentage($attended, $required),
            ],
            'groups' => $groupIds->map(function (int $groupId) use ($operation, $participants): array {
                $quota = $operation->requirement->groupQuotas->firstWhere('group_id', $groupId);
                $groupParticipants = $participants->where('group_id', $groupId)->values();
                $membersWithoutCheckIn = $groupParticipants->filter(
                    fn (OperationParticipant $participant): bool => $participant->attendances_count === 0,
                )->values();
                $requiredForGroup = (int) ($quota?->required_capacity ?? 0);
                $attendedForGroup = $groupParticipants->count() - $membersWithoutCheckIn->count();

                return [
                    'group_id' => $groupId,
                    'group_name' => (string) ($quota?->group?->name ?? $groupParticipants->first()?->group?->name ?? 'Grupo sin identificar'),
                    'required' => $requiredForGroup,
                    'registered' => $groupParticipants->count(),
                    'attended' => $attendedForGroup,
                    'pending_check_in' => $membersWithoutCheckIn->count(),
                    'no_shows' => $membersWithoutCheckIn->whereNotNull('no_show_at')->count(),
                    'missing_attendance' => max($requiredForGroup - $attendedForGroup, 0),
                    'excess_attendance' => max($attendedForGroup - $requiredForGroup, 0),
                    'attendance_percentage' => $this->attendancePercentage($attendedForGroup, $requiredForGroup),
                    'members_without_check_in' => $membersWithoutCheckIn,
                ];
            }),
        ];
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

    private function attendancePercentage(int $attended, int $required): int
    {
        if ($required === 0) {
            return $attended > 0 ? 100 : 0;
        }

        return min((int) round(($attended / $required) * 100), 100);
    }
}
