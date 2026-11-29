<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationParticipant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FindOperationParticipantConflicts
{
    /** @param Collection<int, int> $memberIds
     * @return Collection<int, OperationParticipant>
     */
    public function handle(Operation $operation, Collection $memberIds): Collection
    {
        if ($memberIds->isEmpty()) {
            return collect();
        }

        return OperationParticipant::query()
            ->whereIn('member_id', $memberIds)
            ->where('operation_id', '!=', $operation->id)
            ->whereHas('operation', function (Builder $query) use ($operation): void {
                $query->whereNull('cancelled_at')
                    ->where('planned_start_at', '<', $operation->planned_end_at)
                    ->where('planned_end_at', '>', $operation->planned_start_at);
            })
            ->with([
                'member:id,full_name',
                'operation:id,name,planned_start_at,planned_end_at',
            ])
            ->orderBy('member_id')
            ->orderBy('operation_id')
            ->get();
    }
}
