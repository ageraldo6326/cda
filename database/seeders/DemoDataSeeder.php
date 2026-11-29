<?php

namespace Database\Seeders;

use App\Actions\PurgeDemoData;
use App\Enums\OperationAttendanceEventType;
use App\Enums\OperationRequirementSource;
use App\Enums\UserRole;
use App\Enums\VillaType;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\MilitaryRank;
use App\Models\Operation;
use App\Models\OperationAttendance;
use App\Models\OperationAttendanceEvent;
use App\Models\OperationGroupQuota;
use App\Models\OperationLodging;
use App\Models\OperationLodgingAssignment;
use App\Models\OperationLodgingUnit;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoDataSeeder extends Seeder
{
    public function __construct(private PurgeDemoData $purgeDemoData) {}

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $administrativeUser = User::query()
            ->active()
            ->internal()
            ->orderByRaw('case when role = ? then 0 else 1 end', [UserRole::Superadmin->value])
            ->oldest('id')
            ->first();

        if ($administrativeUser === null) {
            throw new RuntimeException('Se necesita al menos un usuario administrativo activo para crear los datos de demostración.');
        }

        DB::transaction(function () use ($administrativeUser): void {
            $this->purgeDemoData->execute();

            $captainRank = MilitaryRank::query()->create([
                'name' => '[DEMO] Capitán',
                'is_demo' => true,
            ]);
            $sergeantRank = MilitaryRank::query()->create([
                'name' => '[DEMO] Sargento',
                'is_demo' => true,
            ]);
            $alphaGroup = Group::query()->create([
                'name' => '[DEMO] Unidad Alfa',
                'is_demo' => true,
            ]);
            $bravoGroup = Group::query()->create([
                'name' => '[DEMO] Unidad Bravo',
                'is_demo' => true,
            ]);

            $members = collect([
                ['full_name' => 'Ana Martínez', 'identification_number' => 'DEMO-0001', 'phone' => '809-555-0101', 'rank' => $captainRank, 'group' => $alphaGroup],
                ['full_name' => 'Carlos Ramírez', 'identification_number' => 'DEMO-0002', 'phone' => '809-555-0102', 'rank' => $sergeantRank, 'group' => $alphaGroup],
                ['full_name' => 'Elena Pérez', 'identification_number' => 'DEMO-0003', 'phone' => '809-555-0103', 'rank' => $sergeantRank, 'group' => $alphaGroup],
                ['full_name' => 'José Rodríguez', 'identification_number' => 'DEMO-0004', 'phone' => '809-555-0104', 'rank' => $captainRank, 'group' => $bravoGroup],
                ['full_name' => 'María Santos', 'identification_number' => 'DEMO-0005', 'phone' => '809-555-0105', 'rank' => $sergeantRank, 'group' => $bravoGroup],
                ['full_name' => 'Pedro Gómez', 'identification_number' => 'DEMO-0006', 'phone' => '809-555-0106', 'rank' => $sergeantRank, 'group' => $bravoGroup],
            ])->map(function (array $data) use ($administrativeUser): Member {
                $member = Member::query()->create([
                    'full_name' => $data['full_name'],
                    'identification_number' => $data['identification_number'],
                    'phone' => $data['phone'],
                    'military_rank_id' => $data['rank']->id,
                    'group_id' => $data['group']->id,
                    'is_demo' => true,
                ]);

                GroupMembership::query()->create([
                    'group_id' => $data['group']->id,
                    'member_id' => $member->id,
                    'starts_on' => today()->subMonth()->toDateString(),
                    'created_by_user_id' => $administrativeUser->id,
                ]);

                return $member;
            });

            $activeOperation = Operation::query()->create([
                'name' => '[DEMO] Operativo de control activo',
                'reason' => 'Ejercicio de demostración para validar entradas, salidas e inasistencias.',
                'location' => 'Centro de Operaciones',
                'planned_start_at' => now()->subHours(2)->startOfHour(),
                'planned_end_at' => now()->addDay()->startOfHour(),
                'created_by_user_id' => $administrativeUser->id,
                'is_demo' => true,
            ]);
            $upcomingOperation = Operation::query()->create([
                'name' => '[DEMO] Operativo programado',
                'reason' => 'Escenario futuro para revisar agenda y asignaciones.',
                'location' => 'Base Norte',
                'planned_start_at' => now()->addDays(3)->startOfHour(),
                'planned_end_at' => now()->addDays(4)->startOfHour(),
                'created_by_user_id' => $administrativeUser->id,
                'is_demo' => true,
            ]);

            $activeParticipants = $this->seedOperation(
                $activeOperation,
                $members->take(4)->all(),
                $administrativeUser,
                $alphaGroup,
                $bravoGroup,
            );
            $this->seedOperation(
                $upcomingOperation,
                $members->skip(2)->all(),
                $administrativeUser,
                $alphaGroup,
                $bravoGroup,
            );

            OperationAttendance::query()->create([
                'operation_participant_id' => $activeParticipants[0]->id,
                'checked_in_at' => now()->subHour(),
                'checked_in_by_user_id' => $administrativeUser->id,
            ]);
            OperationAttendance::query()->create([
                'operation_participant_id' => $activeParticipants[1]->id,
                'checked_in_at' => now()->subMinutes(90),
                'checked_in_by_user_id' => $administrativeUser->id,
                'checked_out_at' => now()->subMinutes(20),
                'checked_out_by_user_id' => $administrativeUser->id,
            ]);
            $activeParticipants[2]->update([
                'no_show_at' => now()->subMinutes(30),
                'no_show_by_user_id' => $administrativeUser->id,
            ]);
            OperationAttendanceEvent::query()->create([
                'operation_participant_id' => $activeParticipants[2]->id,
                'type' => OperationAttendanceEventType::NoShowMarked,
                'occurred_at' => now()->subMinutes(30),
                'recorded_by_user_id' => $administrativeUser->id,
            ]);

            $lodging = OperationLodging::query()->create([
                'operation_id' => $activeOperation->id,
                'name' => '[DEMO] Alojamiento Central',
                'address' => 'Avenida de demostración #100',
                'created_by_user_id' => $administrativeUser->id,
            ]);
            $unit = OperationLodgingUnit::query()->create([
                'operation_lodging_id' => $lodging->id,
                'name' => 'Habitación Demo 1',
                'type' => VillaType::Room,
                'capacity' => 4,
                'location' => 'Primer nivel',
            ]);

            foreach (array_slice($activeParticipants, 0, 2) as $participant) {
                $participant->update(['requires_lodging' => true]);
                OperationLodgingAssignment::query()->create([
                    'operation_lodging_unit_id' => $unit->id,
                    'operation_participant_id' => $participant->id,
                    'created_by_user_id' => $administrativeUser->id,
                ]);
            }
        });
    }

    /**
     * @param  list<Member>  $members
     * @return list<OperationParticipant>
     */
    private function seedOperation(
        Operation $operation,
        array $members,
        User $administrativeUser,
        Group $alphaGroup,
        Group $bravoGroup,
    ): array {
        $requirement = OperationRequirement::query()->create([
            'operation_id' => $operation->id,
            'source' => OperationRequirementSource::Internal,
            'requester_name' => 'Coordinación de demostración',
            'required_capacity' => count($members),
            'registered_by_user_id' => $administrativeUser->id,
            'registered_at' => now(),
        ]);

        foreach ([$alphaGroup, $bravoGroup] as $group) {
            $groupCapacity = collect($members)->where('group_id', $group->id)->count();

            if ($groupCapacity === 0) {
                continue;
            }

            OperationGroupQuota::query()->create([
                'operation_requirement_id' => $requirement->id,
                'group_id' => $group->id,
                'required_capacity' => $groupCapacity,
            ]);
        }

        return collect($members)
            ->map(fn (Member $member): OperationParticipant => OperationParticipant::query()->create([
                'operation_id' => $operation->id,
                'operation_requirement_id' => $requirement->id,
                'member_id' => $member->id,
                'group_id' => $member->group_id,
                'requires_lodging' => false,
                'registered_by_user_id' => $administrativeUser->id,
                'registered_at' => now(),
            ]))
            ->all();
    }
}
