<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteOperationLodging
{
    public function handle(OperationLodging $lodging, User $operator): void
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        DB::transaction(function () use ($lodging): void {
            $operation = Operation::query()
                ->whereKey($lodging->operation_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($operation->isCancelled()) {
                throw ValidationException::withMessages([
                    'lodging' => 'El alojamiento de un operativo cancelado se conserva como historial.',
                ]);
            }

            OperationLodging::query()
                ->whereKey($lodging->id)
                ->where('operation_id', $operation->id)
                ->lockForUpdate()
                ->firstOrFail()
                ->delete();
        }, attempts: 3);
    }
}
