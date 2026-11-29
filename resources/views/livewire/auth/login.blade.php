<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Volt\Component;

new #[Layout('components.layouts.auth')] class extends Component {
    #[Validate('required|string|max:80')]
    public string $username = '';

    #[Validate('required|string')]
    public string $password = '';

    /**
     * Handle an incoming authentication request.
     */
    public function login(): void
    {
        $this->validate();

        $this->username = \App\Models\User::normalizeUsername($this->username);

        $this->ensureIsNotRateLimited();

        if (! Auth::attempt([
            'username' => $this->username,
            'password' => $this->password,
            'is_active' => true,
            fn (Builder $query) => $query->whereIn('role', \App\Enums\UserRole::internalValues()),
        ])) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'username' => 'Las credenciales proporcionadas no son válidas.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Session::regenerate();

        $this->redirectIntended(default: route('admin.dashboard', absolute: false), navigate: true);
    }

    /**
     * Ensure the authentication request is not rate limited.
     */
    protected function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout(request()));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'username' => __('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the authentication rate limiting throttle key.
     */
    protected function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->username).'|'.request()->ip());
    }
}; ?>

<div class="flex flex-col gap-6">
    <div class="rounded-2xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/20">
        <div class="flex items-start justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="flex size-11 items-center justify-center rounded-xl bg-[#0876ad] text-white">
                    <flux:icon.shield-check class="size-7" />
                </span>
                <div>
                    <p class="text-[10px] font-semibold tracking-[0.15em] text-cyan-200 uppercase">Control de</p>
                    <h1 class="mt-0.5 text-lg font-bold">Asistencia</h1>
                </div>
            </div>
            <span class="mt-1 flex items-center gap-1.5 rounded-md bg-white/10 px-2 py-1 text-[10px] font-semibold text-slate-200">
                <span class="size-1.5 rounded-full bg-emerald-400"></span>
                Red segura
            </span>
        </div>
        <p class="mt-4 text-sm leading-5 text-slate-300">Acceso controlado para el personal autorizado.</p>
    </div>

    <div class="grid gap-1 text-center">
        <flux:heading size="xl" class="text-[#0b1b38]">Inicio de sesión</flux:heading>
        <flux:text>Ingresa tus credenciales institucionales.</flux:text>
    </div>

    <x-auth-session-status class="text-center" :status="session('status')" />

    <form wire:submit="login" class="flex flex-col gap-5">
        <flux:input wire:model="username" label="Usuario" type="text" name="username" required autofocus autocomplete="username" placeholder="usuario" icon="user" />

        <div class="grid gap-1">
            <flux:input
                wire:model="password"
                label="Contraseña"
                type="password"
                name="password"
                required
                autocomplete="current-password"
                placeholder="••••••••"
                viewable
            />
        </div>

        <flux:button variant="primary" type="submit" class="w-full !bg-[#0b1b38]" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login">Iniciar sesión</span>
            <span wire:loading wire:target="login">Validando acceso…</span>
        </flux:button>
    </form>

    @if (app()->environment('local'))
        <div class="flex items-center gap-3">
            <flux:separator class="flex-1" />
            <span class="text-xs font-semibold text-slate-400 uppercase">Desarrollo local</span>
            <flux:separator class="flex-1" />
        </div>

        <flux:button variant="ghost" :href="route('register')" wire:navigate class="w-full">
            Registrarse
        </flux:button>
    @endif

    <p class="text-center text-xs leading-5 text-zinc-500">Acceso exclusivo para personal autorizado. Los intentos quedan sujetos a control de seguridad.</p>
</div>
