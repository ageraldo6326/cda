<?php

use App\Enums\UserRole;
use App\Models\User;
use Livewire\Volt\Volt;

test('the administrative login screen is available', function () {
    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSee('Inicio de sesión');
});

test('an active internal user can authenticate with username', function (UserRole $role) {
    $user = User::factory()->create([
        'username' => 'operador.uno',
        'role' => $role,
    ]);

    Volt::test('auth.login')
        ->set('username', ' OPERADOR.UNO ')
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
})->with([UserRole::Superadmin, UserRole::Operator]);

test('inactive and member accounts receive the same generic login error', function (array $attributes) {
    User::factory()->create([
        'username' => 'cuenta.prueba',
        ...$attributes,
    ]);

    Volt::test('auth.login')
        ->set('username', 'cuenta.prueba')
        ->set('password', 'password')
        ->call('login')
        ->assertHasErrors(['username']);

    $this->assertGuest();
})->with([
    'inactive internal account' => [['is_active' => false]],
    'member account' => [['role' => UserRole::Member]],
]);

test('internal routes require authentication and an internal role', function () {
    $this->get(route('admin.dashboard'))
        ->assertRedirect(route('admin.login'));

    $member = User::factory()->member()->create();

    $this->actingAs($member)
        ->get(route('admin.dashboard'))
        ->assertForbidden();
});

test('a deactivated account loses an already open session', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator);
    $operator->update(['is_active' => false]);

    $this->get(route('admin.dashboard'))
        ->assertRedirect(route('admin.login'))
        ->assertSessionHas('status');

    $this->assertGuest();
});

test('an internal user can close the session', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->post(route('admin.logout'))
        ->assertRedirect(route('admin.login'));

    $this->assertGuest();
});

test('public registration and alternative login submission are disabled', function () {
    $this->get('/register')->assertNotFound();

    $this->post('/login', [
        'username' => 'cualquiera',
        'password' => 'password',
    ])->assertRedirect('/admin/login');

    $this->assertGuest();
});
