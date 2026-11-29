<?php

use App\Actions\AssignGroupToOperation;
use App\Actions\BuildOperationGroupAssignmentDashboard;
use App\Actions\CancelOperation;
use App\Actions\CreateOperation;
use App\Actions\RemoveGroupFromOperation;
use App\Actions\ResolveGroupMembersForOperation;
use App\Actions\UpdateOperation;
use App\Enums\OperationRequirementSource;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationAttendance;
use App\Models\OperationGroupQuota;
use App\Models\OperationParticipant;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

function createOperationForGroupAssignment(
    User $operator,
    int $requiredCapacity,
    string $name = 'Operativo objetivo',
    string $startsAt = '2026-12-10T08:00',
    string $endsAt = '2026-12-10T18:00',
): Operation {
    $operation = app(CreateOperation::class)->handle([
        'name' => $name,
        'reason' => 'Apoyo preventivo',
        'location' => 'Distrito Nacional',
        'planned_start_at' => $startsAt,
        'planned_end_at' => $endsAt,
        'source' => OperationRequirementSource::Internal->value,
        'requester_name' => 'Dirección de Operaciones',
        'required_capacity' => $requiredCapacity,
    ], $operator);

    Member::query()
        ->whereDoesntHave('groupMemberships')
        ->each(fn (Member $member) => GroupMembership::query()->create([
            'group_id' => $member->group_id,
            'member_id' => $member->id,
            'starts_on' => '1970-01-01',
            'ends_on' => '2099-12-31',
            'created_by_user_id' => $operator->id,
        ]));

    return $operation;
}

test('assigns complete groups progressively until the operation requirement is complete', function () {
    $operator = User::factory()->operator()->create();
    $firstGroup = Group::factory()->create(['name' => 'Grupo Alfa']);
    $secondGroup = Group::factory()->create(['name' => 'Grupo Bravo']);
    Member::factory()->count(2)->for($firstGroup)->create();
    Member::factory()->for($secondGroup)->create();
    $operation = createOperationForGroupAssignment($operator, 3);

    app(AssignGroupToOperation::class)->handle($operation, $firstGroup, $operator);
    $incompleteDashboard = app(BuildOperationGroupAssignmentDashboard::class)->handle($operation);
    app(AssignGroupToOperation::class)->handle($operation, $secondGroup, $operator);
    $completeDashboard = app(BuildOperationGroupAssignmentDashboard::class)->handle($operation);

    expect($incompleteDashboard['assigned'])->toBe(2)
        ->and($incompleteDashboard['remaining'])->toBe(1)
        ->and($incompleteDashboard['is_complete'])->toBeFalse()
        ->and($completeDashboard['assigned'])->toBe(3)
        ->and($completeDashboard['remaining'])->toBe(0)
        ->and($completeDashboard['is_complete'])->toBeTrue()
        ->and(OperationGroupQuota::query()->where('operation_requirement_id', $operation->requirement->id)->count())->toBe(2)
        ->and(OperationParticipant::query()->where('operation_id', $operation->id)->count())->toBe(3);
});

test('uses the dated group composition instead of the member reference group', function () {
    $operator = User::factory()->operator()->create();
    $referenceGroup = Group::factory()->create(['name' => 'Grupo de referencia']);
    $plannedGroup = Group::factory()->create(['name' => 'Grupo planificado']);
    $member = Member::factory()->for($referenceGroup)->create(['full_name' => 'Miembro temporal']);
    GroupMembership::factory()->for($plannedGroup)->for($member)->create([
        'starts_on' => '2026-12-10',
        'ends_on' => '2026-12-10',
        'created_by_user_id' => $operator->id,
    ]);
    $operation = createOperationForGroupAssignment($operator, 1);
    $resolvedRoster = app(ResolveGroupMembersForOperation::class)->handle($operation, $plannedGroup);
    expect($resolvedRoster['memberships'])->toHaveCount(1);

    app(AssignGroupToOperation::class)->handle($operation, $plannedGroup, $operator);

    $participant = OperationParticipant::query()->where('operation_id', $operation->id)->firstOrFail();
    expect($participant->member_id)->toBe($member->id)
        ->and($participant->group_id)->toBe($plannedGroup->id)
        ->and($member->group_id)->toBe($referenceGroup->id);
});

test('rejects a group member whose dated membership does not cover the whole operation', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo parcial']);
    $member = Member::factory()->for($group)->create(['full_name' => 'Miembro con vigencia corta']);
    GroupMembership::factory()->for($group)->for($member)->create([
        'starts_on' => '2026-12-10',
        'ends_on' => '2026-12-10',
        'created_by_user_id' => $operator->id,
    ]);
    $operation = createOperationForGroupAssignment(
        $operator,
        1,
        'Operativo de dos días',
        '2026-12-10T08:00',
        '2026-12-11T18:00',
    );

    expect(fn () => app(AssignGroupToOperation::class)->handle($operation, $group, $operator))
        ->toThrow(ValidationException::class, 'Miembro con vigencia corta pertenece al grupo solo hasta el 10/12/2026');

    expect(OperationParticipant::query()->where('operation_id', $operation->id)->count())->toBe(0);
});

test('rejects a group and identifies every member assigned to an overlapping operation', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo con conflicto']);
    $conflictedMember = Member::factory()->for($group)->create(['full_name' => 'María Conflicto']);
    $otherMember = Member::factory()->for($group)->create(['full_name' => 'Luis Disponible']);
    $conflictingOperation = createOperationForGroupAssignment($operator, 2, 'Operativo ya programado');
    app(AssignGroupToOperation::class)->handle($conflictingOperation, $group, $operator);
    $targetOperation = createOperationForGroupAssignment($operator, 2, 'Operativo nuevo');

    expect(fn () => app(AssignGroupToOperation::class)->handle($targetOperation, $group, $operator))
        ->toThrow(ValidationException::class, 'María Conflicto no está disponible: ya participa en “Operativo ya programado”');

    expect(OperationParticipant::query()->where('operation_id', $targetOperation->id)->count())->toBe(0)
        ->and(OperationGroupQuota::query()->where('operation_requirement_id', $targetOperation->requirement->id)->count())->toBe(0)
        ->and($conflictedMember->group_id)->toBe($group->id)
        ->and($otherMember->group_id)->toBe($group->id);
});

test('allows the same group to participate in operations whose dates do not overlap', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    Member::factory()->count(2)->for($group)->create();
    $firstOperation = createOperationForGroupAssignment($operator, 2, 'Primer operativo');
    $laterOperation = createOperationForGroupAssignment(
        $operator,
        2,
        'Operativo posterior',
        '2026-12-10T18:00',
        '2026-12-11T08:00',
    );

    app(AssignGroupToOperation::class)->handle($firstOperation, $group, $operator);
    app(AssignGroupToOperation::class)->handle($laterOperation, $group, $operator);

    expect(OperationParticipant::query()->where('operation_id', $laterOperation->id)->count())->toBe(2);
});

test('revalidates every assigned member before changing operation dates', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Alfa']);
    Member::factory()->for($group)->create(['full_name' => 'Miembro Programado']);
    $operation = createOperationForGroupAssignment(
        $operator,
        1,
        'Operativo editable',
        '2026-12-10T08:00',
        '2026-12-10T18:00',
    );
    $otherOperation = createOperationForGroupAssignment(
        $operator,
        1,
        'Operativo del día siguiente',
        '2026-12-11T08:00',
        '2026-12-11T18:00',
    );
    app(AssignGroupToOperation::class)->handle($operation, $group, $operator);
    app(AssignGroupToOperation::class)->handle($otherOperation, $group, $operator);

    expect(fn () => app(UpdateOperation::class)->handle($operation, [
        'name' => 'Operativo editable',
        'reason' => 'Apoyo preventivo',
        'location' => 'Distrito Nacional',
        'planned_start_at' => '2026-12-10T08:00',
        'planned_end_at' => '2026-12-11T12:00',
        'source' => OperationRequirementSource::Internal->value,
        'requester_name' => 'Dirección de Operaciones',
        'required_capacity' => 1,
    ], $operator))->toThrow(ValidationException::class, 'Miembro Programado no está disponible en las nuevas fechas');

    expect($operation->refresh()->planned_end_at->setTimezone('America/Santo_Domingo')->format('Y-m-d\TH:i'))
        ->toBe('2026-12-10T18:00');
});

test('requires assigned groups to be removed before reducing the operation total', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    Member::factory()->count(2)->for($group)->create();
    $operation = createOperationForGroupAssignment($operator, 2);
    app(AssignGroupToOperation::class)->handle($operation, $group, $operator);

    expect(fn () => app(UpdateOperation::class)->handle($operation, [
        'name' => 'Operativo objetivo',
        'reason' => 'Apoyo preventivo',
        'location' => 'Distrito Nacional',
        'planned_start_at' => '2026-12-10T08:00',
        'planned_end_at' => '2026-12-10T18:00',
        'source' => OperationRequirementSource::Internal->value,
        'requester_name' => 'Dirección de Operaciones',
        'required_capacity' => 1,
    ], $operator))->toThrow(ValidationException::class, 'Retira grupos primero');

    expect($operation->requirement->refresh()->required_capacity)->toBe(2);
});

test('cancelling an operation releases its members and preserves assignment history', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Alfa']);
    Member::factory()->for($group)->create();
    $cancelledOperation = createOperationForGroupAssignment($operator, 1, 'Operativo cancelado');
    $targetOperation = createOperationForGroupAssignment($operator, 1, 'Operativo disponible');
    app(AssignGroupToOperation::class)->handle($cancelledOperation, $group, $operator);

    expect(fn () => app(AssignGroupToOperation::class)->handle($targetOperation, $group, $operator))
        ->toThrow(ValidationException::class, 'no está disponible');

    app(CancelOperation::class)->handle(
        $cancelledOperation,
        'El operativo fue suspendido por decisión del mando.',
        $operator,
    );
    app(AssignGroupToOperation::class)->handle($targetOperation, $group, $operator);

    $cancelledOperation->refresh();
    expect($cancelledOperation->isCancelled())->toBeTrue()
        ->and($cancelledOperation->cancelled_by_user_id)->toBe($operator->id)
        ->and($cancelledOperation->cancellation_reason)->toBe('El operativo fue suspendido por decisión del mando.')
        ->and(OperationParticipant::query()->where('operation_id', $cancelledOperation->id)->count())->toBe(1)
        ->and(OperationGroupQuota::query()->where('operation_requirement_id', $cancelledOperation->requirement->id)->count())->toBe(1)
        ->and(OperationParticipant::query()->where('operation_id', $targetOperation->id)->count())->toBe(1);
});

test('rejects new group assignments after an operation is cancelled', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    Member::factory()->for($group)->create();
    $operation = createOperationForGroupAssignment($operator, 1);
    app(CancelOperation::class)->handle(
        $operation,
        'El operativo ya no será realizado en la fecha indicada.',
        $operator,
    );

    expect(fn () => app(AssignGroupToOperation::class)->handle($operation, $group, $operator))
        ->toThrow(ValidationException::class, 'operativo cancelado');

    expect(OperationParticipant::query()->where('operation_id', $operation->id)->count())->toBe(0);
});

test('rejects a complete group when its members exceed the remaining requirement', function () {
    $operator = User::factory()->operator()->create();
    $smallGroup = Group::factory()->create(['name' => 'Grupo pequeño']);
    $largeGroup = Group::factory()->create(['name' => 'Grupo grande']);
    Member::factory()->for($smallGroup)->create();
    Member::factory()->count(2)->for($largeGroup)->create();
    $operation = createOperationForGroupAssignment($operator, 2);
    app(AssignGroupToOperation::class)->handle($operation, $smallGroup, $operator);

    expect(fn () => app(AssignGroupToOperation::class)->handle($operation, $largeGroup, $operator))
        ->toThrow(ValidationException::class, 'Grupo grande tiene 2 miembros y solo quedan 1 por asignar');

    expect(OperationParticipant::query()->where('operation_id', $operation->id)->count())->toBe(1);
});

test('removes an assigned group only before attendance or lodging begins', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Alfa']);
    Member::factory()->for($group)->create();
    $operation = createOperationForGroupAssignment($operator, 1);
    app(AssignGroupToOperation::class)->handle($operation, $group, $operator);
    $participant = OperationParticipant::query()->where('operation_id', $operation->id)->firstOrFail();
    OperationAttendance::factory()->for($participant, 'participant')->create();

    expect(fn () => app(RemoveGroupFromOperation::class)->handle($operation, $group, $operator))
        ->toThrow(ValidationException::class, 'ya tiene asistencia o hospedaje registrado');

    expect(OperationParticipant::query()->where('operation_id', $operation->id)->count())->toBe(1)
        ->and(OperationGroupQuota::query()->where('operation_requirement_id', $operation->requirement->id)->count())->toBe(1);
});

test('removing a group releases all its members for another operation', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo liberado']);
    Member::factory()->count(2)->for($group)->create();
    $firstOperation = createOperationForGroupAssignment($operator, 2, 'Primer operativo');
    $secondOperation = createOperationForGroupAssignment($operator, 2, 'Segundo operativo');
    app(AssignGroupToOperation::class)->handle($firstOperation, $group, $operator);

    app(RemoveGroupFromOperation::class)->handle($firstOperation, $group, $operator);
    app(AssignGroupToOperation::class)->handle($secondOperation, $group, $operator);

    expect(OperationParticipant::query()->where('operation_id', $firstOperation->id)->count())->toBe(0)
        ->and(OperationGroupQuota::query()->where('operation_requirement_id', $firstOperation->requirement->id)->count())->toBe(0)
        ->and(OperationParticipant::query()->where('operation_id', $secondOperation->id)->count())->toBe(2);
});

test('the assignment screen shows progress and specific availability conflicts', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Alfa']);
    Member::factory()->for($group)->create(['full_name' => 'Miembro Ocupado']);
    $conflictingOperation = createOperationForGroupAssignment($operator, 1, 'Operativo en curso');
    app(AssignGroupToOperation::class)->handle($conflictingOperation, $group, $operator);
    $targetOperation = createOperationForGroupAssignment($operator, 1, 'Operativo pendiente');
    $this->actingAs($operator);

    Volt::test('admin.operations.assignments')
        ->set('operationId', $targetOperation->id)
        ->assertSee('Asignación incompleta')
        ->assertSee('Miembro Ocupado ya participa en “Operativo en curso”')
        ->assertSee('Conflictos que debes corregir');
});

test('assignment routes require an active internal user', function () {
    $operator = User::factory()->operator()->create();
    createOperationForGroupAssignment($operator, 1);

    $this->get(route('admin.operations.assignments'))->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.operations.assignments'))
        ->assertForbidden();
    $this->actingAs($operator)
        ->get(route('admin.operations.assignments'))
        ->assertOk()
        ->assertSee('Asignación de grupos');
});
