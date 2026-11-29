<?php

namespace App\Actions;

use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ConfigureOperationLodging
{
    /** @param array<string, mixed> $data */
    public function handle(Operation $operation, array $data, User $operator): OperationLodging
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Indica el nombre o referencia del alojamiento.',
        ])->validate();

        return DB::transaction(function () use ($operation, $validated, $operator): OperationLodging {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'lodging' => 'No puedes configurar el alojamiento de un operativo cancelado.',
                ]);
            }

            return OperationLodging::query()->updateOrCreate(
                ['operation_id' => $lockedOperation->id],
                [
                    'name' => trim($validated['name']),
                    'address' => filled($validated['address'] ?? null) ? trim($validated['address']) : null,
                    'created_by_user_id' => $operator->id,
                ],
            );
        }, attempts: 3);
    }
}
