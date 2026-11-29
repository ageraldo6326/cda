<?php

use App\Actions\SaveInternalUser;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    public ?int $userId = null;

    public string $name = '';

    public string $username = '';

    public string $email = '';

    public string $role = UserRole::Operator->value;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(mixed $usuario = null): void
    {
        $this->ensureSuperAdministrator();

        if ($usuario === null) {
            return;
        }

        abort_unless($usuario instanceof User && $usuario->isInternal(), 404);

        $this->userId = $usuario->id;
        $this->name = $usuario->name;
        $this->username = $usuario->username ?? '';
        $this->email = $usuario->email;
        $this->role = $usuario->role->value;
    }

    public function save(SaveInternalUser $saveInternalUser): void
    {
        $this->ensureSuperAdministrator();

        $this->name = trim($this->name);
        $this->username = User::normalizeUsername($this->username);
        $this->email = trim($this->email);

        $validated = $this->validate();
        $user = $this->userId === null
            ? null
            : User::query()->internal()->findOrFail($this->userId);

        $saveInternalUser->execute($user, $validated);

        session()->flash(
            'status',
            $user === null ? 'El usuario interno fue creado.' : 'Los cambios del usuario fueron guardados.',
        );

        $this->redirectRoute('admin.users.index', navigate: true);
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:80',
                'regex:/\A[a-z0-9._-]+\z/',
                Rule::unique(User::class, 'username')->ignore($this->userId),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique(User::class, 'email')->ignore($this->userId),
            ],
            'role' => ['required', Rule::in(UserRole::internalValues())],
            'password' => $this->userId === null
                ? ['required', 'confirmed', Password::defaults()]
                : ['nullable', 'confirmed', Password::defaults()],
        ];
    }

    private function ensureSuperAdministrator(): void
    {
        abort_unless(auth()->user()?->isSuperAdministrator(), 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div class="grid gap-1">
        <a href="{{ route('admin.users.index') }}" wire:navigate class="mb-2 inline-flex w-fit items-center gap-1 text-sm font-semibold text-[#0876ad] hover:underline">
            <flux:icon.arrow-left class="size-4" />
            Volver a usuarios
        </a>
        <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Administración</p>
        <flux:heading size="xl" class="text-[#0b1b38]">{{ $userId === null ? 'Nuevo usuario interno' : 'Editar usuario interno' }}</flux:heading>
        <flux:text>{{ $userId === null ? 'Crea las credenciales y asigna el rol inicial.' : 'Actualiza la identificación, el rol o la contraseña.' }}</flux:text>
    </div>

    <form wire:submit="save" class="grid gap-6 rounded-2xl border border-blue-100 bg-white p-5 shadow-sm sm:p-7">
        <section class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <flux:heading size="lg" class="text-[#0b1b38]">Identificación</flux:heading>
                <flux:text size="sm">Datos visibles de la cuenta del personal.</flux:text>
            </div>

            <flux:input wire:model="name" label="Nombre completo" required autofocus autocomplete="name" />
            <flux:input wire:model="username" label="Nombre de usuario" required autocomplete="username" prefix="@" description="Minúsculas, números, punto, guion o guion bajo." />
            <flux:input wire:model="email" label="Correo electrónico" type="email" required autocomplete="email" />

            <flux:select wire:model="role" label="Rol interno" required>
                <flux:select.option value="operator">Operador</flux:select.option>
                <flux:select.option value="superadmin">Superadministrador</flux:select.option>
            </flux:select>
        </section>

        <flux:separator />

        <section class="grid gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <flux:heading size="lg" class="text-[#0b1b38]">Credenciales</flux:heading>
                <flux:text size="sm">
                    {{ $userId === null ? 'Define una contraseña de al menos ocho caracteres.' : 'Deja ambos campos vacíos para conservar la contraseña actual.' }}
                </flux:text>
            </div>

            <flux:input wire:model="password" label="Contraseña" type="password" :required="$userId === null" autocomplete="new-password" viewable />
            <flux:input wire:model="password_confirmation" label="Confirmar contraseña" type="password" :required="$userId === null" autocomplete="new-password" viewable />
        </section>

        @if ($userId !== null)
            <flux:callout icon="information-circle" heading="El estado de la cuenta se cambia desde el listado de usuarios." />
        @endif

        <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
            <flux:button variant="ghost" :href="route('admin.users.index')" wire:navigate>Cancelar</flux:button>
            <flux:button variant="primary" type="submit" icon="check" class="!bg-[#0b1b38]">
                {{ $userId === null ? 'Crear usuario' : 'Guardar cambios' }}
            </flux:button>
        </div>
    </form>
</div>
