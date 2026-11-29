<?php

use App\Enums\VillaType;
use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationAttendance;
use App\Models\OperationGroupQuota;
use App\Models\OperationLodging;
use App\Models\OperationLodgingAssignment;
use App\Models\OperationLodgingUnit;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Livewire\Volt\Volt;

test('the operation report requires an active internal account', function () {
    $operator = User::factory()->operator()->create();

    $this->get(route('admin.reports.operations'))
        ->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.reports.operations'))
        ->assertForbidden();
    $this->actingAs($operator)
        ->get(route('admin.reports.operations'))
        ->assertOk()
        ->assertSee('Reporte operativo de asistencia')
        ->assertSee('Reportes');
});

test('the report shows check-ins missing attendance and lodging grouped by operation groups', function () {
    $operator = User::factory()->operator()->create(['name' => 'Operador del reporte']);
    $operation = Operation::factory()->create([
        'name' => 'Operativo de reporte',
        'reason' => 'Apoyo institucional',
        'location' => 'Santo Domingo',
        'planned_start_at' => '2026-12-10 12:00:00',
        'planned_end_at' => '2026-12-11 12:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 3,
        'registered_by_user_id' => $operator->id,
    ]);
    $alpha = Group::factory()->create(['name' => 'Grupo Alfa']);
    $bravo = Group::factory()->create(['name' => 'Grupo Bravo']);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($alpha)->create(['required_capacity' => 2]);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($bravo)->create(['required_capacity' => 1]);
    $lodging = OperationLodging::factory()->for($operation)->create([
        'name' => 'Hotel Central',
        'address' => 'Avenida Principal 100',
        'created_by_user_id' => $operator->id,
    ]);
    $unit = OperationLodgingUnit::factory()->for($lodging, 'lodging')->create([
        'name' => 'H101',
        'type' => VillaType::Room,
        'capacity' => 2,
    ]);

    $activeParticipant = OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for(Member::factory()->for($alpha)->state(['full_name' => 'Ana Activa']))
        ->for($alpha)
        ->create([
            'requires_lodging' => true,
            'registered_by_user_id' => $operator->id,
        ]);
    $retiredParticipant = OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for(Member::factory()->for($alpha)->state(['full_name' => 'Bruno Retirado']))
        ->for($alpha)
        ->create([
            'requires_lodging' => false,
            'registered_by_user_id' => $operator->id,
        ]);
    OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for(Member::factory()->for($bravo)->state(['full_name' => 'Carla Ausente']))
        ->for($bravo)
        ->create([
            'requires_lodging' => true,
            'no_show_at' => '2026-12-10 14:00:00',
            'no_show_by_user_id' => $operator->id,
            'registered_by_user_id' => $operator->id,
        ]);
    OperationAttendance::factory()->for($activeParticipant, 'participant')->create([
        'checked_in_at' => '2026-12-10 12:30:00',
        'checked_in_by_user_id' => $operator->id,
    ]);
    OperationAttendance::factory()->for($retiredParticipant, 'participant')->create([
        'checked_in_at' => '2026-12-10 12:45:00',
        'checked_in_by_user_id' => $operator->id,
        'checked_out_at' => '2026-12-10 18:00:00',
        'checked_out_by_user_id' => $operator->id,
    ]);
    OperationLodgingAssignment::factory()
        ->for($unit, 'unit')
        ->for($activeParticipant, 'participant')
        ->create(['created_by_user_id' => $operator->id]);
    $this->actingAs($operator);

    Volt::test('admin.reports.operations')
        ->set('operationId', $operation->id)
        ->assertViewHas('report', function (array $report): bool {
            $alphaReport = $report['groups']->firstWhere('group_name', 'Grupo Alfa');
            $bravoReport = $report['groups']->firstWhere('group_name', 'Grupo Bravo');

            return $report['summary'] === [
                'required' => 3,
                'registered' => 3,
                'checked_in' => 2,
                'without_check_in' => 1,
                'no_shows' => 1,
                'in_service' => 1,
                'checked_out' => 1,
                'lodging_assigned' => 1,
            ]
                && $report['lodging']['name'] === 'Hotel Central'
                && $report['lodging']['capacity'] === 2
                && $alphaReport['checked_in'] === 2
                && $alphaReport['without_check_in'] === 0
                && $bravoReport['checked_in'] === 0
                && $bravoReport['no_shows'] === 1;
        })
        ->assertSee('Ana Activa')
        ->assertSee('Bruno Retirado')
        ->assertSee('Carla Ausente')
        ->assertSee('Hotel Central · Habitación H101')
        ->assertSee('No requiere alojamiento')
        ->assertSee('Inasistencia')
        ->assertSee('Grupo Alfa')
        ->assertSee('Grupo Bravo');
});

test('the operation report escapes names supplied by users', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => "Operativo <script>alert('reporte')</script>",
        'created_by_user_id' => $operator->id,
    ]);
    OperationRequirement::factory()->for($operation)->create([
        'registered_by_user_id' => $operator->id,
    ]);

    $response = $this->actingAs($operator)
        ->get(route('admin.reports.operations', ['operativo' => $operation->id]));

    $response
        ->assertOk()
        ->assertSee('&lt;script&gt;', false)
        ->assertDontSee("<script>alert('reporte')</script>", false);
});
