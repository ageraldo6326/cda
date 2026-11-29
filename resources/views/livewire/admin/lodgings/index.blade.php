<?php

use App\Actions\ConfigureOperationLodging;
use App\Actions\DeleteOperationLodging;
use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\OperationLodgingUnit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'buscar')]
    public string $search = '';

    public ?int $editingLodgingId = null;

    /** @var array{operation_id: int|string, name: string, address: string} */
    public array $lodgingForm = ['operation_id' => '', 'name' => '', 'address' => ''];

    public function mount(): void
    {
        $this->ensureInternalUser();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateLodging(): void
    {
        $this->ensureInternalUser();
        $this->editingLodgingId = null;
        $this->lodgingForm = ['operation_id' => '', 'name' => '', 'address' => ''];
        $this->resetValidation();
        $this->modal('lodging-form')->show();
    }

    public function openEditLodging(int $lodgingId): void
    {
        $lodging = $this->lodging($lodgingId);
        $this->editingLodgingId = $lodging->id;
        $this->lodgingForm = [
            'operation_id' => $lodging->operation_id,
            'name' => $lodging->name,
            'address' => $lodging->address ?? '',
        ];
        $this->resetValidation();
        $this->modal('lodging-form')->show();
    }

    public function saveLodging(ConfigureOperationLodging $configureLodging): void
    {
        $this->ensureInternalUser();

        if ($this->editingLodgingId === null) {
            $validated = $this->validate([
                'lodgingForm.operation_id' => ['required', 'integer'],
            ], [
                'lodgingForm.operation_id.required' => 'Selecciona el operativo al que pertenecerá el alojamiento.',
            ]);

            $operation = Operation::query()
                ->whereNull('cancelled_at')
                ->whereDoesntHave('lodging')
                ->find($validated['lodgingForm']['operation_id']);

            if (! $operation) {
                throw ValidationException::withMessages([
                    'lodgingForm.operation_id' => 'El operativo seleccionado ya tiene alojamiento o no está disponible.',
                ]);
            }
        } else {
            $operation = $this->lodging($this->editingLodgingId)->operation;
        }

        $lodging = $configureLodging->handle($operation, $this->lodgingForm, auth()->user());
        $wasCreated = $this->editingLodgingId === null;
        $this->editingLodgingId = null;
        $this->modal('lodging-form')->close();
        session()->flash('status', $wasCreated
            ? "El alojamiento {$lodging->name} fue creado para {$operation->name}."
            : "El alojamiento {$lodging->name} fue actualizado.");
    }

    public function deleteLodging(int $lodgingId, DeleteOperationLodging $deleteLodging): void
    {
        $lodging = $this->lodging($lodgingId);
        $lodgingName = $lodging->name;
        $deleteLodging->handle($lodging, auth()->user());
        session()->flash('status', "El alojamiento {$lodgingName}, sus unidades y distribuciones fueron eliminados.");
    }

    /** @return array{lodgings: LengthAwarePaginator<int, OperationLodging>, availableOperations: Collection<int, Operation>, editingOperation: ?Operation} */
    public function with(): array
    {
        $search = trim($this->search);
        $lodgings = OperationLodging::query()
            ->with([
                'operation:id,name,location,planned_start_at,planned_end_at,cancelled_at',
                'units:id,operation_lodging_id,name,capacity',
                'units.assignments:id,operation_lodging_unit_id',
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $searchQuery) use ($search): void {
                    $searchQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%")
                        ->orWhereHas('operation', fn (Builder $operationQuery) => $operationQuery->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('id')
            ->paginate(9);
        $availableOperations = Operation::query()
            ->whereNull('cancelled_at')
            ->whereDoesntHave('lodging')
            ->latestScheduled()
            ->get(['id', 'name', 'location', 'planned_start_at', 'planned_end_at']);
        $editingOperation = $this->editingLodgingId === null
            ? null
            : OperationLodging::query()->with('operation')->find($this->editingLodgingId)?->operation;

        return compact('lodgings', 'availableOperations', 'editingOperation');
    }

    private function lodging(int $lodgingId): OperationLodging
    {
        $this->ensureInternalUser();

        return OperationLodging::query()->with('operation')->findOrFail($lodgingId);
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 px-4 pb-10 sm:px-6">
    <header class="flex flex-col gap-4 rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:flex-row sm:items-end sm:justify-between sm:p-7">
        <div>
            <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Estructuras por operativo</p>
            <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Alojamientos</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-300">Consulta qué alojamiento pertenece a cada operativo y administra sus habitaciones, villas y distribución de miembros.</p>
        </div>
        <flux:button wire:click="openCreateLodging" variant="primary" icon="plus" :disabled="$availableOperations->isEmpty()">Nuevo alojamiento</flux:button>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif
    @foreach (['lodging', 'name', 'address', 'lodgingForm.operation_id'] as $errorKey)
        @error($errorKey)<flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />@enderror
    @endforeach

    <section class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar alojamiento u operativo" class="w-full sm:max-w-xl" />
            @if ($availableOperations->isEmpty())
                <p class="text-sm text-slate-500">Todos los operativos activos ya tienen alojamiento.</p>
            @else
                <p class="text-sm text-slate-500">{{ $availableOperations->count() }} {{ $availableOperations->count() === 1 ? 'operativo disponible' : 'operativos disponibles' }}</p>
            @endif
        </div>
    </section>

    @if ($lodgings->isEmpty())
        <section class="grid min-h-72 place-items-center rounded-3xl border border-dashed border-blue-200 bg-white p-8 text-center shadow-sm">
            <div class="max-w-xl">
                <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-blue-50 text-[#0876ad]"><flux:icon.building-office-2 class="size-7" /></div>
                <h2 class="mt-4 text-xl font-bold text-[#0b1b38]">No hay alojamientos que mostrar</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Cada alojamiento se crea para un solo operativo y su estructura se configura de forma independiente.</p>
                @if ($availableOperations->isNotEmpty())
                    <flux:button wire:click="openCreateLodging" variant="primary" icon="plus" class="mt-5">Crear alojamiento</flux:button>
                @endif
            </div>
        </section>
    @else
        <section class="grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
            @foreach ($lodgings as $lodging)
                @php($capacity = $lodging->units->sum('capacity'))
                @php($assigned = $lodging->units->sum(fn (OperationLodgingUnit $unit): int => $unit->assignments->count()))
                <article wire:key="lodging-card-{{ $lodging->id }}" class="flex flex-col rounded-3xl border border-blue-100 bg-white p-5 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:badge color="blue">{{ $lodging->operation->name }}</flux:badge>
                                @if ($lodging->operation->isCancelled())<flux:badge color="red">Cancelado</flux:badge>@endif
                            </div>
                            <h2 class="mt-3 truncate text-lg font-bold text-[#0b1b38]">{{ $lodging->name }}</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ $lodging->address ?: $lodging->operation->location }}</p>
                        </div>
                        <div class="grid size-11 shrink-0 place-items-center rounded-2xl bg-blue-50 text-[#0876ad]"><flux:icon.building-office-2 class="size-6" /></div>
                    </div>

                    <div class="mt-4 rounded-2xl bg-slate-50 p-3 text-sm text-slate-600">
                        <strong class="block text-[#0b1b38]">Vigencia del operativo</strong>
                        <span>{{ $lodging->operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} — {{ $lodging->operation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</span>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-2 text-center">
                        <div class="rounded-xl bg-blue-50 p-2"><strong class="block text-lg text-blue-800">{{ $lodging->units->count() }}</strong><span class="text-xs text-slate-600">Unidades</span></div>
                        <div class="rounded-xl bg-emerald-50 p-2"><strong class="block text-lg text-emerald-800">{{ $capacity }}</strong><span class="text-xs text-slate-600">Capacidad</span></div>
                        <div class="rounded-xl bg-amber-50 p-2"><strong class="block text-lg text-amber-800">{{ $assigned }}</strong><span class="text-xs text-slate-600">Asignados</span></div>
                    </div>

                    <div class="mt-auto flex flex-wrap gap-2 pt-5">
                        <flux:button size="sm" :href="route('admin.operations.lodging', $lodging->operation)" wire:navigate variant="primary" icon="users">Habitaciones y distribución</flux:button>
                        <flux:button size="sm" :href="route('admin.operations.index', ['operativo' => $lodging->operation_id])" wire:navigate variant="ghost">Ver operativo</flux:button>
                        @unless ($lodging->operation->isCancelled())
                            <flux:button size="sm" wire:click="openEditLodging({{ $lodging->id }})" variant="ghost" icon="pencil-square">Editar</flux:button>
                            <flux:button size="sm" wire:click="deleteLodging({{ $lodging->id }})" wire:confirm="¿Eliminar este alojamiento? También se eliminarán todas sus habitaciones, villas y distribuciones de miembros." variant="danger" icon="trash">Eliminar</flux:button>
                        @endunless
                    </div>
                </article>
            @endforeach
        </section>

        <flux:pagination :paginator="$lodgings" />
    @endif

    <flux:modal name="lodging-form" class="w-full max-w-lg" :dismissible="false">
        <form wire:submit="saveLodging" class="grid gap-5">
            <div>
                <flux:heading size="lg">{{ $editingLodgingId === null ? 'Nuevo alojamiento' : 'Editar alojamiento' }}</flux:heading>
                <flux:text class="mt-1">La estructura pertenecerá exclusivamente al operativo seleccionado.</flux:text>
            </div>

            @if ($editingLodgingId === null)
                <flux:select wire:model="lodgingForm.operation_id" label="Operativo" required>
                    <flux:select.option value="">Selecciona un operativo</flux:select.option>
                    @foreach ($availableOperations as $operation)
                        <flux:select.option :value="$operation->id">{{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y') }} · {{ $operation->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @elseif ($editingOperation)
                <div class="rounded-2xl bg-blue-50 p-3 text-sm"><span class="block text-xs font-bold text-blue-700 uppercase">Operativo asociado</span><strong class="mt-1 block text-[#0b1b38]">{{ $editingOperation->name }}</strong></div>
            @endif

            <flux:input wire:model="lodgingForm.name" label="Nombre o referencia" required />
            <flux:textarea wire:model="lodgingForm.address" label="Dirección o ubicación (opcional)" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar alojamiento</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
