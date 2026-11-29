<?php

use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Volt\Volt;

it('requires an active internal user to open the check-in and check-out workspace', function () {
    $memberUser = User::factory()->member()->create();

    $this->get(route('admin.operations.attendance.index'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($memberUser)
        ->get(route('admin.operations.attendance.index'))
        ->assertForbidden();
});

it('lists operations with direct access to their attendance control', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 10:00:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo Centro Histórico',
        'location' => 'Zona Colonial',
        'planned_start_at' => now()->subHour(),
        'planned_end_at' => now()->addHours(4),
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 2,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for($member)
        ->for($group)
        ->create(['registered_by_user_id' => $operator->id]);
    $cancelledOperation = Operation::factory()->create([
        'name' => 'Operativo Cancelado Visible',
        'cancelled_at' => now()->subHour(),
        'created_by_user_id' => $operator->id,
    ]);
    OperationRequirement::factory()->for($cancelledOperation)->create([
        'registered_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator)
        ->get(route('admin.operations.attendance.index'))
        ->assertOk()
        ->assertSee('Check-in y check-out')
        ->assertSee('Operativo Centro Histórico')
        ->assertSee('Operativo Cancelado Visible')
        ->assertSee('Preparación incompleta: faltan 1 de 2 miembros.')
        ->assertSee(route('admin.operations.attendance', $operation), false);
});

it('filters operations by search text and operational status', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 10:00:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $inProgressOperation = Operation::factory()->create([
        'name' => 'Servicio en el Malecón',
        'location' => 'Distrito Nacional',
        'planned_start_at' => now()->subHour(),
        'planned_end_at' => now()->addHours(3),
        'created_by_user_id' => $operator->id,
    ]);
    $upcomingOperation = Operation::factory()->create([
        'name' => 'Apoyo en Santiago',
        'location' => 'Monumento',
        'planned_start_at' => now()->addDay(),
        'planned_end_at' => now()->addDays(2),
        'created_by_user_id' => $operator->id,
    ]);
    OperationRequirement::factory()->for($inProgressOperation)->create([
        'registered_by_user_id' => $operator->id,
    ]);
    OperationRequirement::factory()->for($upcomingOperation)->create([
        'registered_by_user_id' => $operator->id,
    ]);
    $this->actingAs($operator);

    Volt::test('admin.operations.attendance-index')
        ->assertSee('Servicio en el Malecón')
        ->assertSee('Apoyo en Santiago')
        ->set('search', 'Monumento')
        ->assertDontSee('Servicio en el Malecón')
        ->assertSee('Apoyo en Santiago')
        ->call('clearFilters')
        ->set('status', 'in_progress')
        ->assertSee('Servicio en el Malecón')
        ->assertDontSee('Apoyo en Santiago');
});
