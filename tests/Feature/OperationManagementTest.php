<?php

use App\Actions\AddOperationParticipants;
use App\Actions\BuildOperationControlDashboard;
use App\Actions\CheckInOperationParticipant;
use App\Actions\CheckOutOperationParticipant;
use App\Actions\ClearOperationParticipantNoShow;
use App\Actions\CreateOperation;
use App\Actions\MarkOperationParticipantNoShow;
use App\Enums\OperationAttendanceEventType;
use App\Enums\OperationRequirementSource;
use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationAttendance;
use App\Models\OperationAttendanceEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

function createTestOperation(User $operator, Group $group, array $overrides = []): Operation
{
    return app(CreateOperation::class)->handle([
        'name' => 'Operativo Faro',
        'reason' => 'Apoyo preventivo',
        'location' => 'Santo Domingo Este',
        'planned_start_at' => '2026-12-10T08:00',
        'planned_end_at' => '2026-12-12T18:00',
        'source' => OperationRequirementSource::Internal->value,
        'requester_name' => 'Dirección de Operaciones',
        'required_capacity' => 2,
        ...$overrides,
    ], $operator);
}

test('an internal user creates an operation with a total requirement and no group assignments', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();

    $operation = createTestOperation($operator, $group, [
        'source' => OperationRequirementSource::External->value,
        'requester_name' => 'Institución solicitante',
    ]);

    expect($operation->requirement->source)->toBe(OperationRequirementSource::External)
        ->and($operation->requirement->requester_name)->toBe('Institución solicitante')
        ->and($operation->requirement->required_capacity)->toBe(2)
        ->and($operation->requirement->groupQuotas)->toHaveCount(0);
});

test('entry retries are idempotent and a participant can return in another period', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    $operation = createTestOperation($operator, $group);
    $participant = app(AddOperationParticipants::class)->handle($operation, [[
        'member_id' => $member->id,
        'requires_lodging' => false,
    ]], $operator)->firstOrFail();

    $firstEntry = app(CheckInOperationParticipant::class)->handle($participant, $operator);
    $retryEntry = app(CheckInOperationParticipant::class)->handle($participant, $operator);
    $firstExit = app(CheckOutOperationParticipant::class)->handle($participant, $operator);
    $retryExit = app(CheckOutOperationParticipant::class)->handle($participant, $operator);
    $this->travel(1)->day();
    $secondEntry = app(CheckInOperationParticipant::class)->handle($participant, $operator);
    $dashboard = app(BuildOperationControlDashboard::class)->handle($operation);

    expect($retryEntry->id)->toBe($firstEntry->id)
        ->and($retryExit->id)->toBe($firstExit->id)
        ->and($secondEntry->id)->not->toBe($firstEntry->id)
        ->and(OperationAttendance::query()->count())->toBe(2)
        ->and(OperationAttendance::query()->whereNull('checked_out_at')->count())->toBe(1)
        ->and($dashboard['metrics']['attended'])->toBe(1)
        ->and($dashboard['metrics']['in_service'])->toBe(1);
});

test('a no show requires its presentation time and correction preserves history', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 07:30:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    $operation = createTestOperation($operator, $group);
    $participant = app(AddOperationParticipants::class)->handle($operation, [[
        'member_id' => $member->id,
        'requires_lodging' => false,
    ]], $operator)->firstOrFail();

    expect(fn () => app(MarkOperationParticipantNoShow::class)->handle($participant, $operator))
        ->toThrow(ValidationException::class, 'hora prevista');

    $this->travelTo(CarbonImmutable::parse('2026-12-10 08:30:00', 'America/Santo_Domingo'));
    app(MarkOperationParticipantNoShow::class)->handle($participant, $operator);

    expect(fn () => app(CheckInOperationParticipant::class)->handle($participant, $operator))
        ->toThrow(ValidationException::class, 'Corrige primero');

    app(ClearOperationParticipantNoShow::class)->handle($participant, $operator);
    app(CheckInOperationParticipant::class)->handle($participant, $operator);

    expect($participant->refresh()->no_show_at)->toBeNull()
        ->and(OperationAttendanceEvent::query()->pluck('type')->map(
            fn (OperationAttendanceEventType $type): string => $type->value,
        )->all())->toBe([
            OperationAttendanceEventType::NoShowMarked->value,
            OperationAttendanceEventType::NoShowCleared->value,
        ])
        ->and(OperationAttendance::query()->count())->toBe(1);
});

test('dashboard uses the registered group snapshot and counts unique attendees', function () {
    $operator = User::factory()->operator()->create();
    $registeredGroup = Group::factory()->create();
    $newGroup = Group::factory()->create();
    $member = Member::factory()->for($registeredGroup)->create();
    $operation = createTestOperation($operator, $registeredGroup, [
        'required_capacity' => 1,
    ]);
    $participant = app(AddOperationParticipants::class)->handle($operation, [[
        'member_id' => $member->id,
        'requires_lodging' => false,
    ]], $operator)->firstOrFail();
    OperationAttendance::factory()->closed()->for($participant, 'participant')->create();
    OperationAttendance::factory()->closed()->for($participant, 'participant')->create();
    $member->update(['group_id' => $newGroup->id]);

    $dashboard = app(BuildOperationControlDashboard::class)->handle($operation, $registeredGroup->id);

    expect($dashboard['metrics']['registered'])->toBe(1)
        ->and($dashboard['metrics']['attended'])->toBe(1)
        ->and($dashboard['metrics']['retired'])->toBe(1)
        ->and($dashboard['metrics']['lodging_not_required'])->toBe(1)
        ->and($dashboard['metrics']['lodging_unassigned'])->toBe(0)
        ->and($dashboard['metrics']['lodging_assigned'])->toBe(0)
        ->and($dashboard['group_indicators']->first()['group_name'])->toBe($registeredGroup->name)
        ->and($participant->refresh()->group_id)->toBe($registeredGroup->id);
});

test('operation management requires internal access', function () {
    $operator = User::factory()->operator()->create();

    $this->get(route('admin.operations.index'))->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.operations.index'))
        ->assertForbidden();
    $this->actingAs($operator)
        ->get(route('admin.operations.index'))
        ->assertOk()
        ->assertSee('Control operativo')
        ->assertSee('Asistencia a operativos')
        ->assertDontSee('SDD-04 ampliado');
});

test('an operator can create an operation from the screen', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $this->actingAs($operator);

    Volt::test('admin.operations.index')
        ->call('openCreateOperation')
        ->set('operationForm.name', 'Operativo desde pantalla')
        ->set('operationForm.reason', 'Control preventivo')
        ->set('operationForm.location', 'Distrito Nacional')
        ->set('operationForm.planned_start_at', '2026-12-10T08:00')
        ->set('operationForm.planned_end_at', '2026-12-10T18:00')
        ->set('operationForm.requester_name', 'Comando interno')
        ->set('operationForm.required_capacity', 3)
        ->call('saveOperation')
        ->assertHasNoErrors()
        ->assertSee('Operativo desde pantalla');

    expect(Operation::query()->where('name', 'Operativo desde pantalla')->exists())->toBeTrue();
});

test('an operator can update an operation from the screen', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $operation = createTestOperation($operator, $group);
    $this->actingAs($operator);

    Volt::test('admin.operations.index')
        ->set('operationId', $operation->id)
        ->call('openEditOperation')
        ->assertSet('editingOperationId', $operation->id)
        ->set('operationForm.name', 'Operativo actualizado')
        ->set('operationForm.required_capacity', 4)
        ->call('saveOperation')
        ->assertHasNoErrors()
        ->assertSee('Operativo actualizado');

    expect($operation->refresh()->name)->toBe('Operativo actualizado')
        ->and($operation->requirement->refresh()->required_capacity)->toBe(4);
});

test('operation dashboard matches attendance controls and reverses an open check-in', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create(['full_name' => 'Miembro de Control']);
    $operation = createTestOperation($operator, $group, ['required_capacity' => 1]);
    $participant = app(AddOperationParticipants::class)->handle($operation, [[
        'member_id' => $member->id,
        'requires_lodging' => false,
    ]], $operator)->firstOrFail();
    $this->actingAs($operator);

    $component = Volt::test('admin.operations.index')
        ->set('operationId', $operation->id)
        ->assertSee('Confirmar check-in')
        ->assertSee('Confirmar check-out')
        ->assertSee('Registrar inasistencia')
        ->call('recordEntry', $participant->id)
        ->assertHasNoErrors()
        ->assertSee('Check-in registrado')
        ->assertSee('Confirmar check-out')
        ->assertSee('Revertir check-in por error')
        ->call('reverseEntry', $participant->id)
        ->assertHasNoErrors()
        ->assertSee('El check-in de Miembro de Control fue revertido')
        ->assertSee('Confirmar check-in')
        ->assertSee('Check-in original archivado')
        ->assertSee('Check-in revertido por error');

    expect(OperationAttendance::query()->where('operation_participant_id', $participant->id)->count())->toBe(0)
        ->and(OperationAttendanceEvent::query()
            ->where('operation_participant_id', $participant->id)
            ->orderBy('id')
            ->pluck('type')
            ->map(fn (OperationAttendanceEventType $type): string => $type->value)
            ->all())
        ->toBe([
            OperationAttendanceEventType::CheckInRecorded->value,
            OperationAttendanceEventType::CheckInReversed->value,
        ]);
});
