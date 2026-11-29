<?php

use App\Actions\BuildOperationControlDashboard;
use App\Actions\CancelOperation;
use App\Actions\CheckInOperationParticipant;
use App\Actions\CheckOutOperationParticipant;
use App\Actions\ClearOperationParticipantNoShow;
use App\Actions\CreateOperation;
use App\Actions\MarkOperationParticipantNoShow;
use App\Actions\RemoveGroupFromOperation;
use App\Actions\ReverseOperationParticipantCheckIn;
use App\Actions\SetOperationParticipantsLodgingRequirement;
use App\Actions\UpdateOperation;
use App\Enums\OperationRequirementSource;
use App\Models\Group;
use App\Models\Operation;
use App\Models\OperationParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    protected BuildOperationControlDashboard $buildDashboard;

    #[Url(as: 'operativo')]
    public ?int $operationId = null;

    #[Url(as: 'grupo')]
    public ?int $groupId = null;

    #[Url(as: 'buscar')]
    public string $search = '';

    /** @var array<string, mixed> */
    public array $operationForm = [];

    public ?int $editingOperationId = null;

    public string $cancellationReason = '';

    /** @var list<int|string> */
    public array $selectedParticipantIds = [];

    public function boot(BuildOperationControlDashboard $buildDashboard): void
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
        $this->groupId = null;
        $this->search = '';
        $this->selectedParticipantIds = [];
    }

    public function openCreateOperation(): void
    {
        $this->ensureInternalUser();
        $this->editingOperationId = null;
        $now = CarbonImmutable::now((string) config('hospitality.operational_timezone'))->addHour()->startOfHour();
        $this->operationForm = [
            'name' => '',
            'reason' => '',
            'location' => '',
            'planned_start_at' => $now->format('Y-m-d\TH:i'),
            'planned_end_at' => $now->addDay()->format('Y-m-d\TH:i'),
            'source' => OperationRequirementSource::Internal->value,
            'requester_name' => '',
            'required_capacity' => 1,
        ];
        $this->resetValidation();
        $this->modal('operation-form')->show();
    }

    public function openEditOperation(): void
    {
        $operation = $this->selectedOperation()->load('requirement');

        if ($operation->isCancelled()) {
            throw ValidationException::withMessages([
                'operation' => 'Un operativo cancelado no puede editarse.',
            ]);
        }

        $timezone = (string) config('hospitality.operational_timezone');
        $this->editingOperationId = $operation->id;
        $this->operationForm = [
            'name' => $operation->name,
            'reason' => $operation->reason,
            'location' => $operation->location,
            'planned_start_at' => $operation->planned_start_at->setTimezone($timezone)->format('Y-m-d\TH:i'),
            'planned_end_at' => $operation->planned_end_at->setTimezone($timezone)->format('Y-m-d\TH:i'),
            'source' => $operation->requirement->source->value,
            'requester_name' => $operation->requirement->requester_name,
            'required_capacity' => $operation->requirement->required_capacity,
        ];
        $this->resetValidation();
        $this->modal('operation-form')->show();
    }

    public function saveOperation(CreateOperation $createOperation, UpdateOperation $updateOperation): void
    {
        $isEditing = $this->editingOperationId !== null;
        $operation = $isEditing
            ? $updateOperation->handle(
                Operation::query()->findOrFail($this->editingOperationId),
                $this->operationForm,
                auth()->user(),
            )
            : $createOperation->handle($this->operationForm, auth()->user());

        $this->operationId = $operation->id;
        $this->editingOperationId = null;
        $this->modal('operation-form')->close();
        session()->flash(
            'status',
            $isEditing
                ? 'Operativo actualizado. La disponibilidad de sus miembros fue validada.'
                : 'Operativo creado. La asignación de grupos está pendiente.',
        );
    }

    public function removeGroupFromEdit(int $groupId, RemoveGroupFromOperation $removeGroup): void
    {
        $group = Group::query()->findOrFail($groupId);
        $operation = Operation::query()->findOrFail($this->editingOperationId);
        $removeGroup->handle($operation, $group, auth()->user());

        $this->resetValidation('group_id');
        session()->flash('status', "El grupo {$group->name} y sus miembros fueron liberados del operativo.");
    }

    public function openCancelOperation(): void
    {
        $operation = $this->selectedOperation();

        if ($operation->isCancelled()) {
            throw ValidationException::withMessages([
                'operation' => 'Este operativo ya está cancelado.',
            ]);
        }

        $this->cancellationReason = '';
        $this->resetValidation();
        $this->modal('cancel-operation')->show();
    }

    public function cancelOperation(CancelOperation $cancelOperation): void
    {
        $operation = $cancelOperation->handle(
            $this->selectedOperation(),
            $this->cancellationReason,
            auth()->user(),
        );

        $this->selectedParticipantIds = [];
        $this->modal('cancel-operation')->close();
        session()->flash(
            'status',
            "El operativo {$operation->name} fue cancelado. Sus grupos y miembros quedaron disponibles para otros operativos.",
        );
    }

    public function recordEntry(int $participantId, CheckInOperationParticipant $checkIn): void
    {
        $checkIn->handle($this->participant($participantId), auth()->user());
        session()->flash('status', 'Entrada al operativo registrada.');
    }

    public function recordExit(int $participantId, CheckOutOperationParticipant $checkOut): void
    {
        $checkOut->handle($this->participant($participantId), auth()->user());
        session()->flash('status', 'Salida del operativo registrada. El hospedaje no fue modificado.');
    }

    public function reverseEntry(int $participantId, ReverseOperationParticipantCheckIn $reverseCheckIn): void
    {
        $participant = $this->participant($participantId);
        $reverseCheckIn->handle($participant, auth()->user());
        session()->flash('status', 'El check-in de '.$participant->member->full_name.' fue revertido y la corrección quedó en el historial.');
    }

    public function markNoShow(int $participantId, MarkOperationParticipantNoShow $markNoShow): void
    {
        $markNoShow->handle($this->participant($participantId), auth()->user());
        session()->flash('status', 'Inasistencia operativa registrada sin cambiar el hospedaje.');
    }

    public function clearNoShow(int $participantId, ClearOperationParticipantNoShow $clearNoShow): void
    {
        $clearNoShow->handle($this->participant($participantId), auth()->user());
        session()->flash('status', 'Inasistencia corregida; el historial se conservó.');
    }

    public function setLodgingRequirement(bool $requiresLodging, SetOperationParticipantsLodgingRequirement $setRequirement): void
    {
        $setRequirement->handle(
            $this->selectedOperation(),
            $this->selectedParticipantIds,
            $requiresLodging,
            auth()->user(),
        );
        $this->selectedParticipantIds = [];
        session()->flash('status', $requiresLodging ? 'Hospedaje requerido para la selección.' : 'La selección ya no requiere hospedaje.');
    }

    /** @return array<string, mixed> */
    public function with(): array
    {
        $operations = Operation::query()
            ->with([
                'requirement.groupQuotas.group',
                'lodging:id,operation_id,name',
                'lodging.units' => fn (HasMany $query): HasMany => $query->withCount('assignments'),
            ])
            ->withCount('participants')
            ->latestScheduled()
            ->get();
        $operation = $this->operationId === null ? null : $operations->firstWhere('id', $this->operationId);
        $dashboard = $operation instanceof Operation
            ? $this->buildDashboard->handle($operation, $this->groupId, $this->search)
            : null;
        $editingOperation = $this->editingOperationId === null
            ? null
            : $operations->firstWhere('id', $this->editingOperationId);

        return [
            'operations' => $operations,
            'dashboard' => $dashboard,
            'editAssignedGroups' => $editingOperation?->requirement?->groupQuotas ?? collect(),
            'groups' => Group::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function selectedOperation(): Operation
    {
        $this->ensureInternalUser();

        return Operation::query()->findOrFail($this->operationId);
    }

    private function participant(int $participantId): OperationParticipant
    {
        return OperationParticipant::query()
            ->where('operation_id', $this->selectedOperation()->id)
            ->findOrFail($participantId);
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 px-4 pb-10 sm:px-6">
    <header class="flex flex-col gap-4 rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:flex-row sm:items-end sm:justify-between sm:p-7">
        <div>
            <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Control operativo</p>
            <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Asistencia a operativos</h1>
            <p class="mt-2 max-w-2xl text-sm leading-6 text-slate-300">Consulta la asistencia y el alojamiento en un solo lugar. Registrar una entrada, salida o inasistencia no modifica la habitación asignada.</p>
        </div>
        <flux:button wire:click="openCreateOperation" variant="primary" icon="plus">Nuevo operativo</flux:button>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif
    @error('operation')<flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />@enderror
    @error('group_id')<flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />@enderror
    @error('participant')<flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />@enderror
    @error('selectedParticipantIds')<flux:callout variant="danger" icon="exclamation-triangle" heading="{{ $message }}" />@enderror

    @if ($operations->isEmpty())
        <section class="rounded-3xl border border-dashed border-blue-200 bg-white p-10 text-center shadow-sm">
            <flux:icon.clipboard-document-list class="mx-auto size-12 text-[#0876ad]" />
            <h2 class="mt-4 text-xl font-bold">Todavía no hay operativos</h2>
            <p class="mt-2 text-sm text-slate-500">Crea el primero con sus fechas y el total de miembros requeridos.</p>
        </section>
    @else
        <section class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm">
            <flux:select wire:model.live="operationId" label="Operativo seleccionado">
                @foreach ($operations as $operationOption)
                    <flux:select.option :value="$operationOption->id">{{ $operationOption->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y') }} · {{ $operationOption->name }}{{ $operationOption->isCancelled() ? ' · Cancelado' : '' }}</flux:select.option>
                @endforeach
            </flux:select>
        </section>

        @if ($dashboard)
            @php($operation = $dashboard['operation'])
            @php($metrics = $dashboard['metrics'])
            <section class="rounded-3xl border border-blue-100 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:badge color="blue">{{ $operation->requirement->source->label() }}</flux:badge>
                            @if ($operation->isCancelled())
                                <flux:badge color="red">Cancelado</flux:badge>
                            @endif
                            <span class="text-xs font-semibold text-slate-500">{{ $operation->requirement->requester_name }}</span>
                        </div>
                        <h2 class="mt-2 text-xl font-bold text-[#0b1b38]">{{ $operation->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ $operation->reason }}</p>
                        <p class="mt-2 text-xs font-semibold text-slate-500">{{ $operation->location }} · {{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} — {{ $operation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</p>
                    </div>
                    @unless ($operation->isCancelled())
                        <div class="flex flex-wrap gap-2">
                            <flux:button wire:click="openEditOperation" icon="pencil-square">Editar</flux:button>
                            <flux:button :href="route('admin.operations.assignments', ['operativo' => $operation->id])" wire:navigate icon="users">Asignar grupos</flux:button>
                            <flux:button :href="route('admin.operations.lodging', $operation)" wire:navigate icon="building-office-2">Habitaciones y distribución</flux:button>
                            <flux:button wire:click="openCancelOperation" variant="danger">Cancelar operativo</flux:button>
                        </div>
                    @endunless
                </div>
            </section>

            @if ($operation->isCancelled())
                <flux:callout variant="danger" icon="x-circle" heading="Operativo cancelado: sus grupos y miembros ya no bloquean otras asignaciones.">
                    <flux:text>{{ $operation->cancellation_reason }}</flux:text>
                    <flux:text class="mt-1">El hospedaje se conserva de forma independiente y debe revisarse por separado.</flux:text>
                </flux:callout>
            @endif

            <section class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ([
                    ['label' => 'Requeridos', 'value' => $metrics['required'], 'class' => 'bg-blue-50 text-blue-800'],
                    ['label' => 'Registrados', 'value' => $metrics['registered'], 'class' => 'bg-white text-[#0b1b38]'],
                    ['label' => 'Han asistido', 'value' => $metrics['attended'], 'class' => 'bg-cyan-50 text-cyan-800'],
                    ['label' => 'En servicio', 'value' => $metrics['in_service'], 'class' => 'bg-emerald-50 text-emerald-800'],
                    ['label' => 'Retirados', 'value' => $metrics['retired'], 'class' => 'bg-slate-100 text-slate-700'],
                    ['label' => 'Inasistencias', 'value' => $metrics['no_shows'], 'class' => 'bg-red-50 text-red-700'],
                ] as $metric)
                    <article class="rounded-2xl border border-blue-100 p-4 shadow-sm {{ $metric['class'] }}">
                        <p class="text-2xl font-black">{{ $metric['value'] }}</p>
                        <p class="mt-1 text-xs font-bold uppercase tracking-wide">{{ $metric['label'] }}</p>
                    </article>
                @endforeach
            </section>

            <section class="grid gap-4 lg:grid-cols-[1.3fr_1fr]">
                <div class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="font-bold">Grupos asignados</h3>
                        <span class="text-xs text-slate-500">Faltantes {{ $metrics['missing'] }} · Excedentes {{ $metrics['excess'] }}</span>
                    </div>
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                        @foreach ($dashboard['group_indicators'] as $indicator)
                            <div class="rounded-xl bg-slate-50 p-3 text-sm">
                                <strong>{{ $indicator['group_name'] }}</strong>
                                <span class="mt-1 block text-xs text-slate-500">{{ $indicator['registered'] }} {{ $indicator['registered'] === 1 ? 'miembro asignado' : 'miembros asignados' }}</span>
                                @if ($indicator['missing'])<span class="mt-2 inline-flex rounded-full bg-amber-100 px-2 py-1 text-xs font-bold text-amber-800">Faltan {{ $indicator['missing'] }}</span>@endif
                                @if ($indicator['excess'])<span class="mt-2 inline-flex rounded-full bg-blue-100 px-2 py-1 text-xs font-bold text-blue-800">Exceden {{ $indicator['excess'] }}</span>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <h3 class="font-bold">Alojamiento del operativo</h3>
                            <p class="mt-1 text-sm text-slate-500">{{ $operation->lodging?->name ?? 'Aún no se ha configurado un alojamiento.' }}</p>
                        </div>
                        <flux:button size="sm" :href="route('admin.operations.lodging', $operation)" wire:navigate variant="primary" icon="building-office-2">{{ $operation->lodging ? 'Asignar miembros a habitaciones' : 'Configurar alojamiento' }}</flux:button>
                    </div>
                    @if ($operation->lodging)
                        <p class="mt-3 text-xs leading-5 text-slate-500">Configurar un alojamiento no asigna habitaciones automáticamente. Cada miembro debe indicar si necesita alojamiento.</p>
                        <div class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                            <div class="rounded-xl bg-slate-100 p-3"><strong class="block text-xl text-slate-700">{{ $metrics['lodging_not_required'] }}</strong><span class="text-slate-600">Sin alojamiento requerido</span></div>
                            <div class="rounded-xl bg-amber-50 p-3"><strong class="block text-xl text-amber-800">{{ $metrics['lodging_unassigned'] }}</strong><span class="text-amber-800">Requieren habitación</span></div>
                            <div class="rounded-xl bg-blue-50 p-3"><strong class="block text-xl text-blue-800">{{ $metrics['lodging_assigned'] }}</strong><span class="text-blue-800">Con habitación asignada</span></div>
                        </div>

                        <div class="mt-3 grid gap-2">
                            @forelse ($operation->lodging->units as $unit)
                                <div wire:key="operation-summary-lodging-unit-{{ $unit->id }}" class="flex flex-col gap-1 rounded-xl border border-slate-200 bg-slate-50 p-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                                    <span>
                                        <strong class="text-[#0b1b38]">{{ $unit->name }}</strong>
                                        <span class="ml-1 text-slate-500">{{ $unit->type->label() }}</span>
                                    </span>
                                    <span class="font-semibold text-[#0876ad]">{{ $unit->assignments_count }} de {{ $unit->capacity }} plazas asignadas</span>
                                </div>
                            @empty
                                <p class="rounded-xl border border-dashed border-slate-200 p-3 text-sm text-slate-500">El alojamiento está creado, pero todavía no tiene habitaciones o villas configuradas.</p>
                            @endforelse
                        </div>
                    @endif
                </div>
            </section>

            <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
                <div class="mb-4">
                    <h3 class="font-bold text-[#0b1b38]">Control de asistencia</h3>
                    <p class="mt-1 text-sm text-slate-500">Busca un miembro para registrar su entrada, salida o inasistencia. Usa las casillas para actualizar quién necesita alojamiento.</p>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_15rem_auto_auto]">
                    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Buscar por nombre o cédula" />
                    <flux:select wire:model.live="groupId">
                        <flux:select.option value="">Todos los grupos</flux:select.option>
                        @foreach ($groups as $group)<flux:select.option :value="$group->id">{{ $group->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:button :href="route('admin.operations.attendance', $operation)" wire:navigate variant="primary" icon="check-circle">Abrir check-in</flux:button>
                    @unless ($operation->isCancelled())
                        <flux:button :href="route('admin.operations.assignments', ['operativo' => $operation->id])" wire:navigate icon="users">Asignar grupos</flux:button>
                    @endunless
                </div>

                @unless ($operation->isCancelled())
                    <div class="mt-4 flex flex-wrap items-center gap-2 rounded-2xl bg-blue-50 p-3">
                        <div class="mr-auto">
                            <strong class="block text-sm">{{ count($selectedParticipantIds) }} {{ count($selectedParticipantIds) === 1 ? 'miembro seleccionado' : 'miembros seleccionados' }}</strong>
                            <span class="text-xs text-slate-600">Marca las casillas de las personas que deseas actualizar.</span>
                        </div>
                        <flux:button size="sm" wire:click="setLodgingRequirement(true)" :disabled="$selectedParticipantIds === []">Marcar: requiere habitación</flux:button>
                        <flux:button size="sm" wire:click="setLodgingRequirement(false)" variant="ghost" :disabled="$selectedParticipantIds === []">Marcar: no requiere alojamiento</flux:button>
                    </div>
                @endunless

                <div class="mt-4 grid gap-3">
                    @forelse ($dashboard['participants'] as $participant)
                        @php($attendanceState = $participant->no_show_at ? 'Inasistencia' : ($participant->openAttendance ? 'En servicio' : ($participant->attendances_count ? 'Check-out registrado' : 'Pendiente')))
                        <article wire:key="operation-participant-{{ $participant->id }}" class="rounded-2xl border border-slate-200 p-4 transition hover:border-blue-200">
                            <div class="flex items-start gap-3">
                                @unless ($operation->isCancelled())
                                    <input type="checkbox" wire:model.change.live="selectedParticipantIds" value="{{ $participant->id }}" aria-label="Seleccionar a {{ $participant->member->full_name }}" class="mt-1 size-4 rounded border-slate-300 text-[#0876ad] focus:ring-[#0876ad]">
                                @endunless
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                        <div>
                                            <h4 class="font-bold text-[#0b1b38]">{{ $participant->member->militaryRank->name }} {{ $participant->member->full_name }}</h4>
                                            <p class="mt-1 text-xs text-slate-500">{{ $participant->member->identification_number }} · Grupo registrado: {{ $participant->group->name }}</p>
                                        </div>
                                        <div class="flex flex-wrap gap-2">
                                            <flux:badge :color="$participant->no_show_at ? 'red' : ($participant->openAttendance ? 'green' : ($participant->attendances_count ? 'zinc' : 'amber'))">{{ $attendanceState }}</flux:badge>
                                            @if (! $participant->requires_lodging)
                                                <flux:badge color="zinc">Sin alojamiento requerido</flux:badge>
                                            @elseif (! $participant->lodgingAssignment)
                                                <flux:badge color="amber">Requiere habitación</flux:badge>
                                            @else
                                                <flux:badge color="blue">Habitación: {{ $participant->lodgingAssignment->unit->name }}</flux:badge>
                                            @endif
                                        </div>
                                    </div>

                                    @unless ($operation->isCancelled())
                                        <div class="mt-4 flex flex-wrap gap-2">
                                            @if ($participant->no_show_at)
                                                <flux:button size="sm" wire:click="clearNoShow({{ $participant->id }})" wire:confirm="¿Confirmas que deseas corregir la inasistencia de {{ $participant->member->full_name }}? El evento anterior seguirá en el historial." variant="primary">Corregir inasistencia</flux:button>
                                            @elseif ($participant->openAttendance)
                                                <flux:button size="sm" disabled icon="arrow-right-end-on-rectangle">Check-in registrado</flux:button>
                                                <flux:button size="sm" wire:click="recordExit({{ $participant->id }})" wire:confirm="¿Confirmas el check-out de {{ $participant->member->full_name }}?" variant="primary" color="green" icon="arrow-right-start-on-rectangle">Confirmar check-out</flux:button>
                                                <flux:button size="sm" wire:click="reverseEntry({{ $participant->id }})" wire:confirm="¿Revertir el check-in de {{ $participant->member->full_name }}? Úsalo solamente si la entrada fue registrada por error. La corrección quedará en el historial." variant="danger">Revertir check-in por error</flux:button>
                                            @else
                                                <flux:button size="sm" wire:click="recordEntry({{ $participant->id }})" wire:confirm="¿Confirmas el check-in de {{ $participant->member->full_name }}?" variant="primary" icon="arrow-right-end-on-rectangle">Confirmar check-in</flux:button>
                                                <flux:button size="sm" disabled icon="arrow-right-start-on-rectangle">Confirmar check-out</flux:button>
                                                @if (! $participant->attendances_count)
                                                    <flux:button size="sm" wire:click="markNoShow({{ $participant->id }})" wire:confirm="¿Confirmas la inasistencia de {{ $participant->member->full_name }}?" variant="danger">Registrar inasistencia</flux:button>
                                                @endif
                                            @endif
                                        </div>
                                    @endunless

                                    @if ($participant->attendances_count || $participant->attendanceEvents->isNotEmpty())
                                        <details class="mt-4 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                                            <summary class="cursor-pointer font-bold text-slate-700">Historial de asistencia ({{ $participant->attendances_count }} períodos)</summary>
                                            <div class="mt-2 grid gap-1">
                                                @foreach ($participant->attendances as $attendance)
                                                    <p>Entrada {{ $attendance->checked_in_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} · {{ $attendance->checked_out_at ? 'Salida '.$attendance->checked_out_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') : 'En servicio' }}</p>
                                                @endforeach
                                                @foreach ($participant->attendanceEvents as $event)
                                                    <p>{{ $event->type->label() }} · {{ $event->occurred_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} · {{ $event->recordedBy->name }}</p>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="rounded-2xl border border-dashed border-slate-200 p-8 text-center text-sm text-slate-500">No hay participantes que coincidan con los filtros.</div>
                    @endforelse
                </div>
            </section>
        @endif
    @endif

    <flux:modal name="operation-form" class="md:w-[44rem]">
        <form wire:submit="saveOperation" class="grid gap-5">
            <div>
                <p class="text-xs font-bold tracking-wide text-[#0876ad] uppercase">{{ $editingOperationId ? 'Editar operativo' : 'Nuevo operativo' }}</p>
                <flux:heading size="lg" class="mt-1">Requerimiento de personal</flux:heading>
            </div>
            <flux:input wire:model="operationForm.name" label="Nombre" required />
            <flux:textarea wire:model="operationForm.reason" label="Motivo" required />
            <flux:input wire:model="operationForm.location" label="Lugar del operativo" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="datetime-local" wire:model="operationForm.planned_start_at" label="Inicio previsto" required />
                <flux:input type="datetime-local" wire:model="operationForm.planned_end_at" label="Fin previsto" required />
                <flux:select wire:model="operationForm.source" label="Origen" required>
                    @foreach (OperationRequirementSource::cases() as $source)<flux:select.option :value="$source->value">{{ $source->label() }}</flux:select.option>@endforeach
                </flux:select>
                <flux:input wire:model="operationForm.requester_name" label="Institución o dependencia solicitante" required />
            </div>
            <flux:input type="number" min="1" max="500" wire:model="operationForm.required_capacity" label="Total de miembros requeridos" description="Los grupos se asignan después y su suma debe completar este total." required />
            @if ($editingOperationId && $editAssignedGroups->isNotEmpty())
                <section class="rounded-2xl border border-blue-100 bg-blue-50/60 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <h3 class="font-bold text-[#0b1b38]">Grupos asignados</h3>
                            <p class="mt-1 text-sm text-slate-600">Retira un grupo completo para liberar a todos sus miembros antes de cambiar el total.</p>
                        </div>
                        <flux:badge color="blue">{{ $editAssignedGroups->count() }}</flux:badge>
                    </div>
                    <div class="mt-3 grid gap-2">
                        @foreach ($editAssignedGroups as $assignedGroup)
                            <div class="flex items-center justify-between gap-3 rounded-xl border border-blue-100 bg-white p-3" wire:key="edit-assigned-group-{{ $assignedGroup->group_id }}">
                                <div>
                                    <strong class="text-sm text-[#0b1b38]">{{ $assignedGroup->group->name }}</strong>
                                    <p class="text-xs text-slate-500">{{ $assignedGroup->required_capacity }} {{ $assignedGroup->required_capacity === 1 ? 'miembro' : 'miembros' }}</p>
                                </div>
                                <flux:button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    icon="trash"
                                    wire:click="removeGroupFromEdit({{ $assignedGroup->group_id }})"
                                    wire:confirm="¿Desasignar este grupo y liberar a todos sus miembros?"
                                >Desasignar</flux:button>
                            </div>
                        @endforeach
                    </div>
                    @error('group_id')<p class="mt-3 text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
                </section>
            @endif
            @foreach (['name', 'reason', 'location', 'planned_start_at', 'planned_end_at', 'source', 'requester_name', 'required_capacity'] as $field)@error($field)<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror @endforeach
            @error('operation')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
            <div class="flex justify-end gap-2"><flux:modal.close><flux:button type="button" variant="ghost">Cerrar</flux:button></flux:modal.close><flux:button type="submit" variant="primary">{{ $editingOperationId ? 'Guardar cambios' : 'Crear operativo' }}</flux:button></div>
        </form>
    </flux:modal>

    <flux:modal name="cancel-operation" class="md:w-[34rem]">
        <form wire:submit="cancelOperation" class="grid gap-5">
            <div>
                <p class="text-xs font-bold tracking-wide text-red-600 uppercase">Cancelar operativo</p>
                <flux:heading size="lg" class="mt-1">Liberar grupos y miembros</flux:heading>
                <flux:text class="mt-2">La cancelación libera inmediatamente la disponibilidad de todos los grupos asignados. Sus nombres se conservan como historial.</flux:text>
            </div>
            <flux:callout variant="warning" icon="information-circle" heading="El hospedaje no se cancela automáticamente; revisa las estancias vinculadas por separado." />
            <flux:textarea wire:model="cancellationReason" label="Motivo de cancelación" description="Indica por qué se cancela el operativo (mínimo 10 caracteres)." required />
            @error('cancellation_reason')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button type="button" variant="ghost">Volver</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger">Confirmar cancelación</flux:button>
            </div>
        </form>
    </flux:modal>

</div>
