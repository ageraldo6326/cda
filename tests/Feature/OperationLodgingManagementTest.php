<?php

use App\Actions\AssignOperationLodgingUnit;
use App\Actions\ConfigureOperationLodging;
use App\Actions\RemoveGroupFromOperation;
use App\Actions\SaveOperationLodgingUnit;
use App\Enums\VillaType;
use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationGroupQuota;
use App\Models\OperationLodging;
use App\Models\OperationLodgingAssignment;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

test('the operation lodging screen requires an active internal account', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    OperationRequirement::factory()->for($operation)->create(['registered_by_user_id' => $operator->id]);

    $this->get(route('admin.operations.lodging', $operation))
        ->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.operations.lodging', $operation))
        ->assertForbidden();
    $this->actingAs($operator)
        ->get(route('admin.operations.lodging', $operation))
        ->assertOk()
        ->assertSee('Este operativo no tiene alojamiento');
});

test('an operator defines a structure and distributes a complete group from the screen', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create([
        'name' => 'Operativo con estructura propia',
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 2,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create(['name' => 'Grupo alojado']);
    $members = Member::factory()->count(2)->for($group)->create();
    $participants = $members->map(fn (Member $member) => OperationParticipant::factory()->create([
        'operation_id' => $operation->id,
        'operation_requirement_id' => $requirement->id,
        'member_id' => $member->id,
        'group_id' => $group->id,
        'registered_by_user_id' => $operator->id,
    ]));

    $this->actingAs($operator);

    $component = Volt::test('admin.operations.lodging', ['operation' => $operation])
        ->call('openLodgingForm')
        ->set('lodgingForm.name', 'Sede temporal del operativo')
        ->set('lodgingForm.address', 'Kilómetro 12')
        ->call('saveLodging')
        ->assertHasNoErrors()
        ->call('openCreateUnit')
        ->set('unitForm.name', 'Habitación Alfa')
        ->set('unitForm.type', VillaType::Room->value)
        ->set('unitForm.capacity', 2)
        ->call('saveUnit')
        ->assertHasNoErrors();

    $component
        ->assertSeeHtml('wire:model.change.live="selectedGroupId"')
        ->assertSeeHtml('wire:model.change.live="selectedUnitId"')
        ->assertSeeHtml('wire:model.change.live.number="selectedParticipantIds"');

    $unitId = OperationLodging::query()->where('operation_id', $operation->id)->firstOrFail()->units()->value('id');

    $component
        ->set('selectedGroupId', $group->id)
        ->assertSet('selectedParticipantIds', $participants->pluck('id')->all())
        ->assertSeeHtml('value="'.$participants->first()->id.'" checked')
        ->assertSeeHtml('value="'.$participants->last()->id.'" checked')
        ->assertSee('Asignar 2 miembros')
        ->set('selectedUnitId', $unitId)
        ->call('assignSelected')
        ->assertHasNoErrors()
        ->assertSee('Habitación Alfa')
        ->assertSee('Grupo alojado');

    expect(OperationLodgingAssignment::query()->count())->toBe(2)
        ->and(OperationParticipant::query()->whereKey($participants->pluck('id'))->where('requires_lodging', true)->count())->toBe(2);

    Volt::test('admin.operations.index')
        ->set('operationId', $operation->id)
        ->assertSee('Sede temporal del operativo')
        ->assertSee('Habitación Alfa')
        ->assertSee('Sin alojamiento requerido')
        ->assertSee('Requieren habitación')
        ->assertSee('Con habitación asignada')
        ->assertSee('Habitación: Habitación Alfa')
        ->assertSee('0 miembros seleccionados')
        ->assertSee('Marca las casillas de las personas que deseas actualizar.')
        ->assertSeeHtml('wire:model.change.live="selectedParticipantIds"')
        ->assertSee('2 de 2 plazas asignadas');
});

test('unit capacity rejects an oversized distribution without partial assignments', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 2,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create();
    $members = Member::factory()->count(2)->for($group)->create();
    $participants = $members->map(fn (Member $member) => OperationParticipant::factory()->create([
        'operation_id' => $operation->id,
        'operation_requirement_id' => $requirement->id,
        'member_id' => $member->id,
        'group_id' => $group->id,
        'registered_by_user_id' => $operator->id,
    ]));
    app(ConfigureOperationLodging::class)->handle($operation, ['name' => 'Sede pequeña'], $operator);
    $unit = app(SaveOperationLodgingUnit::class)->handle($operation, [
        'name' => 'Habitación única',
        'type' => VillaType::Room->value,
        'capacity' => 1,
    ], $operator);

    expect(fn () => app(AssignOperationLodgingUnit::class)->handle(
        $operation,
        $unit,
        $participants->pluck('id')->all(),
        $operator,
    ))->toThrow(ValidationException::class, 'tiene 1 plazas disponibles');

    expect(OperationLodgingAssignment::query()->count())->toBe(0)
        ->and(OperationParticipant::query()->whereKey($participants->pluck('id'))->where('requires_lodging', true)->count())->toBe(0);
});

test('different operations keep independent structures and distributions', function () {
    $operator = User::factory()->operator()->create();
    $firstOperation = Operation::factory()->create(['name' => 'Primer operativo', 'created_by_user_id' => $operator->id]);
    $secondOperation = Operation::factory()->create([
        'name' => 'Segundo operativo',
        'planned_start_at' => now()->addDays(4),
        'planned_end_at' => now()->addDays(5),
        'created_by_user_id' => $operator->id,
    ]);
    $firstRequirement = OperationRequirement::factory()->for($firstOperation)->create(['registered_by_user_id' => $operator->id]);
    $secondRequirement = OperationRequirement::factory()->for($secondOperation)->create(['registered_by_user_id' => $operator->id]);
    $firstGroup = Group::factory()->create();
    $secondGroup = Group::factory()->create();
    $firstMember = Member::factory()->for($firstGroup)->create();
    $secondMember = Member::factory()->for($secondGroup)->create();
    $firstParticipant = OperationParticipant::factory()->create([
        'operation_id' => $firstOperation->id,
        'operation_requirement_id' => $firstRequirement->id,
        'member_id' => $firstMember->id,
        'group_id' => $firstGroup->id,
        'registered_by_user_id' => $operator->id,
    ]);
    $secondParticipant = OperationParticipant::factory()->create([
        'operation_id' => $secondOperation->id,
        'operation_requirement_id' => $secondRequirement->id,
        'member_id' => $secondMember->id,
        'group_id' => $secondGroup->id,
        'registered_by_user_id' => $operator->id,
    ]);
    app(ConfigureOperationLodging::class)->handle($firstOperation, ['name' => 'Misma sede'], $operator);
    app(ConfigureOperationLodging::class)->handle($secondOperation, ['name' => 'Misma sede'], $operator);
    $firstUnit = app(SaveOperationLodgingUnit::class)->handle($firstOperation, [
        'name' => 'Habitación 1',
        'type' => VillaType::Room->value,
        'capacity' => 1,
    ], $operator);
    $secondUnit = app(SaveOperationLodgingUnit::class)->handle($secondOperation, [
        'name' => 'Habitación 1',
        'type' => VillaType::Room->value,
        'capacity' => 1,
    ], $operator);

    app(AssignOperationLodgingUnit::class)->handle($firstOperation, $firstUnit, [$firstParticipant->id], $operator);
    app(AssignOperationLodgingUnit::class)->handle($secondOperation, $secondUnit, [$secondParticipant->id], $operator);

    expect($firstUnit->id)->not->toBe($secondUnit->id)
        ->and($firstParticipant->refresh()->lodgingAssignment->operation_lodging_unit_id)->toBe($firstUnit->id)
        ->and($secondParticipant->refresh()->lodgingAssignment->operation_lodging_unit_id)->toBe($secondUnit->id);
});

test('an assigned lodging place prevents removing its group from the operation', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create(['registered_by_user_id' => $operator->id]);
    $group = Group::factory()->create(['name' => 'Grupo protegido']);
    $member = Member::factory()->for($group)->create();
    $participant = OperationParticipant::factory()->create([
        'operation_id' => $operation->id,
        'operation_requirement_id' => $requirement->id,
        'member_id' => $member->id,
        'group_id' => $group->id,
        'registered_by_user_id' => $operator->id,
    ]);
    OperationGroupQuota::factory()->create([
        'operation_requirement_id' => $requirement->id,
        'group_id' => $group->id,
        'required_capacity' => 1,
    ]);
    app(ConfigureOperationLodging::class)->handle($operation, ['name' => 'Sede protegida'], $operator);
    $unit = app(SaveOperationLodgingUnit::class)->handle($operation, [
        'name' => 'Villa protegida',
        'type' => VillaType::Villa->value,
        'capacity' => 1,
    ], $operator);
    app(AssignOperationLodgingUnit::class)->handle($operation, $unit, [$participant->id], $operator);

    expect(fn () => app(RemoveGroupFromOperation::class)->handle($operation, $group, $operator))
        ->toThrow(ValidationException::class, 'ya tiene asistencia o hospedaje registrado');

    expect($participant->refresh()->lodgingAssignment)->not->toBeNull();
});
