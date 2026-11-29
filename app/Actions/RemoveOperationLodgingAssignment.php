<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationLodgingAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveOperationLodgingAssignment
{
    public function handle(Operation $operation, OperationLodgingAssignment $assignment, User $operator): void
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        DB::transaction(function () use ($operation, $assignment): void {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'assignment' => 'La distribución de un operativo cancelado se conserva como historial.',
                ]);
            }

            OperationLodgingAssignment::query()
                ->whereHas('participant', fn ($query) => $query->where('operation_id', $lockedOperation->id))
                ->whereKey($assignment->id)
                ->lockForUpdate()
                ->firstOrFail()
                ->delete();
        }, attempts: 3);
    }
}
