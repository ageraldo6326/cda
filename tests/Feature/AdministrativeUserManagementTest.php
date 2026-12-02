<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

test('only a superadministrator can open user management', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

test('the list only exposes internal accounts and supports search and filters', function () {
    $administrator = User::factory()->superAdministrator()->create();
    User::factory()->operator()->create(['name' => 'Ana Operadora', 'username' => 'ana']);
    User::factory()->operator()->inactive()->create(['name' => 'Bruno Inactivo', 'username' => 'bruno']);
    User::factory()->member()->create(['name' => 'Miembro Oculto', 'username' => 'miembro']);

    $this->actingAs($administrator);

    Volt::test('admin.users.index')
        ->assertSee('Ana Operadora')
        ->assertSee('Bruno Inactivo')
        ->assertDontSee('Miembro Oculto')
        ->set('search', 'Ana')
        ->assertSee('Ana Operadora')
        ->assertDontSee('Bruno Inactivo')
        ->set('search', '')
        ->set('statusFilter', 'inactive')
        ->assertSee('Bruno Inactivo')
        ->assertDontSee('Ana Operadora');
});

test('a superadministrator creates an internal account', function () {
    $administrator = User::factory()->superAdministrator()->create();

    $this->actingAs($administrator);

    Volt::test('admin.users.form')
        ->assertSet('userId', null)
        ->set('name', 'María Operadora')
        ->assertSet('name', 'María Operadora')
        ->set('username', ' MARIA.OP ')
        ->assertSet('username', ' MARIA.OP ')
        ->set('email', 'maria@example.test')
        ->assertSet('email', 'maria@example.test')
        ->set('role', UserRole::Operator->value)
        ->assertSet('role', UserRole::Operator->value)
        ->set('password', 'password')
        ->assertSet('password', 'password')
        ->set('password_confirmation', 'password')
        ->assertSet('password_confirmation', 'password')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.users.index', absolute: false));

    $createdUser = User::query()->where('username', 'maria.op')->firstOrFail();

    expect($createdUser)
        ->role->toBe(UserRole::Operator)
        ->is_active->toBeTrue();
    expect(Hash::check('password', $createdUser->password))->toBeTrue();
});

test('a case insensitive duplicate username is rejected without changing the existing account', function () {
    $administrator = User::factory()->superAdministrator()->create();
    $existingUser = User::factory()->operator()->create([
        'name' => 'Cuenta Original',
        'username' => 'usuario.unico',
    ]);

    $this->actingAs($administrator);

    Volt::test('admin.users.form')
        ->set('name', 'Cuenta Duplicada')
        ->set('username', ' USUARIO.UNICO ')
        ->set('email', 'duplicada@example.test')
        ->set('role', UserRole::Operator->value)
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('save')
        ->assertHasErrors(['username']);

    expect(User::query()->where('username', 'usuario.unico')->count())->toBe(1)
        ->and($existingUser->refresh()->name)->toBe('Cuenta Original');
});

test('editing with an empty password preserves the current password', function () {
    $administrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create();
    $passwordHash = $operator->password;

    $this->actingAs($administrator);

    Volt::test('admin.users.form', ['usuario' => $operator])
        ->set('name', 'Nombre Actualizado')
        ->set('password', '')
        ->set('password_confirmation', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($operator->refresh())
        ->name->toBe('Nombre Actualizado')
        ->password->toBe($passwordHash);
});

test('a superadministrator can open the edit page for an internal account', function () {
    $administrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create(['name' => 'Usuario Editable']);

    $this->actingAs($administrator)
        ->get(route('admin.users.edit', $operator))
        ->assertOk()
        ->assertSee('Editar usuario interno')
        ->assertSee('Usuario Editable');
});

test('a member account cannot be loaded through the administrative edit route', function () {
    $administrator = User::factory()->superAdministrator()->create();
    $member = User::factory()->member()->create();

    $this->actingAs($administrator)
        ->get('/admin/usuarios/'.$member->id.'/editar')
        ->assertNotFound();
});

test('the last active superadministrator cannot be demoted or deactivated', function () {
    $administrator = User::factory()->superAdministrator()->create();

    $this->actingAs($administrator);

    Volt::test('admin.users.form', ['usuario' => $administrator])
        ->set('role', UserRole::Operator->value)
        ->call('save')
        ->assertHasErrors(['role']);

    Volt::test('admin.users.index')
        ->call('toggleStatus', $administrator->id)
        ->assertHasErrors(['status']);

    expect($administrator->refresh())
        ->role->toBe(UserRole::Superadmin)
        ->is_active->toBeTrue();
});

test('deactivation closes stored sessions and reactivation permits access again', function () {
    $administrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create();

    DB::table('sessions')->insert([
        'id' => 'operator-session',
        'user_id' => $operator->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => 'test-payload',
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($administrator);

    Volt::test('admin.users.index')
        ->call('toggleStatus', $operator->id)
        ->assertHasNoErrors();

    expect($operator->refresh()->is_active)->toBeFalse();
    $this->assertDatabaseMissing('sessions', ['id' => 'operator-session']);

    Volt::test('admin.users.index')
        ->call('toggleStatus', $operator->id)
        ->assertHasNoErrors();

    expect($operator->refresh()->is_active)->toBeTrue();
});
