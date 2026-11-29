<?php

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\Member;
use App\Models\MilitaryRank;
use App\Models\User;
use Livewire\Volt\Volt;

test('member management requires an active internal account', function () {
    $this->get(route('admin.members.index'))
        ->assertRedirect(route('admin.login'));

    $memberAccount = User::factory()->member()->create();

    $this->actingAs($memberAccount)
        ->get(route('admin.members.index'))
        ->assertForbidden();
});

test('an operator creates an unassigned member and the identification is normalized', function () {
    $operator = User::factory()->operator()->create();
    $group = Group::factory()->create();
    $rank = MilitaryRank::factory()->create();

    $this->actingAs($operator);

    Volt::test('admin.members.index')
        ->set('memberForm.fullName', '  Ana Martínez  ')
        ->set('memberForm.identificationNumber', '001-1234567-8')
        ->set('memberForm.phone', ' 809-555-0101 ')
        ->set('memberForm.militaryRankId', $rank->id)
        ->set('memberForm.groupId', $group->id)
        ->call('saveMember')
        ->assertHasNoErrors()
        ->assertSee('El grupo se administra desde la pantalla de Grupos')
        ->assertDontSee('Nuevo grupo');

    $this->assertDatabaseHas('members', [
        'full_name' => 'Ana Martínez',
        'identification_number' => '00112345678',
        'phone' => '809-555-0101',
        'military_rank_id' => $rank->id,
        'group_id' => null,
    ]);
});

test('creating a rank preserves the member fields and selects the new record', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator);

    $component = Volt::test('admin.members.index')
        ->set('memberForm.fullName', 'Carlos Méndez')
        ->set('memberForm.identificationNumber', '00112345678')
        ->set('memberForm.phone', '809-555-0102')
        ->call('openCatalog', 'rank')
        ->set('catalogName', 'Capitán')
        ->call('saveCatalog')
        ->assertHasNoErrors()
        ->assertSet('memberForm.fullName', 'Carlos Méndez')
        ->assertSet('memberForm.militaryRankId', MilitaryRank::query()->where('name', 'Capitán')->value('id'));

    expect($component)->not->toBeNull();
});

test('a formatted duplicate identification offers the existing member without overwriting it', function () {
    $operator = User::factory()->operator()->create();
    $existingMember = Member::factory()->create([
        'full_name' => 'Ficha Existente',
        'identification_number' => '00112345678',
    ]);
    $otherRank = MilitaryRank::factory()->create();

    $this->actingAs($operator);

    Volt::test('admin.members.index')
        ->set('memberForm.fullName', 'Intento Duplicado')
        ->set('memberForm.identificationNumber', '001-1234567-8')
        ->set('memberForm.phone', '809-555-0103')
        ->set('memberForm.militaryRankId', $otherRank->id)
        ->call('saveMember')
        ->assertHasErrors(['memberForm.identificationNumber'])
        ->assertSet('duplicateMemberId', $existingMember->id)
        ->call('useDuplicateMember')
        ->assertSet('memberForm.memberId', $existingMember->id)
        ->assertSet('memberForm.fullName', 'Ficha Existente');

    expect(Member::query()->count())->toBe(1)
        ->and($existingMember->refresh()->full_name)->toBe('Ficha Existente');
});

test('the member form rejects missing data and an invalid identification', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator);

    Volt::test('admin.members.index')
        ->call('saveMember')
        ->assertHasErrors([
            'memberForm.fullName',
            'memberForm.identificationNumber',
            'memberForm.phone',
            'memberForm.militaryRankId',
        ])
        ->set('memberForm.identificationNumber', '1234')
        ->call('saveMember')
        ->assertHasErrors(['memberForm.identificationNumber']);
});

test('an operator edits a member profile', function () {
    $operator = User::factory()->operator()->create();
    $member = Member::factory()->create();
    $originalGroupId = $member->group_id;
    $otherGroup = Group::factory()->create();

    $this->actingAs($operator);

    Volt::test('admin.members.index')
        ->call('openEditMember', $member->id)
        ->assertSet('memberForm.memberId', $member->id)
        ->set('memberForm.fullName', 'Nombre Actualizado')
        ->set('memberForm.groupId', $otherGroup->id)
        ->call('saveMember')
        ->assertHasNoErrors();

    expect($member->refresh()->full_name)->toBe('Nombre Actualizado')
        ->and($member->group_id)->toBe($originalGroupId);
});

test('an operator expands the complete group history of a member', function () {
    $operator = User::factory()->operator()->create();
    $firstGroup = Group::factory()->create(['name' => 'Unidad Histórica Norte']);
    $secondGroup = Group::factory()->create(['name' => 'Unidad Histórica Sur']);
    $member = Member::factory()->for($firstGroup)->create(['full_name' => 'Miembro con Historial']);
    GroupMembership::factory()->for($firstGroup)->for($member)->create([
        'starts_on' => '2026-01-01',
        'ends_on' => '2026-01-31',
        'created_by_user_id' => $operator->id,
    ]);
    GroupMembership::factory()->for($secondGroup)->for($member)->create([
        'starts_on' => '2026-02-01',
        'ends_on' => null,
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($operator);

    Volt::test('admin.members.index')
        ->assertSee('Ver historial de grupos')
        ->assertDontSee('Unidad Histórica Norte')
        ->assertDontSee('Unidad Histórica Sur')
        ->assertDontSee('Sin grupo')
        ->call('toggleMembershipHistory', $member->id)
        ->assertSet('expandedMemberIds', [$member->id])
        ->assertSee('Historial de grupos')
        ->assertSee('Unidad Histórica Norte')
        ->assertSee('Desde 01/01/2026')
        ->assertSee('Hasta 31/01/2026')
        ->assertSee('Unidad Histórica Sur')
        ->assertSee('Perpetuo')
        ->call('toggleMembershipHistory', $member->id)
        ->assertSet('expandedMemberIds', [])
        ->assertDontSee('Unidad Histórica Norte')
        ->assertDontSee('Unidad Histórica Sur');
});
