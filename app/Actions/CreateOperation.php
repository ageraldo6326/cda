<?php

namespace App\Actions;

use App\Enums\OperationRequirementSource;
use App\Models\Operation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreateOperation
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, User $operator): Operation
    {
        abort_unless($operator->isInternal() && $operator->is_active, 403);

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:2000'],
            'location' => ['required', 'string', 'max:255'],
            'planned_start_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'planned_end_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'source' => ['required', Rule::enum(OperationRequirementSource::class)],
            'requester_name' => ['required', 'string', 'max:255'],
            'required_capacity' => ['required', 'integer', 'min:1', 'max:500'],
        ])->validate();

        $timezone = (string) config('hospitality.operational_timezone');
        $plannedStartAt = CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $validated['planned_start_at'], $timezone);
        $plannedEndAt = CarbonImmutable::createFromFormat('Y-m-d\\TH:i', $validated['planned_end_at'], $timezone);

        if ($plannedEndAt->lessThanOrEqualTo($plannedStartAt)) {
            throw ValidationException::withMessages([
                'planned_end_at' => 'La fecha final debe ser posterior a la fecha de inicio.',
            ]);
        }

        return DB::transaction(function () use ($validated, $plannedStartAt, $plannedEndAt, $operator): Operation {
            $operation = Operation::query()->create([
                'name' => trim($validated['name']),
                'reason' => trim($validated['reason']),
                'location' => trim($validated['location']),
                'planned_start_at' => $plannedStartAt->utc(),
                'planned_end_at' => $plannedEndAt->utc(),
                'created_by_user_id' => $operator->id,
            ]);
            $requirement = $operation->requirement()->create([
                'source' => $validated['source'],
                'requester_name' => trim($validated['requester_name']),
                'required_capacity' => $validated['required_capacity'],
                'registered_by_user_id' => $operator->id,
                'registered_at' => now(),
            ]);

            return $operation->load('requirement');
        }, attempts: 3);
    }
}
