<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reporte de operativos</title>
    <style>
        body { color: #0b1b38; font-family: Arial, sans-serif; margin: 28px; }
        h1, h2, h3, p { margin: 0; }
        .muted { color: #64748b; }
        .summary { display: grid; grid-template-columns: repeat(5, 1fr); gap: 10px; margin: 22px 0; }
        .metric, .operation, .unit { border: 1px solid #dbeafe; border-radius: 12px; padding: 12px; }
        .metric strong { display: block; font-size: 24px; margin-top: 6px; }
        .operation { margin-bottom: 16px; page-break-inside: avoid; }
        .operation-header { display: flex; justify-content: space-between; gap: 16px; }
        .units { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 12px; }
        .unit { border-color: #e2e8f0; }
        .members { font-size: 12px; line-height: 1.5; margin-top: 8px; }
        @media print { body { margin: 10mm; } .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Imprimir</button>
    <h1>Reporte de operativos</h1>
    <p class="muted">Del {{ $agenda['period_start']->format('d/m/Y') }} al {{ $agenda['period_end']->format('d/m/Y') }} · Generada {{ $generatedAt->format('d/m/Y H:i') }}</p>
    @if ($group || $unit || $search)
        <p class="muted">Filtros: {{ $group?->name ?? 'todos los grupos' }} · {{ $unit?->name ?? 'todas las unidades' }}{{ $search ? ' · búsqueda: '.$search : '' }}</p>
    @endif

    <section class="summary">
        <div class="metric">Operativos<strong>{{ $agenda['summary']['operations'] }}</strong></div>
        <div class="metric">Participantes<strong>{{ $agenda['summary']['participants'] }}</strong></div>
        <div class="metric">Capacidad<strong>{{ $agenda['summary']['lodging_capacity'] }}</strong></div>
        <div class="metric">Con plaza<strong>{{ $agenda['summary']['lodging_assigned'] }}</strong></div>
        <div class="metric">Pendientes<strong>{{ $agenda['summary']['lodging_pending'] }}</strong></div>
    </section>

    @forelse ($agenda['operations'] as $operation)
        <section class="operation">
            <div class="operation-header">
                <div><h2>{{ $operation['name'] }}</h2><p class="muted">{{ $operation['location'] }} · {{ $operation['reason'] }}</p></div>
                <strong>{{ $operation['participants_count'] }}/{{ $operation['required_capacity'] }}</strong>
            </div>
            <p>{{ $operation['starts_at']->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }} — {{ $operation['ends_at']->setTimezone(config('hospitality.operational_timezone'))->format('d/m/Y H:i') }}</p>

            @if ($operation['lodging']['name'])
                <h3 style="margin-top: 12px">{{ $operation['lodging']['name'] }}</h3>
                <p class="muted">{{ $operation['lodging']['assigned'] }}/{{ $operation['lodging']['capacity'] }} plazas · {{ $operation['lodging']['pending'] }} pendientes</p>
                <div class="units">
                    @foreach ($operation['lodging']['units'] as $unitRow)
                        <div class="unit">
                            <strong>{{ $unitRow['name'] }} · {{ $unitRow['assigned'] }}/{{ $unitRow['capacity'] }}</strong>
                            <div class="members">
                                @forelse ($unitRow['members'] as $member)
                                    <div>{{ $member['rank'] }} {{ $member['name'] }} · {{ $member['group'] }}</div>
                                @empty
                                    <div class="muted">Sin miembros distribuidos.</div>
                                @endforelse
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="muted" style="margin-top: 12px">Sin alojamiento configurado.</p>
            @endif
        </section>
    @empty
        <p>No hay operativos para el período seleccionado.</p>
    @endforelse
</body>
</html>
