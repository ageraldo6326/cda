<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DevelopmentUsersSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Volt\Volt;

test('the local seeder creates both development accounts with working credentials', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    try {
        (new DevelopmentUsersSeeder)->run();

        $administrator = User::query()->where('username', 'admin')->firstOrFail();
        $host = User::query()->where('username', 'anfitrion')->firstOrFail();

        expect($administrator)
            ->role->toBe(UserRole::Superadmin)
            ->is_active->toBeTrue()
            ->and(Hash::check('admin', $administrator->password))->toBeTrue();

        expect($host)
            ->role->toBe(UserRole::Operator)
            ->is_active->toBeTrue()
            ->and(Hash::check('anfitrion', $host->password))->toBeTrue();

        Volt::test('auth.login')
            ->set('username', 'admin')
            ->set('password', 'admin')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($administrator);
        Auth::logout();

        Volt::test('auth.login')
            ->set('username', 'anfitrion')
            ->set('password', 'anfitrion')
            ->call('login')
            ->assertHasNoErrors();

        $this->assertAuthenticatedAs($host);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

test('rerunning the local seeder preserves existing account credentials roles and states', function () {
    $this->app->detectEnvironment(fn (): string => 'local');

    try {
        $this->seed(DevelopmentUsersSeeder::class);

        $administrator = User::query()->where('username', 'admin')->firstOrFail();
        $administrator->update([
            'password' => 'changed-password',
            'role' => UserRole::Operator,
            'is_active' => false,
        ]);
        $changedPasswordHash = $administrator->refresh()->password;

        $this->seed(DevelopmentUsersSeeder::class);

        expect($administrator->refresh())
            ->password->toBe($changedPasswordHash)
            ->role->toBe(UserRole::Operator)
            ->is_active->toBeFalse();

        $this->assertDatabaseCount('users', 2);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

test('the development seeder does not write outside the local environment', function () {
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        (new DevelopmentUsersSeeder)->run();

        $this->assertDatabaseCount('users', 0);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});
