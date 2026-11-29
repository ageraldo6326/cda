<?php

use App\Actions\AssignGroupToOperation;
use App\Actions\BuildOperationGroupAssignmentDashboard;
use App\Actions\RemoveGroupFromOperation;
use App\Models\Group;
use App\Models\Operation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    protected BuildOperationGroupAssignmentDashboard $buildDashboard;

    #[Url(as: 'operativo')]
    public ?int $operationId = null;

    public function boot(BuildOperationGroupAssignmentDashboard $buildDashboard): void
    {
        $this->buildDashboard = $buildDashboard;
    }

    public function mount(): void
    {
        $this->ensureInternalUser();
        $this->operationId ??= Operation::query()->latestScheduled()->value('id');
    }

    public function updatedOperationId(): void
    {
        $this->resetValidation();
    }

    public function assignGroup(int $groupId, AssignGroupToOperation $assignGroup): void
    {
        $group = Group::query()->findOrFail($groupId);
        $assignGroup->handle($this->selectedOperation(), $group, auth()->user());

        $this->resetValidation();
        session()->flash('status', "El grupo {$group->name} fue asignado al operativo.");
    }

    public function removeGroup(int $groupId, RemoveGroupFromOperation $removeGroup): void
    {
        $group = Group::query()->findOrFail($groupId);
        $removeGroup->handle($this->selectedOperation(), $group, auth()->user());

        $this->resetValidation();
        session()->flash('status', "El grupo {$group->name} fue retirado del operativo.");
    }

    /** @return array<string, mixed> */
    public function with(): array
    {
        $operations = Operation::query()
            ->with('requirement')
            ->withCount('participants')
            ->latestScheduled()
            ->get();
        $operation = $this->operationId === null ? null : $operations->firstWhere('id', $this->operationId);

        return [
            'operations' => $operations,
            'dashboard' => $operation instanceof Operation ? $this->buildDashboard->handle($operation) : null,
        ];
    }

    private function selectedOperation(): Operation
    {
        $this->ensureInternalUser();

        return Operation::query()->findOrFail($this->operationId);
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 px-4 pb-10 sm:px-6">
    <header class="flex flex-col gap-4 rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:flex-row sm:items-end sm:justify-between sm:p-7">
        <div>
            <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Planificación de personal</p>
            <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Asignación de grupos</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">Completa progresivamente el total requerido y corrige cualquier conflicto de disponibilidad antes del operativo.</p>
        </div>
        <flux:button :href="route('admin.operations.index')" wire:navigate variant="primary" icon="arrow-left">Volver a asistencia</flux:button>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif

    @foreach ($errors->get('group_id') as $message)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @endforeach

    @if ($operations->isEmpty())
        <section class="rounded-3xl border border-dashed border-blue-200 bg-white p-10 text-center shadow-sm">
            <flux:icon.clipboard-document-list class="mx-auto size-12 text-[#0876ad]" />
            <h2 class="mt-4 text-xl font-bold">No hay operativos para organizar</h2>
            <p class="mt-2 text-sm text-slate-500">Crea un operativo con el total de miembros requeridos antes de asignar grupos.</p>
            <flux:button :href="route('admin.operations.index')" wire:navigate variant="primary" class="mt-5">Ir a operativos</flux:button>
        </section>
    @else
        <section class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm">
            <flux:select wire:model.live="operationId" label="Operativo que deseas organizar">
                @foreach ($operations as $operationOption)
                    <flux:select.option :value="$operationOption->id">
                        {{ $operationOption->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y') }} · {{ $operationOption->name }} · {{ $operationOption->participants_count }}/{{ $operationOption->requirement->required_capacity }} miembros{{ $operationOption->isCancelled() ? ' · Cancelado' : '' }}
                    </flux:select.option>
                @endforeach
            </flux:select>
        </section>

        @if ($dashboard)
            @php($operation = $dashboard['operation'])
            @php($progress = $dashboard['required'] > 0 ? min(($dashboard['assigned'] / $dashboard['required']) * 100, 100) : 0)

            <section class="rounded-3xl border border-blue-100 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($operation->isCancelled())
                                <flux:badge color="red">Operativo cancelado</flux:badge>
                            @else
                                <flux:badge :color="$dashboard['is_complete'] ? 'green' : 'amber'">
                                    {{ $dashboard['is_complete'] ? 'Asignación completada' : 'Asignación incompleta' }}
                                </flux:badge>
                            @endif
                            <span class="text-xs font-semibold text-slate-500">{{ $operation->location }}</span>
                        </div>
                        <h2 class="mt-2 text-xl font-bold text-[#0b1b38]">{{ $operation->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} — {{ $operation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="grid grid-cols-3 gap-2 text-center sm:min-w-80">
                        <div class="rounded-xl bg-blue-50 p-3"><strong class="block text-xl text-blue-800">{{ $dashboard['required'] }}</strong><span class="text-xs font-semibold text-slate-600">Requeridos</span></div>
                        <div class="rounded-xl bg-emerald-50 p-3"><strong class="block text-xl text-emerald-800">{{ $dashboard['assigned'] }}</strong><span class="text-xs font-semibold text-slate-600">Asignados</span></div>
                        <div class="rounded-xl bg-amber-50 p-3"><strong class="block text-xl text-amber-800">{{ $dashboard['remaining'] }}</strong><span class="text-xs font-semibold text-slate-600">Pendientes</span></div>
                    </div>
                </div>
                <div class="mt-5 h-3 overflow-hidden rounded-full bg-slate-100" aria-label="Progreso de asignación">
                    <div class="h-full rounded-full bg-[#0876ad] transition-all" style="width: {{ $progress }}%"></div>
                </div>
                @if ($operation->isCancelled())
                    <p class="mt-2 text-sm font-semibold text-red-700">Los grupos y sus miembros están liberados. Las asignaciones se muestran solo como historial.</p>
                @elseif (! $dashboard['is_complete'])
                    <p class="mt-2 text-sm font-semibold text-amber-700">Este operativo todavía no está completado: faltan {{ $dashboard['remaining'] }} miembros.</p>
                @endif
            </section>

            <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-[#0b1b38]">Grupos ya asignados</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ $operation->isCancelled() ? 'Se conservan para mantener el historial del operativo cancelado.' : 'Puedes retirarlos mientras no tengan asistencia ni hospedaje registrado.' }}</p>
                    </div>
                    <flux:badge color="blue">{{ $dashboard['assigned_groups']->count() }}</flux:badge>
                </div>

                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @forelse ($dashboard['assigned_groups'] as $assignedGroup)
                        <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4" wire:key="assigned-group-{{ $assignedGroup['group']->id }}">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <strong class="text-[#0b1b38]">{{ $assignedGroup['group']->name }}</strong>
                                    <p class="mt-1 text-sm text-emerald-800">{{ $assignedGroup['assigned_capacity'] }} {{ $assignedGroup['assigned_capacity'] === 1 ? 'miembro asignado' : 'miembros asignados' }}</p>
                                </div>
                                @unless ($operation->isCancelled())
                                    <flux:button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        icon="trash"
                                        wire:click="removeGroup({{ $assignedGroup['group']->id }})"
                                        wire:confirm="¿Retirar este grupo y todos sus miembros del operativo?"
                                        aria-label="Retirar {{ $assignedGroup['group']->name }}"
                                    />
                                @endunless
                            </div>
                        </article>
                    @empty
                        <div class="rounded-2xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 sm:col-span-2 lg:col-span-3">Todavía no se ha asignado ningún grupo.</div>
                    @endforelse
                </div>
            </section>

            @if ($operation->isCancelled())
                <flux:callout variant="danger" icon="x-circle" heading="No se pueden asignar más grupos a un operativo cancelado." />
            @else
            <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
                <div>
                    <h3 class="font-bold text-[#0b1b38]">Grupos disponibles para asignar</h3>
                    <p class="mt-1 text-sm text-slate-500">Cada asignación incorpora a todos los miembros actuales del grupo y vuelve a validar sus fechas al guardar.</p>
                </div>

                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                    @foreach ($dashboard['group_options'] as $groupOption)
                        @continue($groupOption['is_assigned'])
                        <article class="rounded-2xl border p-4 {{ $groupOption['conflicts']->isNotEmpty() ? 'border-red-200 bg-red-50/50' : 'border-slate-200 bg-white' }}" wire:key="candidate-group-{{ $groupOption['group']->id }}">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <strong class="text-[#0b1b38]">{{ $groupOption['group']->name }}</strong>
                                        <flux:badge :color="$groupOption['conflicts']->isEmpty() ? 'blue' : 'red'">{{ $groupOption['member_count'] }} miembros</flux:badge>
                                    </div>
                                    @if ($groupOption['member_count'] === 0)
                                        <p class="mt-2 text-sm font-semibold text-amber-700">Este grupo no tiene miembros registrados.</p>
                                    @elseif ($groupOption['exceeds_remaining'])
                                        <p class="mt-2 text-sm font-semibold text-amber-700">No cabe completo: solo faltan {{ $dashboard['remaining'] }} miembros.</p>
                                    @elseif ($groupOption['conflicts']->isEmpty())
                                        <p class="mt-2 text-sm text-emerald-700">Todos sus miembros están disponibles para estas fechas.</p>
                                    @endif
                                </div>
                                <flux:button
                                    type="button"
                                    size="sm"
                                    variant="primary"
                                    wire:click="assignGroup({{ $groupOption['group']->id }})"
                                    :disabled="! $groupOption['can_assign']"
                                >Asignar grupo</flux:button>
                            </div>

                            @if ($groupOption['conflicts']->isNotEmpty())
                                <div class="mt-4 rounded-xl border border-red-200 bg-white p-3">
                                    <p class="text-sm font-bold text-red-800">Conflictos que debes corregir</p>
                                    <ul class="mt-2 grid gap-1 text-sm text-red-700">
                                        @foreach ($groupOption['conflicts'] as $conflict)
                                            <li>• {{ $conflict }}</li>
                                        @endforeach
                                    </ul>
                                    <flux:button :href="route('admin.groups.index')" wire:navigate size="sm" variant="ghost" class="mt-3">Ir a organizar grupos</flux:button>
                                </div>
                            @endif

                            @if ($groupOption['member_count'] > 0)
                                <details class="mt-4 rounded-xl bg-slate-50 p-3">
                                    <summary class="cursor-pointer text-sm font-semibold text-slate-700">Ver miembros del grupo</summary>
                                    <ul class="mt-3 grid gap-2 text-sm text-slate-600 sm:grid-cols-2">
                                        @foreach ($groupOption['group']->members as $member)
                                            <li>{{ $member->militaryRank->name }} {{ $member->full_name }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
            @endif
        @endif
    @endif
</div>
