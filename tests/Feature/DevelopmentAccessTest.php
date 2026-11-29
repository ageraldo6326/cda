<?php

use App\Enums\UserRole;
use App\Models\User;
use Livewire\Volt\Volt;

test('the root and administrative login render the shared internal access screen', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Control de')
        ->assertSee('Asistencia')
        ->assertSee('Usuario')
        ->assertSee('Contraseña')
        ->assertSee('Iniciar sesión')
        ->assertDontSee('Registrarse');

    $this->get(route('admin.login'))
        ->assertOk()
        ->assertSee('Control de')
        ->assertSee('Iniciar sesión');
});

test('an active internal session visiting the root is redirected to the administrative home', function () {
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->get('/')
        ->assertRedirect('/admin');
});

test('local environment exposes the development registration screen', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    try {
        $this->get('/')
            ->assertOk()
            ->assertSee('Registrarse');

        $this->get('/register')
            ->assertOk()
            ->assertSee('Registro de desarrollo')
            ->assertSee('Esta cuenta se creará como operador activo.');
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

test('local registration creates an active operator and authenticates it', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    try {
        Volt::test('auth.register')
            ->set('name', 'Operador Local')
            ->set('username', ' OPERADOR.LOCAL ')
            ->set('email', 'OPERADOR@EXAMPLE.TEST')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard', absolute: false));

        $operator = User::query()->where('username', 'operador.local')->firstOrFail();

        expect($operator)
            ->email->toBe('operador@example.test')
            ->role->toBe(UserRole::Operator)
            ->is_active->toBeTrue();

        $this->assertAuthenticatedAs($operator);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

test('the registration action rechecks the environment before writing', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    try {
        $component = Volt::test('auth.register')
            ->set('name', 'Operador Bloqueado')
            ->set('username', 'operador.bloqueado')
            ->set('email', 'bloqueado@example.test')
            ->set('password', 'password')
            ->set('password_confirmation', 'password');

        $this->app->detectEnvironment(fn (): string => 'production');

        $component
            ->call('register')
            ->assertNotFound();

        $this->assertDatabaseCount('users', 0);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});
