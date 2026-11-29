<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CancelOperation
{
    public function handle(Operation $operation, string $reason, User $operator): Operation
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make(['cancellation_reason' => $reason], [
            'cancellation_reason' => ['required', 'string', 'min:10', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($operation, $validated, $operator): Operation {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                return $lockedOperation;
            }

            $lockedOperation->update([
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $operator->id,
                'cancellation_reason' => trim($validated['cancellation_reason']),
            ]);

            return $lockedOperation->refresh();
        }, attempts: 3);
    }
}
