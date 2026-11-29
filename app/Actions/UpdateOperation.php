<?php

namespace App\Actions;

use App\Enums\OperationRequirementSource;
use App\Models\GroupMembership;
use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UpdateOperation
{
    public function __construct(private FindOperationParticipantConflicts $findConflicts) {}

    /** @param array<string, mixed> $data */
    public function handle(Operation $operation, array $data, User $operator): Operation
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

        return DB::transaction(function () use (
            $operation,
            $validated,
            $plannedStartAt,
            $plannedEndAt,
            $timezone,
        ): Operation {
            $lockedOperation = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            if ($lockedOperation->isCancelled()) {
                throw ValidationException::withMessages([
                    'operation' => 'Un operativo cancelado no puede editarse.',
                ]);
            }

            $requirement = OperationRequirement::query()
                ->where('operation_id', $lockedOperation->id)
                ->lockForUpdate()
                ->firstOrFail();
            $participants = OperationParticipant::query()
                ->where('operation_id', $lockedOperation->id)
                ->with('member:id,full_name')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($participants->count() > $validated['required_capacity']) {
                throw ValidationException::withMessages([
                    'required_capacity' => sprintf(
                        'El total no puede ser menor que los %d miembros ya asignados. Retira grupos primero.',
                        $participants->count(),
                    ),
                ]);
            }

            $datesChanged = ! $lockedOperation->planned_start_at->equalTo($plannedStartAt->utc())
                || ! $lockedOperation->planned_end_at->equalTo($plannedEndAt->utc());
            $planningChanged = $datesChanged
                || $requirement->required_capacity !== (int) $validated['required_capacity']
                || $requirement->source->value !== $validated['source']
                || $requirement->requester_name !== trim($validated['requester_name']);
            $hasOperationalHistory = $participants->contains(fn (OperationParticipant $participant): bool => $participant->no_show_at !== null)
                || OperationParticipant::query()
                    ->where('operation_id', $lockedOperation->id)
                    ->where(function (Builder $query): void {
                        $query->whereHas('attendances')
                            ->orWhereHas('attendanceEvents')
                            ->orWhereHas('lodgingAssignment');
                    })
                    ->exists();

            if ($planningChanged && $hasOperationalHistory) {
                throw ValidationException::withMessages([
                    'operation' => 'Este operativo ya tiene asistencia o hospedaje registrado. Solo puedes cambiar nombre, motivo y lugar.',
                ]);
            }

            if ($datesChanged && $participants->isNotEmpty()) {
                $lockedOperation->planned_start_at = $plannedStartAt->utc();
                $lockedOperation->planned_end_at = $plannedEndAt->utc();
                $startsOn = $plannedStartAt->toDateString();
                $endsOn = $plannedEndAt->toDateString();
                $coveredMemberships = GroupMembership::query()
                    ->whereIn('member_id', $participants->pluck('member_id'))
                    ->whereIn('group_id', $participants->pluck('group_id'))
                    ->where('starts_on', '<=', $startsOn.' 23:59:59')
                    ->where(function (Builder $query) use ($endsOn): void {
                        $query->whereNull('ends_on')->orWhere('ends_on', '>=', $endsOn.' 00:00:00');
                    })
                    ->lockForUpdate()
                    ->get()
                    ->keyBy(fn (GroupMembership $membership): string => $membership->member_id.':'.$membership->group_id);
                $uncoveredParticipants = $participants->filter(
                    fn (OperationParticipant $participant): bool => ! $coveredMemberships->has($participant->member_id.':'.$participant->group_id),
                );

                if ($uncoveredParticipants->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'planned_start_at' => $uncoveredParticipants->map(
                            fn (OperationParticipant $participant): string => sprintf(
                                '%s no pertenece a su grupo asignado durante todas las nuevas fechas.',
                                $participant->member->full_name,
                            ),
                        )->all(),
                    ]);
                }

                $conflicts = $this->findConflicts->handle($lockedOperation, $participants->pluck('member_id'));

                if ($conflicts->isNotEmpty()) {
                    throw ValidationException::withMessages([
                        'planned_start_at' => $conflicts->map(
                            fn (OperationParticipant $conflict): string => sprintf(
                                '%s no está disponible en las nuevas fechas: ya participa en “%s” del %s al %s.',
                                $conflict->member->full_name,
                                $conflict->operation->name,
                                $conflict->operation->planned_start_at->setTimezone($timezone)->format('d/m/Y H:i'),
                                $conflict->operation->planned_end_at->setTimezone($timezone)->format('d/m/Y H:i'),
                            ),
                        )->all(),
                    ]);
                }
            }

            $lockedOperation->update([
                'name' => trim($validated['name']),
                'reason' => trim($validated['reason']),
                'location' => trim($validated['location']),
                'planned_start_at' => $plannedStartAt->utc(),
                'planned_end_at' => $plannedEndAt->utc(),
            ]);
            $requirement->update([
                'source' => $validated['source'],
                'requester_name' => trim($validated['requester_name']),
                'required_capacity' => $validated['required_capacity'],
            ]);

            return $lockedOperation->refresh()->load('requirement');
        }, attempts: 3);
    }
}
