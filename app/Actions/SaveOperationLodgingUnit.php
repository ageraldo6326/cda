<?php

namespace App\Actions;

use App\Enums\VillaType;
use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\OperationLodgingUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveOperationLodgingUnit
{
    /** @param array<string, mixed> $data */
    public function handle(
        Operation $operation,
        array $data,
        User $operator,
        ?OperationLodgingUnit $unit = null,
    ): OperationLodgingUnit {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(VillaType::class)],
            'capacity' => ['required', 'integer', 'min:1', 'max:500'],
            'location' => ['nullable', 'string', 'max:1000'],
        ], [
            'name.required' => 'Indica el nombre de la villa o habitación.',
            'capacity.min' => 'La capacidad debe ser al menos de una persona.',
        ])->validate();

        return DB::transaction(function () use ($operation, $validated, $unit): OperationLodgingUnit {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'unit' => 'No puedes cambiar la estructura de un operativo cancelado.',
                ]);
            }

            $lodging = OperationLodging::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->firstOrFail();
            $lockedUnit = $unit === null
                ? new OperationLodgingUnit(['operation_lodging_id' => $lodging->id])
                : OperationLodgingUnit::query()
                    ->where('operation_lodging_id', $lodging->id)
                    ->whereKey($unit->id)
                    ->lockForUpdate()
                    ->firstOrFail();

            $duplicateName = OperationLodgingUnit::query()
                ->where('operation_lodging_id', $lodging->id)
                ->where('name', trim($validated['name']))
                ->when($lockedUnit->exists, fn ($query) => $query->whereKeyNot($lockedUnit->id))
                ->exists();

            if ($duplicateName) {
                throw ValidationException::withMessages([
                    'name' => 'Ya existe una unidad con este nombre en el alojamiento del operativo.',
                ]);
            }

            if ($lockedUnit->exists && $lockedUnit->assignments()->count() > (int) $validated['capacity']) {
                throw ValidationException::withMessages([
                    'capacity' => 'La capacidad no puede ser menor que la cantidad de miembros ya distribuidos.',
                ]);
            }

            $lockedUnit->fill([
                'name' => trim($validated['name']),
                'type' => $validated['type'],
                'capacity' => $validated['capacity'],
                'location' => filled($validated['location'] ?? null) ? trim($validated['location']) : null,
            ])->save();

            return $lockedUnit->refresh();
        }, attempts: 3);
    }
}
