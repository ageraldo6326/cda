<?php

use App\Actions\BuildOperationMonitoringDashboard;
use App\Models\Operation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] class extends Component
{
    #[Url(as: 'operativo', history: true)]
    public ?int $operationId = null;

    public function mount(): void
    {
        $this->operationId ??= Operation::query()
            ->latestScheduled()
            ->value('id');
    }

    /** @return array<string, mixed> */
    public function with(BuildOperationMonitoringDashboard $buildDashboard): array
    {
        $operations = Operation::query()
            ->select(['id', 'name', 'planned_start_at', 'planned_end_at', 'cancelled_at'])
            ->latestScheduled()
            ->get();
        $operation = $this->operationId === null
            ? null
            : Operation::query()->find($this->operationId);

        return [
            'operations' => $operations,
            'monitoring' => $operation instanceof Operation ? $buildDashboard->handle($operation) : null,
        ];
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 px-4 pb-10 sm:px-6">
    <header class="rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:p-7">
        <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Monitoreo operativo</p>
        <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Dashboard operativo</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-300">Selecciona un operativo y consulta lo solicitado, la asistencia por grupo y las personas que todavía no han realizado check-in.</p>
    </header>

    <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
            <flux:select wire:model.live="operationId" label="Operativo a monitorear" description="El dashboard se actualiza al cambiar la selección.">
                @forelse ($operations as $operationOption)
                    <flux:select.option wire:key="dashboard-operation-{{ $operationOption->id }}" :value="$operationOption->id">
                        {{ $operationOption->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} · {{ $operationOption->name }}{{ $operationOption->isCancelled() ? ' · Cancelado' : '' }}
                    </flux:select.option>
                @empty
                    <flux:select.option value="" disabled>No hay operativos registrados</flux:select.option>
                @endforelse
            </flux:select>

            <div wire:loading.flex wire:target="operationId" class="min-h-11 items-center gap-2 rounded-xl bg-blue-50 px-4 text-sm font-semibold text-blue-800">
                <flux:icon.arrow-path class="size-4 animate-spin" />
                Actualizando dashboard
            </div>
        </div>
    </section>

    @if ($monitoring)
        @php($operation = $monitoring['operation'])
        @php($metrics = $monitoring['metrics'])

        <section aria-labelledby="operation-summary-heading" class="overflow-hidden rounded-3xl border border-blue-100 bg-white shadow-sm">
            <div class="border-b border-blue-100 bg-slate-50/80 p-5 sm:p-6">
                <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-bold text-blue-800">Vista 1</span>
                            <flux:badge :color="$monitoring['status']['color']" variant="solid">{{ $monitoring['status']['label'] }}</flux:badge>
                            <flux:badge color="blue">{{ $operation->requirement->source->label() }}</flux:badge>
                        </div>
                        <h2 id="operation-summary-heading" class="mt-3 text-xl font-bold text-[#0b1b38]">Detalles y resumen del operativo</h2>
                        <p class="mt-1 text-lg font-semibold text-[#0876ad]">{{ $operation->name }}</p>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row">
                        <flux:button :href="route('admin.operations.index', ['operativo' => $operation->id])" wire:navigate icon="clipboard-document-list">Ver operativo</flux:button>
                        <flux:button :href="route('admin.operations.attendance', $operation)" wire:navigate variant="primary" icon="check-circle">Abrir check-in / check-out</flux:button>
                    </div>
                </div>

                <dl class="mt-5 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Motivo</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->reason }}</dd>
                    </div>
                    <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Lugar</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->location }}</dd>
                    </div>
                    <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Solicitante</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->requirement->requester_name }}</dd>
                    </div>
                    <div class="rounded-xl bg-white p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Período</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} — {{ $operation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</dd>
                    </div>
                </dl>
            </div>

            <div class="p-5 sm:p-6">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                    <div class="rounded-2xl bg-blue-50 p-4">
                        <span class="text-xs font-bold text-blue-700 uppercase">Solicitados</span>
                        <strong class="mt-2 block text-3xl text-blue-950">{{ $metrics['required'] }}</strong>
                    </div>
                    <div class="rounded-2xl bg-indigo-50 p-4">
                        <span class="text-xs font-bold text-indigo-700 uppercase">Grupos</span>
                        <strong class="mt-2 block text-3xl text-indigo-950">{{ $metrics['groups'] }}</strong>
                    </div>
                    <div class="rounded-2xl bg-slate-100 p-4">
                        <span class="text-xs font-bold text-slate-600 uppercase">Asignados</span>
                        <strong class="mt-2 block text-3xl text-slate-900">{{ $metrics['registered'] }}</strong>
                    </div>
                    <div class="rounded-2xl bg-emerald-50 p-4">
                        <span class="text-xs font-bold text-emerald-700 uppercase">Hicieron check-in</span>
                        <strong class="mt-2 block text-3xl text-emerald-900">{{ $metrics['attended'] }}</strong>
                    </div>
                    <div class="rounded-2xl bg-amber-50 p-4">
                        <span class="text-xs font-bold text-amber-700 uppercase">Sin check-in</span>
                        <strong class="mt-2 block text-3xl text-amber-900">{{ $metrics['pending_check_in'] }}</strong>
                    </div>
                    <div class="rounded-2xl {{ $metrics['missing_attendance'] > 0 ? 'bg-red-50' : ($metrics['excess_attendance'] > 0 ? 'bg-violet-50' : 'bg-emerald-50') }} p-4">
                        <span class="text-xs font-bold {{ $metrics['missing_attendance'] > 0 ? 'text-red-700' : ($metrics['excess_attendance'] > 0 ? 'text-violet-700' : 'text-emerald-700') }} uppercase">Diferencia</span>
                        <strong class="mt-2 block text-3xl {{ $metrics['missing_attendance'] > 0 ? 'text-red-900' : ($metrics['excess_attendance'] > 0 ? 'text-violet-900' : 'text-emerald-900') }}">
                            {{ $metrics['missing_attendance'] > 0 ? '-'.$metrics['missing_attendance'] : ($metrics['excess_attendance'] > 0 ? '+'.$metrics['excess_attendance'] : '0') }}
                        </strong>
                    </div>
                </div>

                <div class="mt-5 rounded-2xl border border-slate-200 p-4">
                    <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h3 class="font-bold text-[#0b1b38]">Cumplimiento de asistencia</h3>
                            <p class="text-sm text-slate-500">{{ $metrics['attended'] }} de {{ $metrics['required'] }} miembros solicitados han realizado check-in.</p>
                        </div>
                        <strong class="text-2xl text-emerald-700">{{ $metrics['attendance_percentage'] }}%</strong>
                    </div>
                    <flux:progress class="mt-3" :value="$metrics['attendance_percentage']" color="green" />

                    @if ($metrics['missing_attendance'] > 0)
                        <p class="mt-3 text-sm font-semibold text-red-700">Faltan {{ $metrics['missing_attendance'] }} {{ $metrics['missing_attendance'] === 1 ? 'asistencia' : 'asistencias' }} para alcanzar lo solicitado.</p>
                    @elseif ($metrics['excess_attendance'] > 0)
                        <p class="mt-3 text-sm font-semibold text-violet-700">Hay {{ $metrics['excess_attendance'] }} {{ $metrics['excess_attendance'] === 1 ? 'asistencia adicional' : 'asistencias adicionales' }} sobre lo solicitado.</p>
                    @else
                        <p class="mt-3 text-sm font-semibold text-emerald-700">La cantidad de asistentes coincide con lo solicitado.</p>
                    @endif
                </div>
            </div>
        </section>

        <section aria-labelledby="group-monitoring-heading" class="rounded-3xl border border-blue-100 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-xs font-bold text-indigo-800">Vista 2</span>
                    <h2 id="group-monitoring-heading" class="mt-3 text-xl font-bold text-[#0b1b38]">Asistencia por grupos</h2>
                    <p class="mt-1 text-sm text-slate-500">Compara lo solicitado con los check-in registrados y revisa quiénes siguen pendientes.</p>
                </div>
                @if ($metrics['no_shows'] > 0)
                    <flux:badge color="red" variant="solid">{{ $metrics['no_shows'] }} {{ $metrics['no_shows'] === 1 ? 'inasistencia' : 'inasistencias' }}</flux:badge>
                @endif
            </div>

            <div class="mt-5 grid gap-4">
                @forelse ($monitoring['groups'] as $group)
                    <article wire:key="dashboard-group-{{ $group['group_id'] }}" class="overflow-hidden rounded-2xl border border-slate-200">
                        <div class="flex flex-col gap-3 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 class="text-lg font-bold text-[#0b1b38]">{{ $group['group_name'] }}</h3>
                                <p class="text-sm text-slate-500">{{ $group['attended'] }} de {{ $group['required'] }} solicitados hicieron check-in.</p>
                            </div>

                            @if ($group['missing_attendance'] > 0)
                                <flux:badge color="red" variant="solid">Faltan {{ $group['missing_attendance'] }}</flux:badge>
                            @elseif ($group['excess_attendance'] > 0)
                                <flux:badge color="violet" variant="solid">Exceden {{ $group['excess_attendance'] }}</flux:badge>
                            @else
                                <flux:badge color="green" variant="solid">Sin diferencia</flux:badge>
                            @endif
                        </div>

                        <div class="p-4">
                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                <div class="rounded-xl bg-blue-50 p-3"><span class="text-xs font-bold text-blue-700 uppercase">Solicitados</span><strong class="mt-1 block text-2xl text-blue-950">{{ $group['required'] }}</strong></div>
                                <div class="rounded-xl bg-slate-100 p-3"><span class="text-xs font-bold text-slate-600 uppercase">Asignados</span><strong class="mt-1 block text-2xl text-slate-900">{{ $group['registered'] }}</strong></div>
                                <div class="rounded-xl bg-emerald-50 p-3"><span class="text-xs font-bold text-emerald-700 uppercase">Check-in</span><strong class="mt-1 block text-2xl text-emerald-900">{{ $group['attended'] }}</strong></div>
                                <div class="rounded-xl bg-amber-50 p-3"><span class="text-xs font-bold text-amber-700 uppercase">Sin check-in</span><strong class="mt-1 block text-2xl text-amber-900">{{ $group['pending_check_in'] }}</strong></div>
                            </div>

                            <div class="mt-4 flex items-center gap-3">
                                <flux:progress class="flex-1" :value="$group['attendance_percentage']" color="green" />
                                <span class="min-w-12 text-right text-sm font-bold text-emerald-700">{{ $group['attendance_percentage'] }}%</span>
                            </div>

                            <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50/50 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h4 class="font-bold text-amber-950">Miembros sin check-in</h4>
                                    <flux:badge color="amber">{{ $group['pending_check_in'] }}</flux:badge>
                                </div>

                                <div class="mt-3 grid gap-2">
                                    @forelse ($group['members_without_check_in'] as $participant)
                                        <div wire:key="dashboard-pending-participant-{{ $participant->id }}" class="flex flex-col gap-2 rounded-xl bg-white p-3 ring-1 ring-amber-100 sm:flex-row sm:items-center sm:justify-between">
                                            <div>
                                                <p class="font-bold text-[#0b1b38]">{{ $participant->member->militaryRank->name }} {{ $participant->member->full_name }}</p>
                                                <p class="text-xs text-slate-500">Cédula: {{ $participant->member->identification_number }}</p>
                                            </div>
                                            <flux:badge :color="$participant->no_show_at ? 'red' : 'amber'" variant="solid">
                                                {{ $participant->no_show_at ? 'Inasistencia registrada' : 'Pendiente de check-in' }}
                                            </flux:badge>
                                        </div>
                                    @empty
                                        <p class="rounded-xl bg-emerald-50 p-3 text-sm font-semibold text-emerald-700">Todos los miembros asignados de este grupo realizaron check-in.</p>
                                    @endforelse
                                </div>

                                @if ($group['registered'] < $group['required'])
                                    <p class="mt-3 text-sm font-semibold text-red-700">Además, faltan {{ $group['required'] - $group['registered'] }} {{ ($group['required'] - $group['registered']) === 1 ? 'miembro por asignar' : 'miembros por asignar' }} para completar lo solicitado al grupo.</p>
                                @endif
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="rounded-2xl border border-dashed border-blue-200 bg-blue-50/40 p-8 text-center">
                        <h3 class="font-bold text-[#0b1b38]">Este operativo todavía no tiene grupos asignados</h3>
                        <p class="mt-1 text-sm text-slate-500">Asigna grupos y miembros para comenzar a monitorear su asistencia.</p>
                        <flux:button class="mt-4" :href="route('admin.operations.assignments', ['operativo' => $operation->id])" wire:navigate variant="primary" icon="users">Asignar grupos</flux:button>
                    </div>
                @endforelse
            </div>
        </section>
    @else
        <section class="rounded-3xl border border-dashed border-blue-200 bg-white p-10 text-center">
            <h2 class="text-lg font-bold text-[#0b1b38]">No hay un operativo para monitorear</h2>
            <p class="mt-1 text-sm text-slate-500">Crea un operativo o selecciona uno válido para visualizar su dashboard.</p>
            <flux:button class="mt-4" :href="route('admin.operations.index')" wire:navigate variant="primary" icon="plus">Ir a operativos</flux:button>
        </section>
    @endif
</div>
