<?php

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\MilitaryRank;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Volt\Volt;

test('an operator creates and renames an empty group', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator);

    $component = Volt::test('admin.groups.index')
        ->set('groupName', 'Delegación Este')
        ->set('membershipStartsOn', '2026-12-01')
        ->set('membershipEndsOn', '')
        ->call('saveGroup')
        ->assertHasNoErrors();

    $group = Group::query()->where('name', 'Delegación Este')->firstOrFail();

    $component
        ->assertSet('selectedGroupId', $group->id)
        ->call('openEditGroup')
        ->set('groupName', 'Delegación Oriental')
        ->call('saveGroup')
        ->assertHasNoErrors();

    expect($group->refresh()->name)->toBe('Delegación Oriental')
        ->and($group->members()->count())->toBe(0);
});

test('plans an existing member in another group for a non-overlapping period', function () {
    $operator = User::factory()->operator()->create();
    $originGroup = Group::factory()->create(['name' => 'Grupo Origen']);
    $destinationGroup = Group::factory()->create(['name' => 'Grupo Destino']);
    $member = Member::factory()->for($originGroup)->create();
    GroupMembership::factory()->for($originGroup)->for($member)->create([
        'starts_on' => '2026-11-01',
        'ends_on' => '2026-11-30',
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    $component = Volt::test('admin.groups.index')
        ->call('selectGroup', $destinationGroup->id)
        ->call('selectExistingMember', $member->id)
        ->set('membershipStartsOn', '2026-12-01')
        ->set('membershipEndsOn', '2026-12-10')
        ->call('assignSelectedMember')
        ->assertHasNoErrors();

    expect($member->refresh()->group_id)->toBe($originGroup->id);
    $component->assertSet('selectedMemberId', null);
    $this->assertDatabaseHas('group_memberships', [
        'member_id' => $member->id,
        'group_id' => $destinationGroup->id,
        'starts_on' => '2026-12-01 00:00:00',
        'ends_on' => '2026-12-10 00:00:00',
    ]);
});

test('plans a perpetual membership when the final date is omitted', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create(['name' => 'Grupo Perpetuo']);
    $member = Member::factory()->create(['group_id' => null]);

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->call('selectExistingMember', $member->id)
        ->set('membershipStartsOn', '2026-12-01')
        ->set('membershipEndsOn', '')
        ->call('assignSelectedMember')
        ->assertHasNoErrors()
        ->assertSee('Perpetuo');

    $this->assertDatabaseHas('group_memberships', [
        'member_id' => $member->id,
        'group_id' => $group->id,
        'starts_on' => '2026-12-01 00:00:00',
        'ends_on' => null,
    ]);
    expect($member->refresh()->group_id)->toBe($group->id);
});

test('an operator changes a finite membership to perpetual', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    $membership = GroupMembership::factory()->for($group)->for($member)->create([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-31',
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->call('openEditMembership', $membership->id)
        ->set('membershipEndsOn', '')
        ->call('saveMembershipPeriod')
        ->assertHasNoErrors()
        ->assertSee('Perpetuo');

    expect($membership->refresh()->ends_on)->toBeNull();
});

test('rejects a member whose group period overlaps the requested dates', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create();
    GroupMembership::factory()->for($group)->for($member)->create([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-10',
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->call('selectExistingMember', $member->id)
        ->set('membershipStartsOn', '2026-12-05')
        ->set('membershipEndsOn', '2026-12-06')
        ->call('assignSelectedMember')
        ->assertHasErrors(['membershipPeriod']);

    expect($member->groupMemberships()->count())->toBe(1);
});

test('a member created from a group is incorporated with the group preselected', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $rank = MilitaryRank::factory()->create();

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->set('memberSearch', 'persona no registrada')
        ->call('openCreateMemberForGroup')
        ->assertSet('memberForm.groupId', $group->id)
        ->assertSet('memberSearch', 'persona no registrada')
        ->set('memberForm.fullName', 'Nuevo Integrante')
        ->set('memberForm.identificationNumber', '402-1234567-8')
        ->set('memberForm.phone', '809-555-0104')
        ->set('memberForm.militaryRankId', $rank->id)
        ->set('membershipStartsOn', '2026-12-01')
        ->set('membershipEndsOn', '2026-12-03')
        ->call('saveMember')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('members', [
        'full_name' => 'Nuevo Integrante',
        'identification_number' => '40212345678',
        'group_id' => $group->id,
        'military_rank_id' => $rank->id,
    ]);
    $this->assertDatabaseHas('group_memberships', [
        'group_id' => $group->id,
        'starts_on' => '2026-12-01 00:00:00',
        'ends_on' => '2026-12-03 00:00:00',
    ]);
});

test('searching and creating members share the same planning modal', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->call('openAddMember')
        ->assertSet('isCreatingMember', false)
        ->assertSee('Crear nuevo miembro')
        ->assertDontSee('Nuevo integrante')
        ->call('openCreateMemberForGroup')
        ->assertSet('isCreatingMember', true)
        ->assertSee('Nuevo integrante')
        ->assertDontSee('Crear nuevo miembro')
        ->call('cancelNewMember')
        ->assertSet('isCreatingMember', false)
        ->assertSee('Crear nuevo miembro')
        ->assertDontSee('Nuevo integrante');
});

test('an operator removes a member from the selected group', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'America/Santo_Domingo'));
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $member = Member::factory()->for($group)->create(['full_name' => 'Miembro Retirable']);
    $membership = GroupMembership::factory()->for($group)->for($member)->create([
        'starts_on' => '2026-12-01',
        'ends_on' => '2026-12-10',
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->assertSee('Eliminar')
        ->call('openRemoveMembership', $membership->id)
        ->assertSet('removingMembershipId', $membership->id)
        ->assertSet('removingMemberName', 'Miembro Retirable')
        ->call('removeMembership')
        ->assertHasNoErrors()
        ->assertSet('removingMembershipId', null);

    $this->assertModelMissing($membership);
    expect($member->refresh()->group_id)->toBeNull();
});

test('creating a rank from the group member modal preserves the member data', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $group->id)
        ->call('openCreateMemberForGroup')
        ->set('memberForm.fullName', 'Datos Conservados')
        ->call('openCatalog', 'rank')
        ->set('catalogName', 'Mayor')
        ->call('saveCatalog')
        ->assertHasNoErrors()
        ->assertSet('memberForm.fullName', 'Datos Conservados')
        ->assertSet('memberForm.militaryRankId', MilitaryRank::query()->where('name', 'Mayor')->value('id'));
});

test('a duplicate identification can be reused from the group flow', function () {
    $operator = User::factory()->operator()->create();
    $destinationGroup = Group::factory()->create();
    $existingMember = Member::factory()->create(['identification_number' => '00112345678']);

    $this->actingAs($operator);

    Volt::test('admin.groups.index')
        ->call('selectGroup', $destinationGroup->id)
        ->call('openCreateMemberForGroup')
        ->set('memberForm.fullName', 'Duplicado')
        ->set('memberForm.identificationNumber', '001-1234567-8')
        ->set('memberForm.phone', '809-555-0105')
        ->set('memberForm.militaryRankId', $existingMember->military_rank_id)
        ->call('saveMember')
        ->assertHasErrors(['memberForm.identificationNumber'])
        ->call('useDuplicateMember')
        ->assertSet('selectedMemberId', $existingMember->id);

    expect(Member::query()->count())->toBe(1);
});
