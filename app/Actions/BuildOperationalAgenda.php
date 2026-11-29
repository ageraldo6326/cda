<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationLodgingUnit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BuildOperationalAgenda
{
    /**
     * @return array{
     *     period_start: CarbonImmutable,
     *     period_end: CarbonImmutable,
     *     summary: array{operations: int, participants: int, lodging_capacity: int, lodging_assigned: int, lodging_pending: int},
     *     operations: Collection<int, array<string, mixed>>
     * }
     */
    public function handle(
        string $startsOn,
        string $endsOn,
        ?int $groupId = null,
        ?int $unitId = null,
        string $search = '',
        bool $includeCancelled = false,
    ): array {
        $timezone = (string) config('hospitality.operational_timezone');
        $periodStart = CarbonImmutable::createFromFormat('Y-m-d', $startsOn, $timezone)->startOfDay();
        $periodEnd = CarbonImmutable::createFromFormat('Y-m-d', $endsOn, $timezone)->endOfDay();
        $needle = trim($search);

        $operations = Operation::query()
            ->when(! $includeCancelled, fn (Builder $query): Builder => $query->whereNull('cancelled_at'))
            ->where('planned_start_at', '<=', $periodEnd->utc())
            ->where('planned_end_at', '>=', $periodStart->utc())
            ->when($groupId !== null, fn (Builder $query): Builder => $query->whereHas(
                'participants',
                fn (Builder $participantQuery): Builder => $participantQuery->where('group_id', $groupId),
            ))
            ->when($unitId !== null, fn (Builder $query): Builder => $query->whereHas(
                'lodging.units',
                fn (Builder $unitQuery): Builder => $unitQuery->whereKey($unitId),
            ))
            ->when($needle !== '', function (Builder $query) use ($needle): void {
                $identification = preg_replace('/\D+/', '', $needle) ?? '';

                $query->where(function (Builder $searchQuery) use ($identification, $needle): void {
                    $searchQuery
                        ->where('name', 'like', "%{$needle}%")
                        ->orWhere('location', 'like', "%{$needle}%")
                        ->orWhereHas('participants.member', function (Builder $memberQuery) use ($identification, $needle): void {
                            $memberQuery->where('full_name', 'like', "%{$needle}%");

                            if ($identification !== '') {
                                $memberQuery->orWhere('identification_number', 'like', "%{$identification}%");
                            }
                        });
                });
            })
            ->with([
                'requirement:id,operation_id,required_capacity',
                'participants.member:id,full_name,identification_number,military_rank_id',
                'participants.member.militaryRank:id,name',
                'participants.group:id,name',
                'participants.lodgingAssignment.unit:id,operation_lodging_id,name,type,capacity',
                'lodging:id,operation_id,name,address',
                'lodging.units' => fn ($query) => $query
                    ->when($unitId !== null, fn ($unitQuery) => $unitQuery->whereKey($unitId))
                    ->with([
                        'assignments.participant.member:id,full_name,military_rank_id',
                        'assignments.participant.member.militaryRank:id,name',
                        'assignments.participant.group:id,name',
                    ]),
            ])
            ->orderBy('planned_start_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Operation $operation): array => $this->operationRow($operation, $groupId));

        return [
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'summary' => [
                'operations' => $operations->count(),
                'participants' => $operations->sum('participants_count'),
                'lodging_capacity' => $operations->sum('lodging.capacity'),
                'lodging_assigned' => $operations->sum('lodging.assigned'),
                'lodging_pending' => $operations->sum('lodging.pending'),
            ],
            'operations' => $operations,
        ];
    }

    /** @return array<string, mixed> */
    private function operationRow(Operation $operation, ?int $groupId): array
    {
        $participants = $operation->participants
            ->when($groupId !== null, fn (Collection $rows): Collection => $rows->where('group_id', $groupId))
            ->values();
        $lodgingParticipants = $participants->where('requires_lodging', true);
        $units = $operation->lodging?->units ?? collect();

        return [
            'id' => $operation->id,
            'name' => $operation->name,
            'reason' => $operation->reason,
            'location' => $operation->location,
            'starts_at' => $operation->planned_start_at,
            'ends_at' => $operation->planned_end_at,
            'cancelled' => $operation->isCancelled(),
            'required_capacity' => $operation->requirement?->required_capacity ?? 0,
            'participants_count' => $participants->count(),
            'lodging' => [
                'name' => $operation->lodging?->name,
                'address' => $operation->lodging?->address,
                'capacity' => $units->sum('capacity'),
                'assigned' => $lodgingParticipants->whereNotNull('lodgingAssignment')->count(),
                'pending' => $lodgingParticipants->whereNull('lodgingAssignment')->count(),
                'units' => $units->map(fn (OperationLodgingUnit $unit): array => [
                    'id' => $unit->id,
                    'name' => $unit->name,
                    'type' => $unit->type->label(),
                    'capacity' => $unit->capacity,
                    'assigned' => $unit->assignments->count(),
                    'members' => $unit->assignments->map(fn ($assignment): array => [
                        'name' => $assignment->participant->member->full_name,
                        'rank' => $assignment->participant->member->militaryRank->name,
                        'group' => $assignment->participant->group->name,
                    ])->values(),
                ])->values(),
            ],
        ];
    }
}
