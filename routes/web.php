<?php

use App\Http\Controllers\DemoDataController;
use App\Http\Controllers\OperationalAgendaPrintController;
use App\Livewire\Actions\Logout;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Volt::route('/', 'auth.login')
    ->middleware('guest')
    ->name('home');

Route::redirect('/login', '/admin/login');

Volt::route('register', 'auth.register')
    ->middleware(['local', 'guest'])
    ->name('register');

Route::bind('usuario', fn (string $value): User => User::query()
    ->internal()
    ->findOrFail($value));

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::middleware('guest')->group(function (): void {
        Volt::route('login', 'auth.login')->name('login');
    });

    Route::middleware(['auth', 'internal.active'])->group(function (): void {
        Route::view('/', 'admin.dashboard')->name('dashboard');
        Route::post('logout', Logout::class)->name('logout');

        Route::get('agenda/imprimir', OperationalAgendaPrintController::class)->name('agenda.print');
        Volt::route('agenda', 'admin.agenda.index')->name('agenda.index');
        Volt::route('reportes/operativos', 'admin.reports.operations')->name('reports.operations');
        Volt::route('alojamientos', 'admin.lodgings.index')->name('lodgings.index');
        Volt::route('control-asistencia', 'admin.operations.attendance-index')->name('operations.attendance.index');
        Volt::route('operativos/asignaciones', 'admin.operations.assignments')->name('operations.assignments');
        Volt::route('operativos/{operation}/alojamiento', 'admin.operations.lodging')->name('operations.lodging');
        Volt::route('operativos/{operation}/asistencia', 'admin.operations.attendance')->name('operations.attendance');
        Volt::route('operativos', 'admin.operations.index')->name('operations.index');
        Volt::route('miembros', 'admin.members.index')->name('members.index');
        Volt::route('grupos', 'admin.groups.index')->name('groups.index');
        Route::middleware('superadmin')->prefix('usuarios')->name('users.')->group(function (): void {
            Volt::route('/', 'admin.users.index')->name('index');
            Volt::route('crear', 'admin.users.form')->name('create');
            Volt::route('{usuario}/editar', 'admin.users.form')->name('edit');
        });

        Route::middleware('superadmin')->group(function (): void {
            Volt::route('auditoria', 'admin.audit-logs.index')->name('audit-logs.index');
            Route::post('datos-demostracion', [DemoDataController::class, 'store'])->name('demo-data.store');
            Route::delete('datos-demostracion', [DemoDataController::class, 'destroy'])->name('demo-data.destroy');
        });
    });
});
