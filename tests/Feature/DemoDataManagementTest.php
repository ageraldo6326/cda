<?php

use App\Models\Group;
use App\Models\Member;
use App\Models\MilitaryRank;
use App\Models\Operation;
use App\Models\User;

test('the dashboard shows demo data controls only to super administrators', function () {
    $superAdministrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create();

    $this->actingAs($superAdministrator)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Cargar datos de prueba')
        ->assertSee('Limpiar datos de prueba');

    $this->actingAs($operator)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee('Cargar datos de prueba')
        ->assertDontSee('Limpiar datos de prueba');
});

test('only a super administrator can manage demo data', function () {
    $operator = User::factory()->operator()->create();

    $this->post(route('admin.demo-data.store'))
        ->assertRedirect(route('admin.login'));

    $this->actingAs($operator)
        ->post(route('admin.demo-data.store'))
        ->assertForbidden();

    $this->actingAs($operator)
        ->delete(route('admin.demo-data.destroy'))
        ->assertForbidden();

    $this->assertDatabaseCount('operations', 0);
});

test('a super administrator can load a coherent demo dataset without creating users', function () {
    $superAdministrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create();

    $this->actingAs($superAdministrator)
        ->post(route('admin.demo-data.store'))
        ->assertRedirect()
        ->assertSessionHas('status', 'Los datos de demostración están listos. Las cuentas de usuario no fueron modificadas.');

    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('groups', 2);
    $this->assertDatabaseCount('military_ranks', 2);
    $this->assertDatabaseCount('members', 6);
    $this->assertDatabaseCount('operations', 2);
    $this->assertDatabaseCount('operation_participants', 8);
    $this->assertDatabaseHas('operation_attendances', ['checked_out_by_user_id' => $superAdministrator->id]);
    $this->assertDatabaseHas('operation_lodging_assignments', ['created_by_user_id' => $superAdministrator->id]);
    $this->assertDatabaseHas('groups', ['name' => '[DEMO] Unidad Alfa', 'is_demo' => true]);
    $this->assertDatabaseHas('members', ['identification_number' => 'DEMO0001', 'is_demo' => true]);
});

test('loading demo data again replaces the previous demo dataset', function () {
    $superAdministrator = User::factory()->superAdministrator()->create();

    $this->actingAs($superAdministrator)->post(route('admin.demo-data.store'));
    $this->actingAs($superAdministrator)->post(route('admin.demo-data.store'));

    $this->assertDatabaseCount('groups', 2);
    $this->assertDatabaseCount('members', 6);
    $this->assertDatabaseCount('operations', 2);
});

test('cleaning demo data preserves administrative users and real operational records', function () {
    $superAdministrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create();

    $this->actingAs($superAdministrator)->post(route('admin.demo-data.store'));

    $realGroup = Group::query()->create(['name' => 'Unidad Real']);
    $realRank = MilitaryRank::query()->create(['name' => 'Rango Real']);
    $realMember = Member::query()->create([
        'full_name' => 'Miembro Real',
        'identification_number' => 'REAL-0001',
        'phone' => '809-555-9999',
        'military_rank_id' => $realRank->id,
        'group_id' => $realGroup->id,
    ]);
    $realOperation = Operation::query()->create([
        'name' => 'Operativo real',
        'reason' => 'Registro que debe conservarse.',
        'location' => 'Sede real',
        'planned_start_at' => now()->addWeek(),
        'planned_end_at' => now()->addWeek()->addDay(),
        'created_by_user_id' => $operator->id,
    ]);

    $this->actingAs($superAdministrator)
        ->delete(route('admin.demo-data.destroy'))
        ->assertRedirect()
        ->assertSessionHas('status', 'Los datos de demostración fueron eliminados. Los usuarios administrativos se conservaron.');

    $this->assertDatabaseCount('users', 2);
    $this->assertModelExists($realGroup);
    $this->assertModelExists($realRank);
    $this->assertModelExists($realMember);
    $this->assertModelExists($realOperation);
    $this->assertDatabaseMissing('groups', ['is_demo' => true]);
    $this->assertDatabaseMissing('military_ranks', ['is_demo' => true]);
    $this->assertDatabaseMissing('members', ['is_demo' => true]);
    $this->assertDatabaseMissing('operations', ['is_demo' => true]);
    $this->assertDatabaseCount('operation_participants', 0);
});
