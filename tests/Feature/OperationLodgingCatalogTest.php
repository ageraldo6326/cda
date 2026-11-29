<?php

use App\Actions\ConfigureOperationLodging;
use App\Enums\VillaType;
use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\OperationLodgingAssignment;
use App\Models\OperationLodgingUnit;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Livewire\Volt\Volt;

test('the lodging catalog requires an active internal account and shows its operation', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo Cibao',
        'created_by_user_id' => $operator->id,
    ]);
    OperationLodging::factory()->for($operation)->create([
        'name' => 'Hotel del operativo',
        'created_by_user_id' => $operator->id,
    ]);

    $this->get(route('admin.lodgings.index'))
        ->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.lodgings.index'))
        ->assertForbidden();
    $this->actingAs($operator)
        ->get(route('admin.lodgings.index'))
        ->assertOk()
        ->assertSee('Hotel del operativo')
        ->assertSee('Operativo Cibao')
        ->assertSee('Habitaciones y distribución');
});

test('an operator creates and edits an operation lodging from the catalog', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo disponible',
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    $component = Volt::test('admin.lodgings.index')
        ->call('openCreateLodging')
        ->set('lodgingForm.operation_id', $operation->id)
        ->set('lodgingForm.name', 'Alojamiento inicial')
        ->set('lodgingForm.address', 'Avenida Central')
        ->call('saveLodging')
        ->assertHasNoErrors()
        ->assertSee('Alojamiento inicial')
        ->assertSee('Operativo disponible');

    $lodging = OperationLodging::query()->whereBelongsTo($operation)->firstOrFail();

    $component
        ->call('openEditLodging', $lodging->id)
        ->set('lodgingForm.name', 'Alojamiento actualizado')
        ->set('lodgingForm.address', 'Nueva ubicación')
        ->call('saveLodging')
        ->assertHasNoErrors()
        ->assertSee('Alojamiento actualizado');

    expect($lodging->refresh()->name)->toBe('Alojamiento actualizado')
        ->and($lodging->address)->toBe('Nueva ubicación')
        ->and($lodging->operation_id)->toBe($operation->id);
});

test('deleting an active lodging removes its units and distributions', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create(['registered_by_user_id' => $operator->id]);
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    $participant = OperationParticipant::factory()->create([
        'operation_id' => $operation->id,
        'operation_requirement_id' => $requirement->id,
        'member_id' => $member->id,
        'group_id' => $group->id,
        'registered_by_user_id' => $operator->id,
    ]);
    $lodging = OperationLodging::factory()->for($operation)->create(['created_by_user_id' => $operator->id]);
    $unit = OperationLodgingUnit::factory()->for($lodging, 'lodging')->create([
        'type' => VillaType::Room,
        'capacity' => 1,
    ]);
    $assignment = OperationLodgingAssignment::factory()->for($unit, 'unit')->for($participant, 'participant')->create([
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    Volt::test('admin.lodgings.index')
        ->call('deleteLodging', $lodging->id)
        ->assertHasNoErrors()
        ->assertSee('sus unidades y distribuciones fueron eliminados');

    $this->assertModelMissing($lodging);
    $this->assertModelMissing($unit);
    $this->assertModelMissing($assignment);
});

test('a cancelled operation keeps its lodging as immutable history', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'cancelled_at' => now(),
        'cancelled_by_user_id' => $operator->id,
        'cancellation_reason' => 'Cambio de planificación',
        'created_by_user_id' => $operator->id,
    ]);
    $lodging = OperationLodging::factory()->for($operation)->create(['created_by_user_id' => $operator->id]);

    $this->actingAs($operator);

    Volt::test('admin.lodgings.index')
        ->call('deleteLodging', $lodging->id)
        ->assertHasErrors(['lodging'])
        ->assertSee('se conserva como historial');

    $this->assertModelExists($lodging);
});

test('the operation screen exposes lodging configuration and member distribution directly', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo visible',
        'created_by_user_id' => $operator->id,
    ]);
    OperationRequirement::factory()->for($operation)->create(['registered_by_user_id' => $operator->id]);

    $this->actingAs($operator)
        ->get(route('admin.operations.index', ['operativo' => $operation->id]))
        ->assertOk()
        ->assertSee('Configurar alojamiento')
        ->assertSee('Habitaciones y distribución');

    app(ConfigureOperationLodging::class)->handle($operation, ['name' => 'Hotel visible'], $operator);

    $this->get(route('admin.operations.index', ['operativo' => $operation->id]))
        ->assertOk()
        ->assertSee('Hotel visible')
        ->assertSee('Asignar miembros a habitaciones');
});
