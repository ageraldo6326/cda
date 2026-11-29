<?php

use App\Actions\ChangeInternalUserStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component {
    use WithPagination;

    #[Url(as: 'buscar')]
    public string $search = '';

    #[Url(as: 'rol')]
    public string $roleFilter = 'all';

    #[Url(as: 'estado')]
    public string $statusFilter = 'all';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function toggleStatus(int $userId, ChangeInternalUserStatus $changeInternalUserStatus): void
    {
        $this->ensureSuperAdministrator();

        $user = User::query()->internal()->findOrFail($userId);
        $updatedUser = $changeInternalUserStatus->execute($user, ! $user->is_active);

        if (! $updatedUser->is_active && Auth::id() === $updatedUser->id) {
            Auth::guard('web')->logout();
            Session::invalidate();
            Session::regenerateToken();
            $this->redirectRoute('admin.login', navigate: true);

            return;
        }

        session()->flash(
            'status',
            $updatedUser->is_active ? 'La cuenta fue reactivada.' : 'La cuenta fue desactivada y sus sesiones se cerraron.',
        );
    }

    /**
     * @return array{users: LengthAwarePaginator<int, User>}
     */
    public function with(): array
    {
        $search = trim($this->search);

        $users = User::query()
            ->internal()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($this->roleFilter, UserRole::internalValues(), true),
                fn (Builder $query) => $query->where('role', $this->roleFilter),
            )
            ->when(
                $this->statusFilter === 'active',
                fn (Builder $query) => $query->where('is_active', true),
            )
            ->when(
                $this->statusFilter === 'inactive',
                fn (Builder $query) => $query->where('is_active', false),
            )
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);

        return ['users' => $users];
    }

    private function ensureSuperAdministrator(): void
    {
        abort_unless(auth()->user()?->isSuperAdministrator(), 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div class="grid gap-1">
            <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Administración</p>
            <flux:heading size="xl" class="text-[#0b1b38]">Usuarios internos</flux:heading>
            <flux:text>Gestiona el acceso del personal al sistema.</flux:text>
        </div>

        <flux:button variant="primary" icon="plus" :href="route('admin.users.create')" wire:navigate class="!bg-[#0b1b38]">
            Nuevo usuario
        </flux:button>
    </div>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif

    @error('status')
        <flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />
    @enderror

    <section class="grid gap-4 rounded-2xl border border-blue-100 bg-white p-4 shadow-sm sm:grid-cols-3 sm:p-5">
        <flux:input wire:model.live.debounce.300ms="search" label="Buscar" placeholder="Nombre o usuario" icon="magnifying-glass" clearable />

        <flux:select wire:model.live="roleFilter" label="Rol">
            <flux:select.option value="all">Todos los roles</flux:select.option>
            <flux:select.option value="superadmin">Superadministrador</flux:select.option>
            <flux:select.option value="operator">Operador</flux:select.option>
        </flux:select>

        <flux:select wire:model.live="statusFilter" label="Estado">
            <flux:select.option value="all">Todos los estados</flux:select.option>
            <flux:select.option value="active">Activos</flux:select.option>
            <flux:select.option value="inactive">Inactivos</flux:select.option>
        </flux:select>
    </section>

    <section class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
        <div class="grid gap-3 p-4 md:hidden">
            @forelse ($users as $user)
                <article wire:key="mobile-user-{{ $user->id }}" class="grid gap-4 rounded-2xl border border-slate-200 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate font-bold text-[#0b1b38]">{{ $user->name }}</h2>
                            <p class="truncate text-sm text-slate-500">{{ '@'.$user->username }}</p>
                        </div>
                        <flux:badge :color="$user->is_active ? 'green' : 'zinc'" size="sm">
                            {{ $user->is_active ? 'Activo' : 'Inactivo' }}
                        </flux:badge>
                    </div>

                    <div class="flex items-center justify-between gap-3">
                        <span class="rounded-lg bg-blue-50 px-2.5 py-1 text-xs font-semibold text-[#0876ad]">{{ $user->role->label() }}</span>
                        <div class="flex gap-2">
                            <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.users.edit', $user)" wire:navigate aria-label="Editar {{ $user->name }}" />
                            <flux:button
                                size="sm"
                                variant="ghost"
                                :icon="$user->is_active ? 'no-symbol' : 'check-circle'"
                                wire:click="toggleStatus({{ $user->id }})"
                                wire:confirm="¿Confirmas el cambio de estado de esta cuenta?"
                                :aria-label="$user->is_active ? 'Desactivar '.$user->name : 'Reactivar '.$user->name"
                            />
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-500">No se encontraron usuarios con estos filtros.</div>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-blue-100 bg-blue-50/60 text-xs font-bold tracking-wide text-slate-600 uppercase">
                    <tr>
                        <th class="px-5 py-4">Nombre</th>
                        <th class="px-5 py-4">Usuario</th>
                        <th class="px-5 py-4">Rol</th>
                        <th class="px-5 py-4">Estado</th>
                        <th class="px-5 py-4 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $user)
                        <tr wire:key="user-{{ $user->id }}" class="hover:bg-blue-50/30">
                            <td class="px-5 py-4 font-semibold text-[#0b1b38]">{{ $user->name }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ '@'.$user->username }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $user->role->label() }}</td>
                            <td class="px-5 py-4">
                                <flux:badge :color="$user->is_active ? 'green' : 'zinc'" size="sm">
                                    {{ $user->is_active ? 'Activo' : 'Inactivo' }}
                                </flux:badge>
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-end gap-2">
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.users.edit', $user)" wire:navigate>Editar</flux:button>
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        :icon="$user->is_active ? 'no-symbol' : 'check-circle'"
                                        wire:click="toggleStatus({{ $user->id }})"
                                        wire:confirm="¿Confirmas el cambio de estado de esta cuenta?"
                                    >
                                        {{ $user->is_active ? 'Desactivar' : 'Reactivar' }}
                                    </flux:button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-slate-500">No se encontraron usuarios con estos filtros.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-slate-100 p-4">{{ $users->links() }}</div>
        @endif
    </section>
</div>
