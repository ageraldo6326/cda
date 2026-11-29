<?php

use App\Actions\BuildOperationReport;
use App\Models\Operation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('components.layouts.app')] #[Title('Reporte operativo')] class extends Component
{
    #[Url(as: 'operativo', history: true)]
    public ?int $operationId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()->is_active, 403);

        $this->operationId ??= Operation::query()->latestScheduled()->value('id');
    }

    /** @return array<string, mixed> */
    public function with(BuildOperationReport $buildReport): array
    {
        $operations = Operation::query()
            ->select(['id', 'name', 'location', 'planned_start_at', 'planned_end_at', 'cancelled_at'])
            ->latestScheduled()
            ->get();
        $operation = $this->operationId === null
            ? null
            : Operation::query()->find($this->operationId);

        return [
            'operations' => $operations,
            'report' => $operation instanceof Operation ? $buildReport->handle($operation) : null,
            'generatedAt' => now((string) config('hospitality.operational_timezone')),
        ];
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-5 px-4 pb-10 sm:px-6">
    <header class="rounded-3xl bg-[#0b1b38] p-5 text-white shadow-lg shadow-blue-950/15 sm:p-7">
        <p class="text-xs font-bold tracking-[0.2em] text-cyan-300 uppercase">Consultas y reportes</p>
        <h1 class="mt-2 text-2xl font-bold sm:text-3xl">Reporte operativo de asistencia</h1>
        <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-300">Consulta quién asistió, quién no realizó check-in y en qué alojamiento o habitación fue ubicado cada miembro.</p>
    </header>

    <section class="rounded-3xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-end">
            <flux:select
                wire:model.live="operationId"
                label="Operativo del reporte"
                description="Ordenados por fecha de inicio, del más reciente al más antiguo."
            >
                @forelse ($operations as $operationOption)
                    <flux:select.option
                        wire:key="report-operation-{{ $operationOption->id }}"
                        :value="$operationOption->id"
                    >
                        {{ $operationOption->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} · {{ $operationOption->name }}{{ $operationOption->isCancelled() ? ' · Cancelado' : '' }}
                    </flux:select.option>
                @empty
                    <flux:select.option value="" disabled>No hay operativos registrados</flux:select.option>
                @endforelse
            </flux:select>

            <div wire:loading.flex wire:target="operationId" class="min-h-11 items-center gap-2 rounded-xl bg-blue-50 px-4 text-sm font-semibold text-blue-800">
                <flux:icon.arrow-path class="size-4 animate-spin" />
                Preparando reporte
            </div>
        </div>
    </section>

    @if ($report)
        @php($operation = $report['operation'])
        @php($summary = $report['summary'])

        <article aria-labelledby="report-title" class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
            <header class="border-b border-slate-200 p-5 sm:p-7">
                <div class="flex flex-col gap-5 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <p class="text-xs font-bold tracking-[0.18em] text-[#0876ad] uppercase">Control de Asistencia</p>
                        <h2 id="report-title" class="mt-2 text-2xl font-bold text-[#0b1b38]">Reporte del operativo</h2>
                        <p class="mt-1 text-xl font-semibold text-[#0876ad]">{{ $operation->name }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <flux:badge :color="$report['status']['color']" variant="solid">{{ $report['status']['label'] }}</flux:badge>
                            <flux:badge color="blue">{{ $operation->requirement->source->label() }}</flux:badge>
                        </div>
                    </div>

                    <dl class="grid gap-1 text-sm text-slate-600 lg:text-right">
                        <div><dt class="inline font-semibold">Generado:</dt> <dd class="inline">{{ $generatedAt->format('d/m/Y H:i') }}</dd></div>
                        <div><dt class="inline font-semibold">Responsable:</dt> <dd class="inline">{{ $operation->createdBy->name }}</dd></div>
                    </dl>
                </div>

                <dl class="mt-6 grid gap-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Motivo</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->reason }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Lugar</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->location }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Inicio</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->planned_start_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                        <dt class="font-semibold text-slate-500">Finalización</dt>
                        <dd class="mt-1 font-bold text-[#0b1b38]">{{ $operation->planned_end_at->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</dd>
                    </div>
                </dl>
            </header>

            <div class="grid gap-6 p-5 sm:p-7">
                <section aria-labelledby="report-summary-heading">
                    <div class="flex flex-wrap items-end justify-between gap-2">
                        <div>
                            <h3 id="report-summary-heading" class="text-lg font-bold text-[#0b1b38]">Resumen de asistencia</h3>
                            <p class="mt-1 text-sm text-slate-500">Comparación entre lo solicitado, lo registrado y la asistencia real.</p>
                        </div>
                        <p class="text-sm font-semibold text-slate-600">{{ $report['groups']->count() }} {{ $report['groups']->count() === 1 ? 'grupo' : 'grupos' }}</p>
                    </div>

                    <dl class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-2xl bg-indigo-50 p-4 ring-1 ring-indigo-100"><dt class="text-xs font-bold tracking-wide text-indigo-700 uppercase">Solicitados</dt><dd class="mt-1 text-3xl font-bold text-indigo-900">{{ $summary['required'] }}</dd></div>
                        <div class="rounded-2xl bg-blue-50 p-4 ring-1 ring-blue-100"><dt class="text-xs font-bold tracking-wide text-blue-700 uppercase">Registrados</dt><dd class="mt-1 text-3xl font-bold text-blue-900">{{ $summary['registered'] }}</dd></div>
                        <div class="rounded-2xl bg-emerald-50 p-4 ring-1 ring-emerald-100"><dt class="text-xs font-bold tracking-wide text-emerald-700 uppercase">Hicieron check-in</dt><dd class="mt-1 text-3xl font-bold text-emerald-900">{{ $summary['checked_in'] }}</dd></div>
                        <div class="rounded-2xl bg-amber-50 p-4 ring-1 ring-amber-100"><dt class="text-xs font-bold tracking-wide text-amber-700 uppercase">Sin check-in</dt><dd class="mt-1 text-3xl font-bold text-amber-900">{{ $summary['without_check_in'] }}</dd></div>
                    </dl>

                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-xl border border-slate-200 p-3"><dt class="text-slate-500">En servicio</dt><dd class="mt-1 text-xl font-bold text-emerald-700">{{ $summary['in_service'] }}</dd></div>
                        <div class="rounded-xl border border-slate-200 p-3"><dt class="text-slate-500">Con check-out</dt><dd class="mt-1 text-xl font-bold text-blue-700">{{ $summary['checked_out'] }}</dd></div>
                        <div class="rounded-xl border border-slate-200 p-3"><dt class="text-slate-500">Inasistencias</dt><dd class="mt-1 text-xl font-bold text-red-700">{{ $summary['no_shows'] }}</dd></div>
                        <div class="rounded-xl border border-slate-200 p-3"><dt class="text-slate-500">Con habitación</dt><dd class="mt-1 text-xl font-bold text-violet-700">{{ $summary['lodging_assigned'] }}</dd></div>
                    </dl>
                </section>

                <section aria-labelledby="report-lodging-heading" class="rounded-2xl border border-blue-100 bg-blue-50/50 p-4 sm:p-5">
                    <h3 id="report-lodging-heading" class="text-lg font-bold text-[#0b1b38]">Alojamiento del operativo</h3>
                    @if ($report['lodging'])
                        <div class="mt-3 grid gap-4 lg:grid-cols-[minmax(0,1fr)_auto] lg:items-center">
                            <div>
                                <p class="text-lg font-bold text-[#0876ad]">{{ $report['lodging']['name'] }}</p>
                                <p class="mt-1 text-sm text-slate-600">{{ $report['lodging']['address'] ?: 'Dirección no registrada' }}</p>
                            </div>
                            <dl class="grid grid-cols-3 gap-2 text-center text-sm">
                                <div class="rounded-xl bg-white p-3 ring-1 ring-blue-100"><dt class="text-slate-500">Unidades</dt><dd class="mt-1 text-xl font-bold">{{ $report['lodging']['units'] }}</dd></div>
                                <div class="rounded-xl bg-white p-3 ring-1 ring-blue-100"><dt class="text-slate-500">Capacidad</dt><dd class="mt-1 text-xl font-bold">{{ $report['lodging']['capacity'] }}</dd></div>
                                <div class="rounded-xl bg-white p-3 ring-1 ring-blue-100"><dt class="text-slate-500">Asignados</dt><dd class="mt-1 text-xl font-bold">{{ $report['lodging']['assigned'] }}</dd></div>
                            </dl>
                        </div>
                    @else
                        <p class="mt-2 text-sm text-slate-600">Este operativo no tiene un alojamiento configurado.</p>
                    @endif
                </section>

                <section aria-labelledby="without-check-in-heading">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 id="without-check-in-heading" class="text-lg font-bold text-[#0b1b38]">Miembros sin check-in</h3>
                            <p class="mt-1 text-sm text-slate-500">Personas registradas que todavía no tienen una entrada válida.</p>
                        </div>
                        <flux:badge :color="$report['members_without_check_in']->isEmpty() ? 'green' : 'amber'" variant="solid">{{ $report['members_without_check_in']->count() }}</flux:badge>
                    </div>

                    <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        @forelse ($report['members_without_check_in'] as $member)
                            <article wire:key="without-check-in-{{ $member['participant_id'] }}" class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-bold text-[#0b1b38]">{{ $member['military_rank'] }} {{ $member['member_name'] }}</p>
                                        <p class="mt-1 text-xs text-slate-600">{{ $member['identification_number'] }} · {{ $member['group_name'] }}</p>
                                    </div>
                                    <flux:badge :color="$member['attendance_status']['color']" variant="solid">{{ $member['attendance_status']['label'] }}</flux:badge>
                                </div>
                                <p class="mt-3 text-sm font-semibold text-slate-700">{{ $member['lodging_label'] }}</p>
                            </article>
                        @empty
                            <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 md:col-span-2 xl:col-span-3">
                                <p class="font-bold text-emerald-900">Todos los miembros registrados hicieron check-in.</p>
                            </div>
                        @endforelse
                    </div>
                </section>

                <section aria-labelledby="group-detail-heading">
                    <div>
                        <h3 id="group-detail-heading" class="text-lg font-bold text-[#0b1b38]">Detalle por grupos</h3>
                        <p class="mt-1 text-sm text-slate-500">Listado completo de asistencia y alojamiento por miembro.</p>
                    </div>

                    <div class="mt-4 grid gap-5">
                        @forelse ($report['groups'] as $group)
                            <article wire:key="report-group-{{ $group['group_id'] }}" class="overflow-hidden rounded-2xl border border-slate-200">
                                <header class="flex flex-col gap-3 border-b border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <h4 class="font-bold text-[#0b1b38]">{{ $group['group_name'] }}</h4>
                                        <p class="mt-1 text-sm text-slate-500">Solicitados {{ $group['required'] }} · Registrados {{ $group['registered'] }}</p>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <flux:badge color="green">{{ $group['checked_in'] }} con check-in</flux:badge>
                                        <flux:badge color="amber">{{ $group['without_check_in'] }} sin check-in</flux:badge>
                                        @if ($group['no_shows'] > 0)
                                            <flux:badge color="red">{{ $group['no_shows'] }} inasistencia</flux:badge>
                                        @endif
                                    </div>
                                </header>

                                @if ($group['participants']->isEmpty())
                                    <p class="p-5 text-sm text-slate-500">Este grupo fue solicitado, pero todavía no tiene miembros registrados.</p>
                                @else
                                    <flux:table>
                                        <flux:table.columns>
                                            <flux:table.column>Miembro</flux:table.column>
                                            <flux:table.column>Asistencia</flux:table.column>
                                            <flux:table.column>Entrada / salida</flux:table.column>
                                            <flux:table.column>Alojamiento</flux:table.column>
                                        </flux:table.columns>
                                        <flux:table.rows>
                                            @foreach ($group['participants'] as $member)
                                                <flux:table.row :key="'report-participant-'.$member['participant_id']">
                                                    <flux:table.cell variant="strong">
                                                        <span class="block">{{ $member['military_rank'] }} {{ $member['member_name'] }}</span>
                                                        <span class="mt-0.5 block text-xs font-normal text-slate-500">{{ $member['identification_number'] }}</span>
                                                    </flux:table.cell>
                                                    <flux:table.cell><flux:badge :color="$member['attendance_status']['color']" variant="solid">{{ $member['attendance_status']['label'] }}</flux:badge></flux:table.cell>
                                                    <flux:table.cell>
                                                        @if ($member['first_check_in_at'])
                                                            <span class="block">Entrada: {{ $member['first_check_in_at']->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</span>
                                                            <span class="mt-0.5 block text-xs text-slate-500">{{ $member['last_check_out_at'] ? 'Salida: '.$member['last_check_out_at']->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') : 'Salida pendiente' }}</span>
                                                        @else
                                                            <span class="text-slate-500">Sin registros</span>
                                                        @endif
                                                    </flux:table.cell>
                                                    <flux:table.cell>{{ $member['lodging_label'] }}</flux:table.cell>
                                                </flux:table.row>
                                            @endforeach
                                        </flux:table.rows>
                                    </flux:table>
                                @endif
                            </article>
                        @empty
                            <div class="rounded-2xl border border-dashed border-blue-200 bg-blue-50/40 p-8 text-center">
                                <h4 class="font-bold text-[#0b1b38]">El operativo todavía no tiene grupos asignados</h4>
                                <p class="mt-1 text-sm text-slate-500">El reporte se completará cuando existan grupos y miembros registrados.</p>
                            </div>
                        @endforelse
                    </div>
                </section>
            </div>
        </article>
    @else
        <section class="rounded-3xl border border-dashed border-blue-200 bg-white p-10 text-center">
            <h2 class="text-lg font-bold text-[#0b1b38]">No hay un operativo para generar el reporte</h2>
            <p class="mt-1 text-sm text-slate-500">Crea un operativo o selecciona uno válido para consultar su información.</p>
            <flux:button class="mt-4" :href="route('admin.operations.index')" wire:navigate variant="primary" icon="plus">Ir a operativos</flux:button>
        </section>
    @endif
</div>
