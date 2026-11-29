<?php

use App\Actions\SaveInternalUser;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->ensureLocalEnvironment();
    }

    public function register(SaveInternalUser $saveInternalUser): void
    {
        $this->ensureLocalEnvironment();

        $this->name = trim($this->name);
        $this->username = User::normalizeUsername($this->username);
        $this->email = Str::lower(trim($this->email));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:80',
                'regex:/\A[a-z0-9._-]+\z/',
                Rule::unique(User::class, 'username'),
            ],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class, 'email')],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $saveInternalUser->execute(null, [
            ...$validated,
            'role' => UserRole::Operator->value,
        ]);

        event(new Registered($user));

        Auth::login($user);

        $this->redirect(route('admin.dashboard', absolute: false), navigate: true);
    }

    private function ensureLocalEnvironment(): void
    {
        abort_unless(app()->environment('local'), 404);
    }
}; ?>

<div class="flex flex-col gap-6">
    <div class="grid gap-3 text-center">
        <span class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-[#0b1b38] text-white shadow-lg shadow-blue-950/15">
            <flux:icon.user-plus class="size-7" />
        </span>
        <div class="grid gap-1">
            <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Control de Asistencia</p>
            <flux:heading size="xl" class="text-[#0b1b38]">Registro de desarrollo</flux:heading>
            <flux:text>Crea una cuenta local de operador para pruebas.</flux:text>
        </div>
    </div>

    <x-auth-session-status class="text-center" :status="session('status')" />

    <form wire:submit="register" class="flex flex-col gap-5">
        <flux:input wire:model="name" id="name" label="Nombre completo" type="text" name="name" required autofocus autocomplete="name" placeholder="Nombre y apellido" />

        <flux:input wire:model="username" id="username" label="Usuario" type="text" name="username" required autocomplete="username" placeholder="usuario" prefix="@" description="Minúsculas, números, punto, guion o guion bajo." />

        <flux:input wire:model="email" id="email" label="Correo electrónico" type="email" name="email" required autocomplete="email" placeholder="nombre@ejemplo.com" />

        <flux:input
            wire:model="password"
            id="password"
            label="Contraseña"
            type="password"
            name="password"
            required
            autocomplete="new-password"
            placeholder="Mínimo 8 caracteres"
            viewable
        />

        <flux:input
            wire:model="password_confirmation"
            id="password_confirmation"
            label="Confirmar contraseña"
            type="password"
            name="password_confirmation"
            required
            autocomplete="new-password"
            placeholder="Repite la contraseña"
            viewable
        />

        <flux:callout icon="information-circle" heading="Esta cuenta se creará como operador activo." />

        <flux:button type="submit" variant="primary" class="w-full !bg-[#0b1b38]" wire:loading.attr="disabled" wire:target="register">
            <span wire:loading.remove wire:target="register">Crear cuenta de operador</span>
            <span wire:loading wire:target="register">Creando cuenta…</span>
        </flux:button>
    </form>

    <x-text-link class="text-center" href="{{ route('home') }}" wire:navigate>Volver al inicio de sesión</x-text-link>
</div>
