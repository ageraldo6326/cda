<?php

use App\Enums\OperationAttendanceEventType;
use App\Models\Group;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationAttendance;
use App\Models\OperationAttendanceEvent;
use App\Models\OperationGroupQuota;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Livewire\Volt\Volt;

it('requires an active internal user to open operation attendance', function () {
    $operation = Operation::factory()->create();

    $this->get(route('admin.operations.attendance', $operation))->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->member()->create())
        ->get(route('admin.operations.attendance', $operation))
        ->assertForbidden();
});

it('finds assigned members by group and identification number', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 2,
        'registered_by_user_id' => $operator->id,
    ]);
    $firstGroup = Group::factory()->create(['name' => 'Grupo Alfa']);
    $secondGroup = Group::factory()->create(['name' => 'Grupo Bravo']);
    $firstMember = Member::factory()->for($firstGroup)->create([
        'full_name' => 'Ana Localizable',
        'identification_number' => '00112345678',
    ]);
    $secondMember = Member::factory()->for($secondGroup)->create([
        'full_name' => 'Luis Oculto',
        'identification_number' => '00212345678',
    ]);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($firstGroup)->create(['required_capacity' => 1]);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($secondGroup)->create(['required_capacity' => 1]);
    OperationParticipant::factory()->for($operation)->for($requirement, 'requirement')->for($firstMember, 'member')->for($firstGroup)->create(['registered_by_user_id' => $operator->id]);
    OperationParticipant::factory()->for($operation)->for($requirement, 'requirement')->for($secondMember, 'member')->for($secondGroup)->create(['registered_by_user_id' => $operator->id]);
    $this->actingAs($operator);

    Volt::test('admin.operations.attendance', ['operation' => $operation])
        ->assertSee('Ana Localizable')
        ->assertSee('Luis Oculto')
        ->set('groupId', $firstGroup->id)
        ->assertSee('Ana Localizable')
        ->assertDontSee('Luis Oculto')
        ->set('search', '001-1234567-8')
        ->assertSee('Ana Localizable');
});

it('registers confirmed check-in and check-out from the operation screen', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 1,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create(['full_name' => 'Miembro Asistente']);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($group)->create(['required_capacity' => 1]);
    $participant = OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for($member)
        ->for($group)
        ->create(['registered_by_user_id' => $operator->id]);
    $this->actingAs($operator);

    $component = Volt::test('admin.operations.attendance', ['operation' => $operation])
        ->assertSee('¿Confirmas el check-in de Miembro Asistente?')
        ->call('recordEntry', $participant->id)
        ->assertHasNoErrors()
        ->assertSee('Check-in registrado')
        ->assertSee('Confirmar check-out')
        ->assertSee('Revertir check-in por error');

    $attendance = OperationAttendance::query()->where('operation_participant_id', $participant->id)->firstOrFail();
    expect($attendance->checked_in_at)->not->toBeNull()
        ->and($attendance->checked_out_at)->toBeNull();

    $component
        ->assertSee('¿Confirmas el check-out de Miembro Asistente?')
        ->call('recordExit', $participant->id)
        ->assertHasNoErrors();

    expect($attendance->refresh()->checked_out_at)->not->toBeNull();
});

it('reverts an open check-in and preserves the correction history', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 1,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create(['full_name' => 'Entrada Equivocada']);
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($group)->create(['required_capacity' => 1]);
    $participant = OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for($member)
        ->for($group)
        ->create(['registered_by_user_id' => $operator->id]);
    $this->actingAs($operator);

    $component = Volt::test('admin.operations.attendance', ['operation' => $operation])
        ->call('recordEntry', $participant->id)
        ->assertHasNoErrors()
        ->call('reverseEntry', $participant->id)
        ->assertHasNoErrors()
        ->assertSee('El check-in de Entrada Equivocada fue revertido')
        ->assertSee('Confirmar check-in')
        ->assertSee('Check-in original archivado')
        ->assertSee('Check-in revertido por error')
        ->assertDontSee('Check-in registrado');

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

it('does not reverse a check-in after its check-out was registered', function () {
    $operator = User::factory()->operator()->create();
    $operation = Operation::factory()->create(['created_by_user_id' => $operator->id]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 1,
        'registered_by_user_id' => $operator->id,
    ]);
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    OperationGroupQuota::factory()->for($requirement, 'requirement')->for($group)->create(['required_capacity' => 1]);
    $participant = OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for($member)
        ->for($group)
        ->create(['registered_by_user_id' => $operator->id]);
    $this->actingAs($operator);

    $component = Volt::test('admin.operations.attendance', ['operation' => $operation])
        ->call('recordEntry', $participant->id)
        ->call('recordExit', $participant->id)
        ->call('reverseEntry', $participant->id)
        ->assertHasErrors(['participant']);

    expect(OperationAttendance::query()
        ->where('operation_participant_id', $participant->id)
        ->whereNotNull('checked_out_at')
        ->count())->toBe(1)
        ->and(OperationAttendanceEvent::query()->where('operation_participant_id', $participant->id)->count())->toBe(0);
});
