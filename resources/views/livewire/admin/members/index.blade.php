<?php

use App\Livewire\Forms\MemberForm;
use App\Models\Member;
use App\Models\MilitaryRank;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] class extends Component
{
    use WithPagination;

    public MemberForm $memberForm;

    #[Url(as: 'buscar')]
    public string $search = '';

    public ?int $duplicateMemberId = null;

    public string $catalogName = '';

    /** @var list<int> */
    public array $expandedMemberIds = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openCreateMember(): void
    {
        $this->ensureInternalUser();
        $this->memberForm->prepareForCreate();
        $this->duplicateMemberId = null;
        $this->resetValidation();
        $this->modal('member-form')->show();
    }

    public function openEditMember(int $memberId): void
    {
        $this->ensureInternalUser();
        $this->memberForm->setMember(Member::query()->findOrFail($memberId));
        $this->duplicateMemberId = null;
        $this->resetValidation();
        $this->modal('member-form')->show();
    }

    public function saveMember(): void
    {
        $this->ensureInternalUser();
        $this->memberForm->groupId = $this->memberForm->memberId === null
            ? null
            : Member::query()->findOrFail($this->memberForm->memberId)->group_id;
        $this->memberForm->normalize();

        if ($duplicate = $this->memberForm->duplicate()) {
            $this->duplicateMemberId = $duplicate->id;
            $this->addError('memberForm.identificationNumber', 'Ya existe un miembro con esta cédula. Puedes abrir su ficha registrada.');

            return;
        }

        $wasCreating = $this->memberForm->memberId === null;
        $this->memberForm->save();

        session()->flash('status', $wasCreating ? 'El miembro fue registrado.' : 'Los datos del miembro fueron actualizados.');
        $this->modal('member-form')->close();
        $this->memberForm->prepareForCreate();
        $this->duplicateMemberId = null;
    }

    public function useDuplicateMember(): void
    {
        $this->ensureInternalUser();
        abort_if($this->duplicateMemberId === null, 404);

        $member = Member::query()->findOrFail($this->duplicateMemberId);
        $this->memberForm->setMember($member);
        $this->duplicateMemberId = null;
        $this->resetValidation('memberForm.identificationNumber');
    }

    public function openCatalog(string $type): void
    {
        $this->ensureInternalUser();
        abort_unless($type === 'rank', 404);

        $this->catalogName = '';
        $this->resetValidation('catalogName');
        $this->modal('catalog-form')->show();
    }

    public function saveCatalog(): void
    {
        $this->ensureInternalUser();
        $this->catalogName = trim($this->catalogName);

        $validated = $this->validate([
            'catalogName' => ['required', 'string', 'max:255', Rule::unique(MilitaryRank::class, 'name')],
        ], [
            'catalogName.required' => 'Escribe un nombre.',
            'catalogName.unique' => 'Ya existe un registro con este nombre.',
        ]);

        $rank = MilitaryRank::query()->create(['name' => $validated['catalogName']]);
        $this->memberForm->militaryRankId = $rank->id;

        $this->modal('catalog-form')->close();
    }

    public function toggleMembershipHistory(int $memberId): void
    {
        $this->ensureInternalUser();
        Member::query()->findOrFail($memberId);

        if (in_array($memberId, $this->expandedMemberIds, true)) {
            $this->expandedMemberIds = array_values(array_diff($this->expandedMemberIds, [$memberId]));

            return;
        }

        $this->expandedMemberIds[] = $memberId;
    }

    /**
     * @return array{
     *     members: LengthAwarePaginator<int, Member>,
     *     militaryRanks: Collection<int, MilitaryRank>
     * }
     */
    public function with(): array
    {
        $search = trim($this->search);
        $normalizedIdentification = Member::normalizeIdentification($search);

        $members = Member::query()
            ->with(['militaryRank:id,name', 'groupMemberships.group:id,name'])
            ->when($search !== '', function (Builder $query) use ($search, $normalizedIdentification): void {
                $query->where(function (Builder $query) use ($search, $normalizedIdentification): void {
                    $query->where('full_name', 'like', "%{$search}%");

                    if (preg_match('/\A\d+\z/', $normalizedIdentification) === 1) {
                        $query->orWhere('identification_number', 'like', "%{$normalizedIdentification}%");
                    }
                });
            })
            ->orderBy('full_name')
            ->orderBy('id')
            ->paginate(12);

        return [
            'members' => $members,
            'militaryRanks' => MilitaryRank::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function ensureInternalUser(): void
    {
        abort_unless(auth()->user()?->isInternal() && auth()->user()?->is_active, 403);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <header class="overflow-hidden rounded-2xl bg-[#0b1b38] text-white shadow-sm">
        <div class="grid gap-5 p-5 sm:p-7 md:grid-cols-[1fr_auto] md:items-end">
            <div class="grid gap-2">
                <p class="text-xs font-bold tracking-[0.18em] text-sky-300 uppercase">Registro institucional</p>
                <flux:heading size="xl" class="!text-white">Miembros</flux:heading>
                <p class="max-w-2xl text-sm text-blue-100">Consulta las fichas y el historial temporal de pertenencias. Las asignaciones se administran exclusivamente desde Grupos.</p>
            </div>
            <flux:button variant="primary" icon="plus" wire:click="openCreateMember" class="!bg-white !text-[#0b1b38]">
                Nuevo miembro
            </flux:button>
        </div>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif

    <section class="rounded-2xl border border-blue-100 bg-white p-4 shadow-sm sm:p-5">
        <flux:input wire:model.live.debounce.300ms="search" label="Buscar miembro" placeholder="Nombre o cédula" icon="magnifying-glass" clearable />
    </section>

    <section class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
        <div class="grid gap-3 p-4 md:hidden">
            @forelse ($members as $member)
                <article wire:key="mobile-member-{{ $member->id }}" class="grid gap-4 rounded-2xl border border-slate-200 p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="truncate font-bold text-[#0b1b38]">{{ $member->full_name }}</h2>
                            <p class="text-sm text-slate-500">{{ $member->identification_number }}</p>
                        </div>
                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEditMember({{ $member->id }})" aria-label="Editar {{ $member->full_name }}" />
                    </div>
                    <dl class="grid gap-3 text-sm">
                        <div class="rounded-xl bg-blue-50 p-3">
                            <dt class="text-xs font-bold tracking-wide text-slate-500 uppercase">Rango</dt>
                            <dd class="mt-1 font-semibold text-[#0b1b38]">{{ $member->militaryRank->name }}</dd>
                        </div>
                    </dl>
                    <p class="text-sm text-slate-600">{{ $member->phone }}</p>
                    <flux:button type="button" variant="ghost" wire:click="toggleMembershipHistory({{ $member->id }})" class="w-full justify-between">
                        {{ in_array($member->id, $expandedMemberIds, true) ? 'Ocultar historial de grupos' : 'Ver historial de grupos' }}
                        <flux:badge size="sm">{{ $member->groupMemberships->count() }}</flux:badge>
                    </flux:button>

                    @if (in_array($member->id, $expandedMemberIds, true))
                        <div class="grid gap-3 rounded-xl bg-slate-50 p-3" wire:key="mobile-member-history-{{ $member->id }}">
                            <h3 class="text-sm font-bold text-[#0b1b38]">Historial de grupos</h3>
                            @forelse ($member->groupMemberships as $membership)
                                <div wire:key="mobile-member-membership-{{ $membership->id }}" class="grid gap-1 rounded-lg border border-slate-200 bg-white p-3 text-sm">
                                    <span class="font-semibold text-[#0b1b38]">{{ $membership->group->name }}</span>
                                    <span class="text-slate-600">Desde {{ $membership->starts_on->format('d/m/Y') }}</span>
                                    @if ($membership->ends_on === null)
                                        <flux:badge size="sm" color="blue" class="w-fit">Perpetuo</flux:badge>
                                    @else
                                        <span class="text-slate-600">Hasta {{ $membership->ends_on->format('d/m/Y') }}</span>
                                    @endif
                                </div>
                            @empty
                                <p class="text-sm text-slate-500">No tiene pertenencias registradas.</p>
                            @endforelse
                        </div>
                    @endif
                </article>
            @empty
                <div class="rounded-xl bg-slate-50 p-8 text-center text-sm text-slate-500">No se encontraron miembros.</div>
            @endforelse
        </div>

        <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-left text-sm">
                <thead class="border-b border-blue-100 bg-blue-50/60 text-xs font-bold tracking-wide text-slate-600 uppercase">
                    <tr>
                        <th class="px-5 py-4">Miembro</th>
                        <th class="px-5 py-4">Cédula</th>
                        <th class="px-5 py-4">Rango</th>
                        <th class="px-5 py-4">Teléfono</th>
                        <th class="px-5 py-4 text-right">Acción</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($members as $member)
                        <tr wire:key="member-{{ $member->id }}" class="hover:bg-blue-50/30">
                            <td class="px-5 py-4 font-semibold text-[#0b1b38]">{{ $member->full_name }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $member->identification_number }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $member->militaryRank->name }}</td>
                            <td class="px-5 py-4 text-slate-600">{{ $member->phone }}</td>
                            <td class="px-5 py-4 text-right">
                                <div class="flex justify-end gap-2">
                                    <flux:button size="sm" variant="ghost" wire:click="toggleMembershipHistory({{ $member->id }})">
                                        {{ in_array($member->id, $expandedMemberIds, true) ? 'Ocultar historial' : 'Ver historial' }}
                                    </flux:button>
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEditMember({{ $member->id }})">Editar</flux:button>
                                </div>
                            </td>
                        </tr>
                        @if (in_array($member->id, $expandedMemberIds, true))
                            <tr wire:key="member-history-{{ $member->id }}" class="bg-slate-50/80">
                                <td colspan="5" class="px-5 py-4">
                                    <div class="grid gap-3">
                                        <div class="flex items-center justify-between gap-3">
                                            <h3 class="font-bold text-[#0b1b38]">Historial de grupos</h3>
                                            <flux:badge size="sm">{{ $member->groupMemberships->count() }} {{ $member->groupMemberships->count() === 1 ? 'pertenencia' : 'pertenencias' }}</flux:badge>
                                        </div>
                                        <div class="grid gap-2 lg:grid-cols-2">
                                            @forelse ($member->groupMemberships as $membership)
                                                <div wire:key="member-membership-{{ $membership->id }}" class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white p-3">
                                                    <div class="min-w-0">
                                                        <p class="truncate font-semibold text-[#0b1b38]">{{ $membership->group->name }}</p>
                                                        <p class="text-sm text-slate-600">Desde {{ $membership->starts_on->format('d/m/Y') }}</p>
                                                    </div>
                                                    @if ($membership->ends_on === null)
                                                        <flux:badge size="sm" color="blue">Perpetuo</flux:badge>
                                                    @else
                                                        <span class="whitespace-nowrap text-sm text-slate-600">Hasta {{ $membership->ends_on->format('d/m/Y') }}</span>
                                                    @endif
                                                </div>
                                            @empty
                                                <p class="text-sm text-slate-500">No tiene pertenencias registradas.</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-slate-500">No se encontraron miembros.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($members->hasPages())
            <div class="border-t border-slate-100 p-4">{{ $members->links() }}</div>
        @endif
    </section>

    <flux:modal name="member-form" class="w-full max-w-2xl" :dismissible="false">
        <form wire:submit="saveMember" class="grid gap-6">
            <div>
                <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Ficha de miembro</p>
                <flux:heading size="lg" class="mt-1 text-[#0b1b38]">{{ $memberForm->memberId === null ? 'Nuevo miembro' : 'Editar miembro' }}</flux:heading>
                <flux:text class="mt-1">Completa los datos personales y el rango. El grupo se administra desde la pantalla de Grupos.</flux:text>
            </div>

            @if ($duplicateMemberId !== null)
                <flux:callout variant="warning" icon="exclamation-triangle" heading="Esta cédula ya está registrada.">
                    <flux:button type="button" size="sm" class="mt-3" wire:click="useDuplicateMember">Abrir ficha existente</flux:button>
                </flux:callout>
            @endif

            <x-admin.member-form-fields :military-ranks="$militaryRanks" :show-group="false" />

            <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-end">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" icon="check" class="!bg-[#0b1b38]">Guardar ficha</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="catalog-form" class="w-full max-w-md" :dismissible="false">
        <form wire:submit="saveCatalog" class="grid gap-5">
            <div>
                <flux:heading size="lg">Nuevo rango</flux:heading>
                <flux:text class="mt-1">Al guardar quedará seleccionado en la ficha.</flux:text>
            </div>
            <flux:input wire:model="catalogName" label="Nombre" required autofocus />
            <div class="flex justify-end gap-3">
                <flux:modal.close>
                    <flux:button type="button" variant="ghost">Cancelar</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" class="!bg-[#0b1b38]">Crear y seleccionar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
