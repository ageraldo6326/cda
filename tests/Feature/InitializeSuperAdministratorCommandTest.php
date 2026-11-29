<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('the command initializes the first superadministrator', function () {
    $this->artisan('admin:initialize-superadmin')
        ->expectsQuestion('Nombre completo', 'Administrador Principal')
        ->expectsQuestion('Nombre de usuario', 'Admin.Principal')
        ->expectsQuestion('Correo electrónico', 'admin@example.test')
        ->expectsQuestion('Contraseña', 'password')
        ->expectsQuestion('Confirmar contraseña', 'password')
        ->expectsOutput('El primer superadministrador fue inicializado correctamente.')
        ->assertSuccessful();

    $administrator = User::query()->where('username', 'admin.principal')->firstOrFail();

    expect($administrator)
        ->role->toBe(UserRole::Superadmin)
        ->is_active->toBeTrue();
    expect(Hash::check('password', $administrator->password))->toBeTrue();
});

test('the command can explicitly promote an existing account', function () {
    $existingUser = User::factory()->create([
        'username' => null,
        'role' => null,
        'is_active' => false,
    ]);

    $this->artisan('admin:initialize-superadmin', ['--user' => (string) $existingUser->id])
        ->expectsQuestion('Nombre de usuario', 'administrador.existente')
        ->expectsQuestion('Contraseña', 'new-password')
        ->expectsQuestion('Confirmar contraseña', 'new-password')
        ->assertSuccessful();

    expect($existingUser->refresh())
        ->username->toBe('administrador.existente')
        ->role->toBe(UserRole::Superadmin)
        ->is_active->toBeTrue();
});

test('the command refuses to create another account when an active superadministrator exists', function () {
    User::factory()->superAdministrator()->create();

    $this->artisan('admin:initialize-superadmin')
        ->expectsOutput('Ya existe un superadministrador activo. Crea cuentas adicionales desde la interfaz.')
        ->assertFailed();
});
