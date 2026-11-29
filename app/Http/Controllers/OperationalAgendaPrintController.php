<?php

namespace App\Http\Controllers;

use App\Actions\BuildOperationalAgenda;
use App\Models\Group;
use App\Models\OperationLodgingUnit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OperationalAgendaPrintController extends Controller
{
    public function __construct(public BuildOperationalAgenda $buildOperationalAgenda) {}

    public function __invoke(Request $request): View
    {
        abort_unless($request->user()?->isInternal() && $request->user()?->is_active, 403);
        $today = CarbonImmutable::now((string) config('hospitality.operational_timezone'))->toDateString();
        $validated = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'grupo' => ['nullable', 'integer', Rule::exists(Group::class, 'id')],
            'unidad' => ['nullable', 'integer', Rule::exists(OperationLodgingUnit::class, 'id')],
            'buscar' => ['nullable', 'string', 'max:120'],
            'cancelados' => ['nullable', 'boolean'],
        ]);
        $agenda = $this->buildOperationalAgenda->handle(
            $validated['desde'] ?? $today,
            $validated['hasta'] ?? ($validated['desde'] ?? $today),
            isset($validated['grupo']) ? (int) $validated['grupo'] : null,
            isset($validated['unidad']) ? (int) $validated['unidad'] : null,
            $validated['buscar'] ?? '',
            (bool) ($validated['cancelados'] ?? false),
        );

        return view('admin.agenda-print', [
            'agenda' => $agenda,
            'generatedAt' => CarbonImmutable::now((string) config('hospitality.operational_timezone')),
            'group' => isset($validated['grupo']) ? Group::query()->find($validated['grupo']) : null,
            'unit' => isset($validated['unidad']) ? OperationLodgingUnit::query()->find($validated['unidad']) : null,
            'search' => $validated['buscar'] ?? null,
        ]);
    }
}
