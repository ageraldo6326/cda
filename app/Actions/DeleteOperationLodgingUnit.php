<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationLodgingUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteOperationLodgingUnit
{
    public function handle(Operation $operation, OperationLodgingUnit $unit, User $operator): void
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        DB::transaction(function () use ($operation, $unit): void {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'unit' => 'La estructura de un operativo cancelado se conserva como historial.',
                ]);
            }

            $lockedUnit = OperationLodgingUnit::query()
                ->whereHas('lodging', fn ($query) => $query->where('operation_id', $lockedOperation->id))
                ->whereKey($unit->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedUnit->assignments()->exists()) {
                throw ValidationException::withMessages([
                    'unit' => 'Retira primero los miembros distribuidos en esta unidad.',
                ]);
            }

            $lockedUnit->delete();
        }, attempts: 3);
    }
}
