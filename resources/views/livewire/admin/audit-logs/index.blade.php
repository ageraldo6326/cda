<?php

use App\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use WithPagination;

    #[Url(as: 'buscar')]
    public string $search = '';

    #[Url(as: 'evento')]
    public string $eventFilter = 'all';

    #[Url(as: 'desde')]
    public string $dateFrom = '';

    #[Url(as: 'hasta')]
    public string $dateTo = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->isSuperAdministrator(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedEventFilter(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    /**
     * @return array{logs: LengthAwarePaginator<int, AuditLog>, todayCount: int, accessAlerts: int, changeCount: int}
     */
    public function with(): array
    {
        $search = trim($this->search);
        $events = array_keys($this->eventOptions());

        $logs = AuditLog::query()
            ->with('actor:id,name,username')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('actor_name', 'like', "%{$search}%")
                        ->orWhere('actor_username', 'like', "%{$search}%")
                        ->orWhere('auditable_type', 'like', "%{$search}%")
                        ->orWhere('auditable_id', $search)
                        ->orWhere('request_id', $search);
                });
            })
            ->when(
                in_array($this->eventFilter, $events, true),
                fn (Builder $query) => $query->where('event', $this->eventFilter),
            )
            ->when($this->validDate($this->dateFrom), fn (Builder $query) => $query->whereDate('created_at', '>=', $this->dateFrom))
            ->when($this->validDate($this->dateTo), fn (Builder $query) => $query->whereDate('created_at', '<=', $this->dateTo))
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        $summary = AuditLog::query()
            ->where('created_at', '>=', now()->startOfDay())
            ->toBase()
            ->selectRaw('count(*) as today_count')
            ->selectRaw("sum(case when event in ('login_failed', 'login_locked') then 1 else 0 end) as access_alerts")
            ->selectRaw("sum(case when event in ('created', 'updated', 'deleted', 'restored') then 1 else 0 end) as change_count")
            ->first();

        return [
            'logs' => $logs,
            'todayCount' => (int) ($summary->today_count ?? 0),
            'accessAlerts' => (int) ($summary->access_alerts ?? 0),
            'changeCount' => (int) ($summary->change_count ?? 0),
        ];
    }

    /** @return array<string, string> */
    public function eventOptions(): array
    {
        return [
            'created' => 'Creación',
            'updated' => 'Actualización',
            'deleted' => 'Eliminación',
            'restored' => 'Restauración',
            'login' => 'Inicio de sesión',
            'login_failed' => 'Acceso fallido',
            'login_locked' => 'Acceso bloqueado',
            'logout' => 'Cierre de sesión',
            'password_reset' => 'Cambio de contraseña',
            'sessions_revoked' => 'Sesiones revocadas',
            'demo_data_loaded' => 'Datos de prueba cargados',
            'demo_data_purged' => 'Datos de prueba eliminados',
        ];
    }

    public function eventLabel(string $event): string
    {
        return $this->eventOptions()[$event] ?? Str::headline($event);
    }

    public function eventColor(string $event): string
    {
        return match ($event) {
            'created', 'restored', 'login' => 'green',
            'updated', 'logout', 'password_reset', 'sessions_revoked' => 'blue',
            'demo_data_loaded', 'demo_data_purged' => 'purple',
            'login_failed', 'login_locked' => 'amber',
            'deleted' => 'red',
            default => 'zinc',
        };
    }

    public function subjectLabel(AuditLog $log): string
    {
        if ($log->auditable_type === null) {
            return 'Seguridad de acceso';
        }

        return Str::headline(class_basename($log->auditable_type)).' #'.$log->auditable_id;
    }

    /** @param array<string, mixed>|null $values */
    public function formattedValues(?array $values): string
    {
        return (string) json_encode($values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function validDate(string $date): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1;
    }
}; ?>

<div class="mx-auto flex w-full max-w-7xl flex-col gap-6">
    <header class="grid gap-1">
        <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Seguridad</p>
        <flux:heading size="xl" class="text-[#0b1b38]">Auditoría central</flux:heading>
        <flux:text>Consulta quién realizó cada cambio y revisa los eventos de acceso sin exponer contraseñas ni datos sensibles.</flux:text>
    </header>

    <section class="grid gap-3 sm:grid-cols-3">
        <article class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm">
            <p class="text-xs font-bold tracking-wide text-slate-500 uppercase">Eventos de hoy</p>
            <p class="mt-2 text-3xl font-bold text-[#0b1b38]">{{ $todayCount }}</p>
        </article>
        <article class="rounded-2xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
            <p class="text-xs font-bold tracking-wide text-amber-800 uppercase">Alertas de acceso</p>
            <p class="mt-2 text-3xl font-bold text-amber-900">{{ $accessAlerts }}</p>
        </article>
        <article class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 shadow-sm">
            <p class="text-xs font-bold tracking-wide text-emerald-800 uppercase">Cambios de datos</p>
            <p class="mt-2 text-3xl font-bold text-emerald-900">{{ $changeCount }}</p>
        </article>
    </section>

    <section class="grid gap-4 rounded-2xl border border-blue-100 bg-white p-4 shadow-sm md:grid-cols-4">
        <flux:input wire:model.live.debounce.300ms="search" label="Buscar" placeholder="Usuario, registro o solicitud" icon="magnifying-glass" clearable />

        <flux:select wire:model.live="eventFilter" label="Evento">
            <flux:select.option value="all">Todos los eventos</flux:select.option>
            @foreach ($this->eventOptions() as $value => $label)
                <flux:select.option :value="$value" wire:key="event-option-{{ $value }}">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model.live="dateFrom" label="Desde" type="date" />
        <flux:input wire:model.live="dateTo" label="Hasta" type="date" />
    </section>

    <section class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
        <div class="grid gap-3 p-4 md:hidden">
            @forelse ($logs as $log)
                <article wire:key="mobile-audit-{{ $log->id }}" class="grid gap-3 rounded-xl border border-slate-200 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-bold text-[#0b1b38]">{{ $log->actor_name ?? 'Sistema' }}</p>
                            <p class="text-xs text-slate-500">{{ $log->created_at->format('d/m/Y H:i:s') }}</p>
                        </div>
                        <flux:badge :color="$this->eventColor($log->event)" size="sm">{{ $this->eventLabel($log->event) }}</flux:badge>
                    </div>
                    <p class="text-sm text-slate-700">{{ $this->subjectLabel($log) }}</p>
                    <details class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                        <summary class="cursor-pointer font-semibold text-[#0876ad]">Ver detalle técnico</summary>
                        <div class="mt-3 grid gap-3">
                            <p>Solicitud: {{ $log->request_id ?? 'Sin identificador' }}</p>
                            <p>Ruta: {{ $log->route_name ?? 'Proceso interno' }} · {{ $log->ip_address ?? 'Sin IP' }}</p>
                            @if ($log->old_values)
                                <pre class="overflow-x-auto whitespace-pre-wrap">Antes: {{ $this->formattedValues($log->old_values) }}</pre>
                            @endif
                            @if ($log->new_values)
                                <pre class="overflow-x-auto whitespace-pre-wrap">Después: {{ $this->formattedValues($log->new_values) }}</pre>
                            @endif
                            @if ($log->metadata)
                                <pre class="overflow-x-auto whitespace-pre-wrap">Contexto: {{ $this->formattedValues($log->metadata) }}</pre>
                            @endif
                        </div>
                    </details>
                </article>
            @empty
                <p class="rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-500">No hay eventos para los filtros seleccionados.</p>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-blue-100 bg-blue-50/60 text-xs font-bold tracking-wide text-slate-600 uppercase">
                    <tr>
                        <th class="px-5 py-4">Fecha</th>
                        <th class="px-5 py-4">Responsable</th>
                        <th class="px-5 py-4">Evento</th>
                        <th class="px-5 py-4">Registro</th>
                        <th class="px-5 py-4">Origen</th>
                        <th class="px-5 py-4">Detalle</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($logs as $log)
                        <tr wire:key="audit-{{ $log->id }}" class="align-top hover:bg-blue-50/30">
                            <td class="whitespace-nowrap px-5 py-4 text-slate-600">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-[#0b1b38]">{{ $log->actor_name ?? 'Sistema' }}</p>
                                @if ($log->actor_username)
                                    <p class="text-xs text-slate-500">{{ '@'.$log->actor_username }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <flux:badge :color="$this->eventColor($log->event)" size="sm">{{ $this->eventLabel($log->event) }}</flux:badge>
                            </td>
                            <td class="px-5 py-4 text-slate-700">{{ $this->subjectLabel($log) }}</td>
                            <td class="px-5 py-4 text-xs text-slate-500">
                                <p>{{ $log->route_name ?? 'Proceso interno' }}</p>
                                <p>{{ $log->ip_address ?? 'Sin IP' }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <details class="min-w-56 text-xs text-slate-600">
                                    <summary class="cursor-pointer font-semibold text-[#0876ad]">Abrir</summary>
                                    <div class="mt-3 grid gap-3 rounded-lg bg-slate-50 p-3">
                                        <p>Solicitud: {{ $log->request_id ?? 'Sin identificador' }}</p>
                                        @if ($log->old_values)
                                            <pre class="max-w-lg overflow-x-auto whitespace-pre-wrap">Antes: {{ $this->formattedValues($log->old_values) }}</pre>
                                        @endif
                                        @if ($log->new_values)
                                            <pre class="max-w-lg overflow-x-auto whitespace-pre-wrap">Después: {{ $this->formattedValues($log->new_values) }}</pre>
                                        @endif
                                        @if ($log->metadata)
                                            <pre class="max-w-lg overflow-x-auto whitespace-pre-wrap">Contexto: {{ $this->formattedValues($log->metadata) }}</pre>
                                        @endif
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center text-slate-500">No hay eventos para los filtros seleccionados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="border-t border-slate-100 p-4">{{ $logs->links() }}</div>
        @endif
    </section>
</div>
