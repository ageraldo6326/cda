<?php

use App\Actions\AssignOperationLodgingUnit;
use App\Actions\ConfigureOperationLodging;
use App\Actions\DeleteOperationLodgingUnit;
use App\Actions\RemoveOperationLodgingAssignment;
use App\Actions\SaveOperationLodgingUnit;
use App\Enums\VillaType;
use App\Models\Group;
use App\Models\Operation;
use App\Models\OperationLodging;
use App\Models\OperationLodgingAssignment;
use App\Models\OperationLodgingUnit;
use App\Models\OperationParticipant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public Operation $operation;

    /** @var array{name: string, address: string} */
    public array $lodgingForm = ['name' => '', 'address' => ''];

    /** @var array{name: string, type: string, capacity: int, location: string} */
    public array $unitForm = ['name' => '', 'type' => 'room', 'capacity' => 1, 'location' => ''];

    public ?int $editingUnitId = null;

    public ?int $selectedUnitId = null;

    public ?int $selectedGroupId = null;

    /** @var list<int> */
    public array $selectedParticipantIds = [];

    public string $search = '';

    public function mount(Operation $operation): void
    {
        $this->ensureInternalUser();
        $this->operation = $operation;
    }

    public function openLodgingForm(): void
    {
        $this->ensureInternalUser();
        $lodging = OperationLodging::query()->where('operation_id', $this->operation->id)->first();
        $this->lodgingForm = [
            'name' => $lodging?->name ?? $this->operation->location,
            'address' => $lodging?->address ?? '',
        ];
        $this->resetValidation();
        $this->modal('operation-lodging-form')->show();
    }

    public function saveLodging(ConfigureOperationLodging $configureLodging): void
    {
        $lodging = $configureLodging->handle($this->operation, $this->lodgingForm, auth()->user());
        $this->modal('operation-lodging-form')->close();
        session()->flash('status', "El alojamiento {$lodging->name} quedó configurado para este operativo.");
    }

    public function openCreateUnit(): void
    {
        $this->ensureInternalUser();
        $this->requireLodging();
        $this->editingUnitId = null;
        $this->unitForm = ['name' => '', 'type' => VillaType::Room->value, 'capacity' => 1, 'location' => ''];
        $this->resetValidation();
        $this->modal('operation-lodging-unit-form')->show();
    }

    public function openEditUnit(int $unitId): void
    {
        $unit = $this->unit($unitId);
        $this->editingUnitId = $unit->id;
        $this->unitForm = [
            'name' => $unit->name,
            'type' => $unit->type->value,
            'capacity' => $unit->capacity,
            'location' => $unit->location ?? '',
        ];
        $this->resetValidation();
        $this->modal('operation-lodging-unit-form')->show();
    }

    public function saveUnit(SaveOperationLodgingUnit $saveUnit): void
    {
        $unit = $this->editingUnitId === null ? null : $this->unit($this->editingUnitId);
        $savedUnit = $saveUnit->handle($this->operation, $this->unitForm, auth()->user(), $unit);
        $this->editingUnitId = null;
        $this->modal('operation-lodging-unit-form')->close();
        session()->flash('status', "La unidad {$savedUnit->name} fue guardada.");
    }

    public function deleteUnit(int $unitId, DeleteOperationLodgingUnit $deleteUnit): void
    {
        $unit = $this->unit($unitId);
        $deleteUnit->handle($this->operation, $unit, auth()->user());

        if ($this->selectedUnitId === $unitId) {
            $this->selectedUnitId = null;
        }

        session()->flash('status', "La unidad {$unit->name} fue eliminada.");
    }

    public function selectGroupParticipants(): void
    {
        $this->ensureInternalUser();

        if ($this->selectedGroupId === null) {
            $this->selectedParticipantIds = [];

            return;
        }

        Group::query()->findOrFail($this->selectedGroupId);
        $this->selectedParticipantIds = OperationParticipant::query()
            ->where('operation_id', $this->operation->id)
            ->where('group_id', $this->selectedGroupId)
            ->orderBy('id')
            ->pluck('id')
            ->all();
    }

    public function updatedSelectedGroupId(): void
    {
        $this->selectGroupParticipants();
    }

    public function clearSelection(): void
    {
        $this->selectedGroupId = null;
        $this->selectedParticipantIds = [];
    }

    public function assignSelected(AssignOperationLodgingUnit $assignUnit): void
    {
        abort_if($this->selectedUnitId === null, 404);
        $unit = $this->unit($this->selectedUnitId);
        $assignUnit->handle($this->operation, $unit, $this->selectedParticipantIds, auth()->user());

        $this->selectedParticipantIds = [];
        $this->selectedGroupId = null;
        session()->flash('status', "La selección fue distribuida en {$unit->name}.");
    }

    public function removeAssignment(int $assignmentId, RemoveOperationLodgingAssignment $removeAssignment): void
    {
        $assignment = OperationLodgingAssignment::query()
            ->with(['participant.member:id,full_name'])
            ->whereHas('participant', fn (Builder $query) => $query->where('operation_id', $this->operation->id))
            ->findOrFail($assignmentId);
        $memberName = $assignment->participant->member->full_name;
        $removeAssignment->handle($this->operation, $assignment, auth()->user());
        session()->flash('status', "{$memberName} quedó pendiente de distribución.");
    }

    /** @return array<string, mixed> */
    public function with(): array
    {
        $operation = Operation::query()->with('requirement')->findOrFail($this->operation->id);
        $lodging = OperationLodging::query()
            ->with([
                'units.assignments.participant.member.militaryRank:id,name',
                'units.assignments.participant.group:id,name',
            ])
            ->withCount('units')
            ->where('operation_id', $operation->id)
            ->first();
        $participants = OperationParticipant::query()
            ->where('operation_id', $operation->id)
            ->with([
                'member:id,full_name,identification_number,military_rank_id',
                'member.militaryRank:id,name',
                'group:id,name',
                'lodgingAssignment.unit:id,name,type',
            ])
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $search = trim($this->search);
                $identification = preg_replace('/\D+/', '', $search) ?? '';

                $query->whereHas('member', function (Builder $memberQuery) use ($identification, $search): void {
                    $memberQuery->where('full_name', 'like', "%{$search}%");

                    if ($identification !== '') {
                        $memberQuery->orWhere('identification_number', 'like', "%{$identification}%");
                    }
                });
            })
            ->orderBy('group_id')
            ->orderBy('id')
            ->get();
        $groups = Group::query()
            ->whereHas('operationParticipants', fn (Builder $query) => $query->where('operation_id', $operation->id))
            ->withCount(['operationParticipants as operation_participants_count' => fn (Builder $query) => $query->where('operation_id', $operation->id)])
            ->orderBy('name')
            ->get(['id', 'name']);

        return [
            'currentOperation' => $operation,
            'lodging' => $lodging,
            'participants' => $participants,
            'groups' => $groups,
            'totalCapacity' => $lodging?->units->sum('capacity') ?? 0,
            'assignedCount' => $lodging?->units->sum(fn (OperationLodgingUnit $unit): int => $unit->assignments->count()) ?? 0,
        ];
    }

    private function requireLodging(): OperationLodging
    {
        return OperationLodging::query()->where('operation_id', $this->operation->id)->firstOrFail();
    }

    private function unit(int $unitId): OperationLodgingUnit
    {
        $this->ensureInternalUser();

        return OperationLodgingUnit::query()
            ->whereHas('lodging', fn (Builder $query) => $query->where('operation_id', $this->operation->id))
            ->findOrFail($unitId);
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 px-4 pb-10 sm:px-6">
    <header class="rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:p-7">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Alojamiento exclusivo del operativo</p>
                <h1 class="mt-2 text-2xl font-bold sm:text-3xl">{{ $currentOperation->name }}</h1>
                <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-300">
                    Define aquí la estructura y distribución que aplicarán únicamente del
                    {{ $currentOperation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}
                    al {{ $currentOperation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}.
                </p>
            </div>
            <flux:button :href="route('admin.operations.index', ['operativo' => $currentOperation->id])" wire:navigate icon="arrow-left">Volver al operativo</flux:button>
        </div>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif
    @foreach (['lodging', 'unit', 'assignment', 'participant_ids', 'name', 'capacity'] as $errorKey)
        @error($errorKey)<flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />@enderror
    @endforeach

    @if ($currentOperation->isCancelled())
        <flux:callout variant="danger" icon="x-circle" heading="Operativo cancelado">
            La estructura y distribución se conservan únicamente como historial y no pueden modificarse.
        </flux:callout>
    @endif

    @if ($lodging === null)
        <section class="grid min-h-80 place-items-center rounded-3xl border border-dashed border-blue-200 bg-white p-8 text-center shadow-sm">
            <div class="max-w-xl">
                <div class="mx-auto grid size-14 place-items-center rounded-2xl bg-blue-50 text-[#0876ad]"><flux:icon.building-office-2 class="size-7" /></div>
                <h2 class="mt-4 text-xl font-bold text-[#0b1b38]">Este operativo no tiene alojamiento</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">El alojamiento es opcional. Si se necesita, crea una estructura exclusiva para este operativo; no se reutilizarán habitaciones ni distribuciones de otros eventos.</p>
                @unless ($currentOperation->isCancelled())
                    <flux:button wire:click="openLodgingForm" variant="primary" icon="plus" class="mt-5">Crear alojamiento del operativo</flux:button>
                @endunless
            </div>
        </section>
    @else
        <section class="rounded-3xl border border-blue-100 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Plan de alojamiento</p>
                    <h2 class="mt-1 text-xl font-bold text-[#0b1b38]">{{ $lodging->name }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $lodging->address ?: 'Sin dirección adicional' }}</p>
                </div>
                @unless ($currentOperation->isCancelled())
                    <div class="flex flex-wrap gap-2">
                        <flux:button wire:click="openLodgingForm" icon="pencil-square">Editar datos</flux:button>
                        <flux:button wire:click="openCreateUnit" variant="primary" icon="plus">Agregar unidad</flux:button>
                    </div>
                @endunless
            </div>
            <div class="mt-5 grid grid-cols-3 gap-3 text-center">
                <div class="rounded-2xl bg-blue-50 p-3"><strong class="block text-2xl text-blue-800">{{ $lodging->units_count }}</strong><span class="text-xs font-semibold text-slate-600">Unidades</span></div>
                <div class="rounded-2xl bg-emerald-50 p-3"><strong class="block text-2xl text-emerald-800">{{ $totalCapacity }}</strong><span class="text-xs font-semibold text-slate-600">Capacidad</span></div>
                <div class="rounded-2xl bg-amber-50 p-3"><strong class="block text-2xl text-amber-800">{{ $assignedCount }}</strong><span class="text-xs font-semibold text-slate-600">Distribuidos</span></div>
            </div>
        </section>

        <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex items-center justify-between gap-3">
                <div><h2 class="font-bold text-[#0b1b38]">Habitaciones y villas de este operativo</h2><p class="mt-1 text-sm text-slate-500">La estructura no se comparte con ningún otro operativo.</p></div>
                <flux:badge color="blue">{{ $lodging->units->count() }}</flux:badge>
            </div>
            <div class="mt-4 grid gap-4 lg:grid-cols-2">
                @forelse ($lodging->units as $unit)
                    <article wire:key="operation-unit-{{ $unit->id }}" class="rounded-2xl border border-slate-200 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2"><h3 class="font-bold text-[#0b1b38]">{{ $unit->name }}</h3><flux:badge>{{ $unit->type->label() }}</flux:badge></div>
                                <p class="mt-1 text-sm text-slate-500">{{ $unit->location ?: 'Sin ubicación adicional' }}</p>
                                <p class="mt-2 text-sm font-semibold text-[#0876ad]">{{ $unit->assignments->count() }}/{{ $unit->capacity }} plazas ocupadas</p>
                            </div>
                            @unless ($currentOperation->isCancelled())
                                <div class="flex gap-1">
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEditUnit({{ $unit->id }})" aria-label="Editar {{ $unit->name }}" />
                                    <flux:button size="sm" variant="ghost" icon="trash" wire:click="deleteUnit({{ $unit->id }})" wire:confirm="¿Eliminar esta unidad?" aria-label="Eliminar {{ $unit->name }}" />
                                </div>
                            @endunless
                        </div>
                        <div class="mt-3 grid gap-2">
                            @forelse ($unit->assignments as $assignment)
                                <div wire:key="operation-lodging-assignment-{{ $assignment->id }}" class="flex items-center justify-between gap-3 rounded-xl bg-slate-50 p-3 text-sm">
                                    <span class="min-w-0"><strong class="block truncate text-[#0b1b38]">{{ $assignment->participant->member->militaryRank->name }} {{ $assignment->participant->member->full_name }}</strong><span class="text-xs text-slate-500">{{ $assignment->participant->group->name }}</span></span>
                                    @unless ($currentOperation->isCancelled())<flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeAssignment({{ $assignment->id }})" aria-label="Retirar distribución" />@endunless
                                </div>
                            @empty
                                <p class="rounded-xl bg-slate-50 p-3 text-sm text-slate-500">Sin miembros distribuidos.</p>
                            @endforelse
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm text-slate-500 lg:col-span-2">Agrega las habitaciones o villas necesarias para este operativo.</div>
                @endforelse
            </div>
        </section>

        @if ($lodging->units->isNotEmpty() && $participants->isNotEmpty() && ! $currentOperation->isCancelled())
            <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
                <div><h2 class="font-bold text-[#0b1b38]">Distribuir miembros o grupos</h2><p class="mt-1 text-sm text-slate-500">Selecciona un grupo completo o miembros individuales y luego asígnalos a una unidad.</p></div>
                <div class="mt-4 grid gap-3 lg:grid-cols-[1fr_1fr_auto] lg:items-end">
                    <flux:select wire:model.change.live="selectedGroupId" label="Grupo del operativo"><flux:select.option value="">Selecciona un grupo</flux:select.option>@foreach ($groups as $group)<flux:select.option :value="$group->id">{{ $group->name }} · {{ $group->operation_participants_count }}</flux:select.option>@endforeach</flux:select>
                    <flux:select wire:model.change.live="selectedUnitId" label="Unidad de destino"><flux:select.option value="">Selecciona una unidad</flux:select.option>@foreach ($lodging->units as $unit)<flux:select.option :value="$unit->id">{{ $unit->name }} · {{ $unit->capacity - $unit->assignments->count() }} disponibles</flux:select.option>@endforeach</flux:select>
                    <flux:button type="button" wire:click="assignSelected" wire:loading.attr="disabled" wire:target="assignSelected" variant="primary" :disabled="$selectedUnitId === null || $selectedParticipantIds === []">
                        @if ($selectedParticipantIds === [])
                            Selecciona miembros
                        @elseif (count($selectedParticipantIds) === 1)
                            Asignar 1 miembro
                        @else
                            Asignar {{ count($selectedParticipantIds) }} miembros
                        @endif
                    </flux:button>
                </div>
                <p class="mt-2 text-xs text-slate-500">Al elegir un grupo se seleccionan todos sus miembros. Puedes desmarcar personas antes de asignar.</p>
                <div class="mt-4 flex items-end gap-3"><flux:input wire:model.live.debounce.300ms="search" label="Buscar miembro" placeholder="Nombre o cédula" icon="magnifying-glass" class="flex-1" /><flux:button wire:click="clearSelection" variant="ghost">Limpiar</flux:button></div>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($participants as $participant)
                        <label wire:key="lodging-participant-{{ $participant->id }}" class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 p-3 hover:border-blue-300">
                            <input type="checkbox" wire:model.change.live.number="selectedParticipantIds" value="{{ $participant->id }}" @checked(in_array($participant->id, $selectedParticipantIds, true)) class="mt-1 size-4 rounded border-slate-300 text-[#0876ad] focus:ring-[#0876ad]">
                            <span class="min-w-0"><strong class="block truncate text-sm text-[#0b1b38]">{{ $participant->member->militaryRank->name }} {{ $participant->member->full_name }}</strong><span class="block text-xs text-slate-500">{{ $participant->group->name }}</span>@if ($participant->lodgingAssignment)<flux:badge size="sm" color="green" class="mt-2">{{ $participant->lodgingAssignment->unit->name }}</flux:badge>@else<flux:badge size="sm" color="amber" class="mt-2">Pendiente</flux:badge>@endif</span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endif
    @endif

    <flux:modal name="operation-lodging-form" class="w-full max-w-lg" :dismissible="false">
        <form wire:submit="saveLodging" class="grid gap-5">
            <div><flux:heading size="lg">Alojamiento del operativo</flux:heading><flux:text class="mt-1">Esta estructura y su distribución pertenecerán únicamente a {{ $currentOperation->name }}.</flux:text></div>
            <flux:input wire:model="lodgingForm.name" label="Nombre o referencia" required />
            <flux:textarea wire:model="lodgingForm.address" label="Dirección o ubicación (opcional)" />
            <div class="flex justify-end gap-2"><flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close><flux:button type="submit" variant="primary">Guardar alojamiento</flux:button></div>
        </form>
    </flux:modal>

    <flux:modal name="operation-lodging-unit-form" class="w-full max-w-lg" :dismissible="false">
        <form wire:submit="saveUnit" class="grid gap-5">
            <div><flux:heading size="lg">{{ $editingUnitId === null ? 'Nueva unidad' : 'Editar unidad' }}</flux:heading><flux:text class="mt-1">Define una habitación o villa disponible solo para este operativo.</flux:text></div>
            <flux:input wire:model="unitForm.name" label="Nombre" required />
            <div class="grid gap-4 sm:grid-cols-2"><flux:select wire:model="unitForm.type" label="Tipo" required>@foreach (VillaType::cases() as $type)<flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>@endforeach</flux:select><flux:input type="number" min="1" max="500" wire:model="unitForm.capacity" label="Capacidad" required /></div>
            <flux:textarea wire:model="unitForm.location" label="Ubicación interna (opcional)" />
            <div class="flex justify-end gap-2"><flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close><flux:button type="submit" variant="primary">Guardar unidad</flux:button></div>
        </form>
    </flux:modal>
</div>
