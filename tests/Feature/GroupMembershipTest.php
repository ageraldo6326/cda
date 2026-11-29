<?php

use App\Actions\CreateGroupMembership;
use App\Actions\RemoveGroupMembership;
use App\Actions\UpdateGroupMembership;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\Operation;
use App\Models\OperationParticipant;
use App\Models\OperationRequirement;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('allows the same member in different groups when the periods do not overlap', function () {
    $operator = User::factory()->operator()->create();
    $firstGroup = Group::factory()->create(['name' => 'Grupo Alfa']);
    $secondGroup = Group::factory()->create(['name' => 'Grupo Bravo']);
    $member = Member::factory()->for($firstGroup)->create(['full_name' => 'Miembro Programado']);

    app(CreateGroupMembership::class)->handle($firstGroup, $member, [
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-05',
    ], $operator);
    app(CreateGroupMembership::class)->handle($secondGroup, $member, [
        'starts_on' => '2026-12-06',
        'ends_on' => '2026-12-10',
    ], $operator);

    expect($member->groupMemberships()->count())->toBe(2)
        ->and($member->groupMemberships()->pluck('group_id')->all())->toContain($firstGroup->id, $secondGroup->id);
});

it('rejects overlapping group periods and identifies the period to correct', function () {
    $operator = User::factory()->operator()->create();
    $firstGroup = Group::factory()->create(['name' => 'Grupo Alfa']);
    $secondGroup = Group::factory()->create(['name' => 'Grupo Bravo']);
    $member = Member::factory()->for($firstGroup)->create(['full_name' => 'Ana Pérez']);
    GroupMembership::factory()->for($firstGroup)->for($member)->create([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-10',
        'created_by_user_id' => $operator->id,
    ]);

    expect(fn () => app(CreateGroupMembership::class)->handle($secondGroup, $member, [
        'starts_on' => '2026-12-05',
        'ends_on' => '2026-12-12',
    ], $operator))->toThrow(ValidationException::class, 'Ana Pérez ya pertenece a Grupo Alfa del 01/12/2026 al 10/12/2026');

    expect($member->groupMemberships()->count())->toBe(1);
});

it('treats a membership without a final date as perpetual when checking overlaps', function () {
    $operator = User::factory()->operator()->create();
    $firstGroup = Group::factory()->create(['name' => 'Grupo Perpetuo']);
    $secondGroup = Group::factory()->create(['name' => 'Grupo Posterior']);
    $member = Member::factory()->for($firstGroup)->create(['full_name' => 'Miembro Permanente']);

    app(CreateGroupMembership::class)->handle($firstGroup, $member, [
        'starts_on' => '2026-12-01',
        'ends_on' => null,
    ], $operator);

    expect(fn () => app(CreateGroupMembership::class)->handle($secondGroup, $member, [
        'starts_on' => '2027-01-01',
        'ends_on' => '2027-01-31',
    ], $operator))->toThrow(ValidationException::class, 'sin fecha final');

    expect($member->groupMemberships()->count())->toBe(1)
        ->and($member->groupMemberships()->firstOrFail()->ends_on)->toBeNull();
});

it('prevents shortening a membership beyond an active assigned operation', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Alfa']);
    $member = Member::factory()->for($group)->create(['full_name' => 'Luis Gómez']);
    $membership = GroupMembership::factory()->for($group)->for($member)->create([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
        'created_by_user_id' => $operator->id,
    ]);
    $operation = Operation::factory()->create([
        'name' => 'Operativo Navidad',
        'planned_start_at' => '2026-12-24 08:00:00',
        'planned_end_at' => '2026-12-25 18:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 1,
        'registered_by_user_id' => $operator->id,
    ]);
    OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for($member)
        ->for($group)
        ->create(['registered_by_user_id' => $operator->id]);

    expect(fn () => app(UpdateGroupMembership::class)->handle($membership, [
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-20',
    ], $operator))->toThrow(ValidationException::class, 'La vigencia debe cubrir el operativo “Operativo Navidad”');

    expect($membership->refresh()->ends_on->toDateString())->toBe('2026-12-31');
});

it('prevents removing a membership that supports an assigned operation', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Alfa']);
    $member = Member::factory()->for($group)->create(['full_name' => 'Luis Gómez']);
    $membership = GroupMembership::factory()->for($group)->for($member)->create([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
        'created_by_user_id' => $operator->id,
    ]);
    $operation = Operation::factory()->create([
        'name' => 'Operativo Navidad',
        'planned_start_at' => '2026-12-24 08:00:00',
        'planned_end_at' => '2026-12-25 18:00:00',
        'created_by_user_id' => $operator->id,
    ]);
    $requirement = OperationRequirement::factory()->for($operation)->create([
        'required_capacity' => 1,
        'registered_by_user_id' => $operator->id,
    ]);
    OperationParticipant::factory()
        ->for($operation)
        ->for($requirement, 'requirement')
        ->for($member)
        ->for($group)
        ->create(['registered_by_user_id' => $operator->id]);

    expect(fn () => app(RemoveGroupMembership::class)->handle($membership, $operator))
        ->toThrow(ValidationException::class, 'No puedes retirar a Luis Gómez porque esta vigencia respalda el operativo “Operativo Navidad”');

    $this->assertModelExists($membership);
    expect($member->refresh()->group_id)->toBe($group->id);
});
