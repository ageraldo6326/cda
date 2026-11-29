<?php

use App\Actions\BuildOperationControlDashboard;
use App\Actions\CheckInOperationParticipant;
use App\Actions\CheckOutOperationParticipant;
use App\Actions\ClearOperationParticipantNoShow;
use App\Actions\MarkOperationParticipantNoShow;
use App\Actions\ReverseOperationParticipantCheckIn;
use App\Models\Operation;
use App\Models\OperationParticipant;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    public Operation $operation;

    #[Url(as: 'grupo')]
    public ?int $groupId = null;

    #[Url(as: 'buscar')]
    public string $search = '';

    #[Url(as: 'estado')]
    public string $status = 'all';

    public function mount(Operation $operation): void
    {
        $this->ensureInternalUser();
        $this->operation = $operation;
    }

    public function recordEntry(int $participantId, CheckInOperationParticipant $checkIn): void
    {
        $participant = $this->participant($participantId);
        $checkIn->handle($participant, auth()->user());
        session()->flash('status', 'Check-in confirmado para '.$participant->member->full_name.'.');
    }

    public function recordExit(int $participantId, CheckOutOperationParticipant $checkOut): void
    {
        $participant = $this->participant($participantId);
        $checkOut->handle($participant, auth()->user());
        session()->flash('status', 'Check-out confirmado para '.$participant->member->full_name.'.');
    }

    public function reverseEntry(int $participantId, ReverseOperationParticipantCheckIn $reverseCheckIn): void
    {
        $participant = $this->participant($participantId);
        $reverseCheckIn->handle($participant, auth()->user());
        session()->flash('status', 'El check-in de '.$participant->member->full_name.' fue revertido y la corrección quedó en el historial.');
    }

    public function markNoShow(int $participantId, MarkOperationParticipantNoShow $markNoShow): void
    {
        $participant = $this->participant($participantId);
        $markNoShow->handle($participant, auth()->user());
        session()->flash('status', 'Inasistencia registrada para '.$participant->member->full_name.'.');
    }

    public function clearNoShow(int $participantId, ClearOperationParticipantNoShow $clearNoShow): void
    {
        $participant = $this->participant($participantId);
        $clearNoShow->handle($participant, auth()->user());
        session()->flash('status', 'La inasistencia fue corregida y el historial se conservó.');
    }

    public function clearFilters(): void
    {
        $this->groupId = null;
        $this->search = '';
        $this->status = 'all';
    }

    /** @return array<string, mixed> */
    public function with(BuildOperationControlDashboard $buildDashboard): array
    {
        $dashboard = $buildDashboard->handle($this->operation, $this->groupId, $this->search);
        $dashboard['participants'] = $this->filterByStatus($dashboard['participants']);

        return [
            'dashboard' => $dashboard,
            'groups' => $this->operation->requirement
                ->groupQuotas
                ->pluck('group')
                ->filter()
                ->unique('id')
                ->sortBy('name')
                ->values(),
        ];
    }

    /**
     * @param  Collection<int, OperationParticipant>  $participants
     * @return Collection<int, OperationParticipant>
     */
    private function filterByStatus(Collection $participants): Collection
    {
        return match ($this->status) {
            'pending' => $participants->filter(fn (OperationParticipant $participant): bool => $participant->attendances_count === 0 && $participant->no_show_at === null)->values(),
            'in_service' => $participants->filter(fn (OperationParticipant $participant): bool => $participant->openAttendance !== null)->values(),
            'retired' => $participants->filter(fn (OperationParticipant $participant): bool => $participant->attendances_count > 0 && $participant->openAttendance === null)->values(),
            'no_show' => $participants->whereNotNull('no_show_at')->values(),
            default => $participants,
        };
    }

    private function participant(int $participantId): OperationParticipant
    {
        return OperationParticipant::query()
            ->with('member:id,full_name')
            ->where('operation_id', $this->operation->id)
            ->findOrFail($participantId);
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl touch-pan-y flex-col gap-5 sm:gap-6">
    <header class="overflow-hidden rounded-3xl bg-[#0b1b38] p-5 text-white shadow-sm sm:p-7">
        <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Control de asistencia</p>
                <h1 class="mt-2 text-2xl font-bold sm:text-3xl">{{ $operation->name }}</h1>
                <p class="mt-2 text-sm text-blue-100">{{ $operation->location }} · {{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} — {{ $operation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</p>
            </div>
            <div class="grid w-full grid-cols-1 gap-2 sm:flex sm:w-auto sm:flex-wrap">
                <flux:button :href="route('admin.operations.attendance.index')" wire:navigate variant="ghost" icon="arrow-left" class="min-h-11 w-full justify-center !text-white sm:w-auto">Todos los operativos</flux:button>
                @unless ($operation->isCancelled())
                    <flux:button :href="route('admin.operations.assignments', ['operativo' => $operation->id])" wire:navigate icon="users" class="min-h-11 w-full justify-center sm:w-auto">Asignar grupos</flux:button>
                @endunless
            </div>
        </div>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif
    @error('participant')<flux:callout variant="danger" icon="exclamation-triangle" heading="No se pudo actualizar la asistencia.">{{ $message }}</flux:callout>@enderror

    @if ($operation->isCancelled())
        <flux:callout variant="danger" icon="x-circle" heading="Este operativo está cancelado.">La asistencia permanece en modo de consulta y no admite nuevos registros.</flux:callout>
    @endif

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['label' => 'Asignados', 'value' => $dashboard['metrics']['registered'], 'class' => 'bg-blue-50 text-blue-900'],
            ['label' => 'Pendientes', 'value' => $dashboard['metrics']['pending_first_arrival'], 'class' => 'bg-amber-50 text-amber-900'],
            ['label' => 'En servicio', 'value' => $dashboard['metrics']['in_service'], 'class' => 'bg-emerald-50 text-emerald-900'],
            ['label' => 'Retirados', 'value' => $dashboard['metrics']['retired'], 'class' => 'bg-slate-100 text-slate-800'],
        ] as $metric)
            <article class="rounded-2xl border border-blue-100 p-4 shadow-sm {{ $metric['class'] }}">
                <p class="text-2xl font-black">{{ $metric['value'] }}</p>
                <p class="text-sm font-semibold">{{ $metric['label'] }}</p>
            </article>
        @endforeach
    </section>

    <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
        <div class="mb-4 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <h2 class="font-bold text-[#0b1b38]">Buscar miembro</h2>
                <p class="text-xs text-slate-500">Usa nombre, cédula, grupo o estado de asistencia.</p>
            </div>
            <p class="text-xs font-semibold text-slate-500">{{ $dashboard['participants']->count() }} resultados</p>
        </div>
        <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_minmax(12rem,0.7fr)_minmax(12rem,0.7fr)_auto] md:items-end">
            <flux:input wire:model.live.debounce.300ms="search" label="Nombre o cédula" icon="magnifying-glass" placeholder="Ej. 001-0000000-1" inputmode="search" autocomplete="off" clearable />
            <flux:select wire:model.live="groupId" label="Grupo asignado">
                <flux:select.option value="">Todos los grupos</flux:select.option>
                @foreach ($groups as $group)
                    <flux:select.option :value="$group->id">{{ $group->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:select wire:model.live="status" label="Estado de asistencia">
                <flux:select.option value="all">Todos los estados</flux:select.option>
                <flux:select.option value="pending">Pendiente de llegada</flux:select.option>
                <flux:select.option value="in_service">En servicio</flux:select.option>
                <flux:select.option value="retired">Check-out registrado</flux:select.option>
                <flux:select.option value="no_show">Inasistencia</flux:select.option>
            </flux:select>
            <flux:button type="button" wire:click="clearFilters" variant="ghost" class="min-h-11 w-full justify-center md:w-auto">Limpiar</flux:button>
        </div>

        <div class="mt-5 grid gap-3">
            @forelse ($dashboard['participants'] as $participant)
                @php($attendanceState = $participant->no_show_at ? 'Inasistencia' : ($participant->openAttendance ? 'En servicio' : ($participant->attendances_count ? 'Check-out registrado' : 'Pendiente')))
                <article wire:key="attendance-participant-{{ $participant->id }}" class="rounded-2xl border border-slate-200 p-4">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0">
                            <h2 class="font-bold text-[#0b1b38]">{{ $participant->member->militaryRank->name }} {{ $participant->member->full_name }}</h2>
                            <p class="mt-1 text-sm text-slate-500">Cédula: {{ $participant->member->identification_number }}</p>
                            <p class="text-sm text-slate-500">Grupo asignado: {{ $participant->group->name }}</p>
                        </div>
                        <flux:badge :color="$participant->no_show_at ? 'red' : ($participant->openAttendance ? 'green' : ($participant->attendances_count ? 'zinc' : 'amber'))">{{ $attendanceState }}</flux:badge>
                    </div>

                    @unless ($operation->isCancelled())
                        <div class="mt-4 grid grid-cols-1 gap-2 sm:flex sm:flex-wrap">
                            @if ($participant->no_show_at)
                                <flux:button wire:click="clearNoShow({{ $participant->id }})" wire:confirm="¿Confirmas que deseas corregir la inasistencia de {{ $participant->member->full_name }}? El evento anterior seguirá en el historial." variant="primary" class="min-h-12 w-full justify-center sm:w-auto">Corregir inasistencia</flux:button>
                            @elseif ($participant->openAttendance)
                                <flux:button disabled icon="arrow-right-end-on-rectangle" class="min-h-12 w-full justify-center sm:w-auto">Check-in registrado</flux:button>
                                <flux:button wire:click="recordExit({{ $participant->id }})" wire:confirm="¿Confirmas el check-out de {{ $participant->member->full_name }}?" variant="primary" color="green" icon="arrow-right-start-on-rectangle" class="min-h-12 w-full justify-center sm:w-auto">Confirmar check-out</flux:button>
                                <flux:button wire:click="reverseEntry({{ $participant->id }})" wire:confirm="¿Revertir el check-in de {{ $participant->member->full_name }}? Úsalo solamente si la entrada fue registrada por error. La corrección quedará en el historial." variant="danger" class="min-h-12 w-full justify-center sm:w-auto">Revertir check-in por error</flux:button>
                            @else
                                <flux:button wire:click="recordEntry({{ $participant->id }})" wire:confirm="¿Confirmas el check-in de {{ $participant->member->full_name }}?" variant="primary" icon="arrow-right-end-on-rectangle" class="min-h-12 w-full justify-center sm:w-auto">Confirmar check-in</flux:button>
                                <flux:button disabled icon="arrow-right-start-on-rectangle" class="min-h-12 w-full justify-center sm:w-auto">Confirmar check-out</flux:button>
                                @if (! $participant->attendances_count)
                                    <flux:button wire:click="markNoShow({{ $participant->id }})" wire:confirm="¿Confirmas la inasistencia de {{ $participant->member->full_name }}?" variant="danger" class="min-h-12 w-full justify-center sm:w-auto">Registrar inasistencia</flux:button>
                                @endif
                            @endif
                        </div>
                    @endunless

                    @if ($participant->attendances_count || $participant->attendanceEvents->isNotEmpty())
                        <details class="mt-4 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">
                            <summary class="cursor-pointer font-bold text-slate-700">Ver historial</summary>
                            <div class="mt-2 grid gap-1">
                                @foreach ($participant->attendances as $attendance)
                                    <p>Check-in: {{ $attendance->checked_in_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} · {{ $attendance->checked_out_at ? 'Check-out: '.$attendance->checked_out_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') : 'Aún en servicio' }}</p>
                                @endforeach
                                @foreach ($participant->attendanceEvents as $event)
                                    <p>{{ $event->type->label() }} · {{ $event->occurred_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} · {{ $event->recordedBy->name }}</p>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </article>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">No hay miembros que coincidan con los filtros.</div>
            @endforelse
        </div>
    </section>
</div>
