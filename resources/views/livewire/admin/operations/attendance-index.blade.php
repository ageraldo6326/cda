<?php

use App\Models\Operation;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'buscar')]
    public string $search = '';

    #[Url(as: 'estado')]
    public string $status = 'all';

    public function mount(): void
    {
        $this->ensureInternalUser();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->status = 'all';
        $this->resetPage();
    }

    /** @return array<string, mixed> */
    public function with(): array
    {
        $now = now();
        $search = trim($this->search);

        $operations = Operation::query()
            ->select([
                'id',
                'name',
                'location',
                'planned_start_at',
                'planned_end_at',
                'cancelled_at',
            ])
            ->with('requirement:id,operation_id,required_capacity')
            ->withCount([
                'participants',
                'participants as attended_count' => fn (Builder $query): Builder => $query->whereHas('attendances'),
                'participants as in_service_count' => fn (Builder $query): Builder => $query->whereHas('openAttendance'),
                'participants as no_show_count' => fn (Builder $query): Builder => $query->whereNotNull('no_show_at'),
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%");
                });
            })
            ->when($this->status !== 'all', function (Builder $query) use ($now): void {
                match ($this->status) {
                    'in_progress' => $query
                        ->whereNull('cancelled_at')
                        ->where('planned_start_at', '<=', $now)
                        ->where('planned_end_at', '>=', $now),
                    'upcoming' => $query
                        ->whereNull('cancelled_at')
                        ->where('planned_start_at', '>', $now),
                    'completed' => $query
                        ->whereNull('cancelled_at')
                        ->where('planned_end_at', '<', $now),
                    'cancelled' => $query->whereNotNull('cancelled_at'),
                    default => null,
                };
            })
            ->orderByRaw(
                'CASE WHEN cancelled_at IS NULL AND planned_start_at <= ? AND planned_end_at >= ? THEN 0 WHEN cancelled_at IS NULL AND planned_start_at > ? THEN 1 WHEN cancelled_at IS NULL THEN 2 ELSE 3 END',
                [$now, $now, $now],
            )
            ->orderBy('planned_start_at')
            ->paginate(12);

        return ['operations' => $operations];
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl touch-pan-y flex-col gap-5 sm:gap-6">
    <header class="overflow-hidden rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:p-7">
        <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
            <div>
                <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Control en campo</p>
                <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Check-in y check-out</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-blue-100">Selecciona un operativo y luego busca al miembro por nombre, cédula, grupo o estado de asistencia.</p>
            </div>
            <div class="rounded-2xl border border-white/15 bg-white/10 px-4 py-3 text-sm text-blue-50">
                <strong class="block text-white">Flujo rápido</strong>
                Operativo → miembro → confirmación
            </div>
        </div>
    </header>

    <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
        <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_15rem_auto] md:items-end">
            <flux:input
                wire:model.live.debounce.300ms="search"
                label="Buscar operativo"
                icon="magnifying-glass"
                placeholder="Nombre o lugar"
                inputmode="search"
                autocomplete="off"
                clearable
            />
            <flux:select wire:model.live="status" label="Estado del operativo">
                <flux:select.option value="all">Todos los operativos</flux:select.option>
                <flux:select.option value="in_progress">En curso</flux:select.option>
                <flux:select.option value="upcoming">Próximos</flux:select.option>
                <flux:select.option value="completed">Finalizados</flux:select.option>
                <flux:select.option value="cancelled">Cancelados</flux:select.option>
            </flux:select>
            <flux:button type="button" wire:click="clearFilters" variant="ghost" class="min-h-11 w-full justify-center md:w-auto">Limpiar</flux:button>
        </div>
    </section>

    <section aria-live="polite">
        <div class="mb-3 flex items-center justify-between gap-3 px-1">
            <p class="text-sm font-semibold text-slate-600">{{ $operations->total() }} {{ $operations->total() === 1 ? 'operativo encontrado' : 'operativos encontrados' }}</p>
            <p class="hidden text-xs text-slate-500 sm:block">Toca un operativo para comenzar</p>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($operations as $operation)
                @php
                    $isInProgress = ! $operation->isCancelled() && $operation->planned_start_at->isPast() && $operation->planned_end_at->isFuture();
                    $isUpcoming = ! $operation->isCancelled() && $operation->planned_start_at->isFuture();
                    $statusLabel = $operation->isCancelled() ? 'Cancelado' : ($isInProgress ? 'En curso' : ($isUpcoming ? 'Próximo' : 'Finalizado'));
                    $statusColor = $operation->isCancelled() ? 'red' : ($isInProgress ? 'green' : ($isUpcoming ? 'blue' : 'zinc'));
                    $requiredCapacity = (int) ($operation->requirement?->required_capacity ?? 0);
                    $missingParticipants = max($requiredCapacity - $operation->participants_count, 0);
                @endphp

                <article wire:key="attendance-operation-{{ $operation->id }}" class="flex min-h-full flex-col rounded-3xl border border-blue-100 bg-white p-5 shadow-sm transition hover:border-blue-300 hover:shadow-md">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-bold tracking-wide text-[#0876ad] uppercase">{{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->locale('es')->isoFormat('ddd D MMM · h:mm A') }}</p>
                            <h2 class="mt-2 text-lg font-bold text-[#0b1b38]">{{ $operation->name }}</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ $operation->location }}</p>
                        </div>
                        <flux:badge :color="$statusColor">{{ $statusLabel }}</flux:badge>
                    </div>

                    <div class="mt-5 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-blue-50 p-2.5">
                            <strong class="block text-xl text-blue-900">{{ $operation->participants_count }}</strong>
                            <span class="text-[11px] font-semibold text-blue-700">Asignados</span>
                        </div>
                        <div class="rounded-xl bg-emerald-50 p-2.5">
                            <strong class="block text-xl text-emerald-900">{{ $operation->in_service_count }}</strong>
                            <span class="text-[11px] font-semibold text-emerald-700">En servicio</span>
                        </div>
                        <div class="rounded-xl bg-slate-100 p-2.5">
                            <strong class="block text-xl text-slate-900">{{ $operation->attended_count }}</strong>
                            <span class="text-[11px] font-semibold text-slate-600">Asistieron</span>
                        </div>
                    </div>

                    <div class="mt-4 flex-1 rounded-xl {{ $missingParticipants > 0 ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-800' }} px-3 py-2 text-xs font-semibold">
                        @if ($missingParticipants > 0)
                            Preparación incompleta: faltan {{ $missingParticipants }} de {{ $requiredCapacity }} miembros.
                        @else
                            Dotación completa: {{ $operation->participants_count }} de {{ $requiredCapacity }} miembros.
                        @endif
                        @if ($operation->no_show_count > 0)
                            <span class="mt-1 block">{{ $operation->no_show_count }} {{ $operation->no_show_count === 1 ? 'inasistencia registrada' : 'inasistencias registradas' }}.</span>
                        @endif
                    </div>

                    @if ($operation->requirement)
                        <flux:button
                            :href="route('admin.operations.attendance', $operation)"
                            wire:navigate
                            variant="primary"
                            icon="check-circle"
                            class="mt-4 min-h-12 w-full justify-center"
                        >
                            {{ $operation->isCancelled() ? 'Ver historial' : 'Abrir control' }}
                        </flux:button>
                    @else
                        <flux:button disabled class="mt-4 min-h-12 w-full justify-center">Preparación pendiente</flux:button>
                    @endif
                </article>
            @empty
                <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center md:col-span-2 xl:col-span-3">
                    <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-blue-50 text-[#0876ad]">
                        <flux:icon.magnifying-glass class="size-6" />
                    </div>
                    <h2 class="mt-4 text-lg font-bold text-[#0b1b38]">No encontramos operativos</h2>
                    <p class="mt-1 text-sm text-slate-500">Cambia el texto o el estado seleccionado para ampliar la búsqueda.</p>
                    <flux:button type="button" wire:click="clearFilters" variant="primary" class="mt-5">Ver todos</flux:button>
                </div>
            @endforelse
        </div>

        @if ($operations->hasPages())
            <div class="mt-6 rounded-2xl border border-blue-100 bg-white p-3 shadow-sm">
                {{ $operations->links() }}
            </div>
        @endif
    </section>
</div>
