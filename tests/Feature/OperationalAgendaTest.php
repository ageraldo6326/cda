<?php

use App\Actions\AssignOperationLodgingUnit;
use App\Actions\BuildOperationalAgenda;
use App\Actions\BuildOperationMonitoringDashboard;
use App\Actions\ConfigureOperationLodging;
use App\Actions\SaveOperationLodgingUnit;
use App\Enums\VillaType;
use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationAttendance;
use App\Models\OperationGroupQuota;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Livewire\Volt\Volt;

test('the operational agenda requires an active internal account', function () {
    $operator = User::factory()->operator()->create();

    $this->get(route('admin.agenda.index'))
        ->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.agenda.index'))
        ->assertForbidden();
    $this->actingAs($operator)
        ->get(route('admin.agenda.index'))
        ->assertOk()
        ->assertSee('Dashboard operativo');
});

test('operation selectors are ordered by latest planned date instead of name', function () {
    $operator = User::factory()->operator()->create();
    $oldOperation = Operation::factory()->create([
        'name' => 'A Operativo antiguo',
        'planned_start_at' => '2026-12-01 12:00:00',
        'planned_end_at' => '2026-12-01 18:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $recentOperation = Operation::factory()->create([
        'name' => 'Z Operativo reciente',
        'planned_start_at' => '2026-12-15 12:00:00',
        'planned_end_at' => '2026-12-15 18:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $recentOperationWithLaterId = Operation::factory()->create([
        'name' => 'M Operativo reciente posterior',
        'planned_start_at' => '2026-12-15 12:00:00',
        'planned_end_at' => '2026-12-15 19:00:00',
        'created_by_user_id' => $operator->id,
    ]);

    foreach ([$oldOperation, $recentOperation, $recentOperationWithLaterId] as $operation) {
        OperationRequirement::factory()->for($operation)->create([
            'registered_by_user_id' => $operator->id,
        ]);
    }

    $this->actingAs($operator);

    Volt::test('admin.agenda.index')
        ->assertSet('operationId', $recentOperationWithLaterId->id)
        ->assertViewHas(
            'operations',
            fn ($operations): bool => $operations->pluck('id')->all() === [
                $recentOperationWithLaterId->id,
                $recentOperation->id,
                $oldOperation->id,
            ],
        )
        ->assertSeeInOrder([
            'M Operativo reciente posterior',
            'Z Operativo reciente',
            'A Operativo antiguo',
        ]);
});

test('the dashboard monitors requested attendance and missing check-ins by group', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo Monitoreado',
        'reason' => 'Cobertura preventiva',
        'location' => 'Distrito Nacional',
        'planned_start_at' => '2026-12-10 12:00:00',
        'planned_end_at' => '2026-12-11 12:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 4,
        'registered_by_user_id' => $operator->id,
    ]);
    $alpha = Group::factory()->create(['name' => 'Grupo Alfa']);
    $bravo = Group::factory()->create(['name' => 'Grupo Bravo']);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($alpha)->create(['required_capacity' => 2]);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($bravo)->create(['required_capacity' => 2]);

    $alphaAttended = OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for(Member::factory()->for($alpha)->state(['full_name' => 'Ana Asistente']))
        ->for($alpha)
        ->create(['registered_by_user_id' => $operator->id]);
    OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for(Member::factory()->for($alpha)->state(['full_name' => 'Beatriz Pendiente']))
        ->for($alpha)
        ->create(['registered_by_user_id' => $operator->id]);
    $bravoAttended = collect(['Carlos Asistente', 'Daniel Asistente'])->map(
        fn (string $name): OperationParticipant => OperationParticipant::factory()
            ->for($operation)
            ->for($requirement, 'requirement')
            ->for(Member::factory()->for($bravo)->state(['full_name' => $name]))
            ->for($bravo)
            ->create(['registered_by_user_id' => $operator->id]),
    );

    OperationAttendance::factory()->for($alphaAttended, 'participant')->create(['checked_in_by_user_id' => $operator->id]);
    $bravoAttended->each(
        fn (OperationParticipant $participant) => OperationAttendance::factory()
            ->for($participant, 'participant')
            ->create(['checked_in_by_user_id' => $operator->id]),
    );

    $dashboard = app(BuildOperationMonitoringDashboard::class)->handle($operation);

    expect($dashboard['metrics'])->toMatchArray([
        'required' => 4,
        'registered' => 4,
        'groups' => 2,
        'attended' => 3,
        'pending_check_in' => 1,
        'missing_attendance' => 1,
        'attendance_percentage' => 75,
    ])->and($dashboard['groups']->firstWhere('group_id', $alpha->id))->toMatchArray([
        'required' => 2,
        'registered' => 2,
        'attended' => 1,
        'pending_check_in' => 1,
        'missing_attendance' => 1,
    ])->and($dashboard['groups']->firstWhere('group_id', $bravo->id))->toMatchArray([
        'required' => 2,
        'registered' => 2,
        'attended' => 2,
        'pending_check_in' => 0,
        'missing_attendance' => 0,
    ]);

    $this->actingAs($operator);

    Volt::test('admin.agenda.index')
        ->set('operationId', $operation->id)
        ->assertSee('Detalles y resumen del operativo')
        ->assertSee('Asistencia por grupos')
        ->assertSee('Grupo Alfa')
        ->assertSee('Grupo Bravo')
        ->assertSee('Beatriz Pendiente')
        ->assertSee('Pendiente de check-in')
        ->assertSee('Faltan 1')
        ->assertSee('75%');
});

test('the agenda summarizes operation lodging capacity and assignments', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo Agenda',
        'planned_start_at' => '2026-12-10 12:00:00',
        'planned_end_at' => '2026-12-12 22:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 2,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create(['name' => 'Grupo Agenda']);
    $participants = Member::factory()->count(2)->for($group)->create()->map(
        fn (Member $member): OperationParticipant => OperationParticipant::factory()->create([
            'operation_id' => $operation->id,
            'operation_requirement_id' => $requirement->id,
            'member_id' => $member->id,
            'group_id' => $group->id,
            'requires_lodging' => true,
            'registered_by_user_id' => $operator->id,
        ]),
    );
    app(ConfigureOperationLodging::class)->handle($operation, ['name' => 'Sede Agenda'], $operator);
    $unit = app(SaveOperationLodgingUnit::class)->handle($operation, [
        'name' => 'Habitación Agenda',
        'type' => VillaType::Room->value,
        'capacity' => 3,
    ], $operator);
    app(AssignOperationLodgingUnit::class)->handle($operation, $unit, [$participants->first()->id], $operator);

    $agenda = app(BuildOperationalAgenda::class)->handle('2026-12-10', '2026-12-12');

    expect($agenda['summary'])->toMatchArray([
        'operations' => 1,
        'participants' => 2,
        'lodging_capacity' => 3,
        'lodging_assigned' => 1,
        'lodging_pending' => 1,
    ])->and($agenda['operations']->first()['lodging']['name'])->toBe('Sede Agenda')
        ->and($agenda['operations']->first()['lodging']['units']->first()['name'])->toBe('Habitación Agenda');
});

test('agenda filters remain scoped to operation groups and units', function () {
    $operator = User::factory()->operator()->create();
    $firstGroup = Group::factory()->create(['name' => 'Grupo Norte']);
    $secondGroup = Group::factory()->create(['name' => 'Grupo Sur']);
    $firstOperation = Operation::factory()->create([
        'name' => 'Operativo Norte',
        'planned_start_at' => '2026-12-10 12:00:00',
        'planned_end_at' => '2026-12-11 12:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $secondOperation = Operation::factory()->create([
        'name' => 'Operativo Sur',
        'planned_start_at' => '2026-12-10 12:00:00',
        'planned_end_at' => '2026-12-11 12:00:00',
        'created_by_user_id' => $operator->id,
    ]);

    foreach ([[$firstOperation, $firstGroup], [$secondOperation, $secondGroup]] as [$operation, $group]) {
        $requirement = OperationRequirement::factory()->for($operation)->create(['registered_by_user_id' => $operator->id]);
        $member = Member::factory()->for($group)->create();
        OperationParticipant::factory()->create([
            'operation_id' => $operation->id,
            'operation_requirement_id' => $requirement->id,
            'member_id' => $member->id,
            'group_id' => $group->id,
            'registered_by_user_id' => $operator->id,
        ]);
        app(ConfigureOperationLodging::class)->handle($operation, ['name' => 'Sede '.$group->name], $operator);
        app(SaveOperationLodgingUnit::class)->handle($operation, [
            'name' => 'Unidad '.$group->name,
            'type' => VillaType::Room->value,
            'capacity' => 1,
        ], $operator);
    }

    $unitId = $firstOperation->lodging()->firstOrFail()->units()->value('id');
    $agenda = app(BuildOperationalAgenda::class)->handle('2026-12-10', '2026-12-10', $firstGroup->id, $unitId);

    expect($agenda['operations'])->toHaveCount(1)
        ->and($agenda['operations']->first()['name'])->toBe('Operativo Norte');
});

test('the screen and printable agenda use operation lodging data', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo Imprimible',
        'planned_start_at' => '2026-12-10 12:00:00',
        'planned_end_at' => '2026-12-11 12:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    OperationRequirement::factory()->for($operation)->create(['registered_by_user_id' => $operator->id]);
    app(ConfigureOperationLodging::class)->handle($operation, ['name' => 'Sede Imprimible'], $operator);
    $this->actingAs($operator);

    Volt::test('admin.agenda.index')
        ->set('operationId', $operation->id)
        ->assertSee('Dashboard operativo')
        ->assertSee('Operativo Imprimible')
        ->assertSee('Detalles y resumen del operativo');

    $this->get(route('admin.agenda.print', ['desde' => '2026-12-10', 'hasta' => '2026-12-10']))
        ->assertOk()
        ->assertSee('Reporte de operativos')
        ->assertSee('Operativo Imprimible')
        ->assertSee('Sede Imprimible');
});
