<?php

use App\Actions\CreateGroupMembership;
use App\Actions\RemoveGroupMembership;
use App\Actions\UpdateGroupMembership;
use App\Livewire\Forms\MemberForm;
use App\Models\Group;
use App\Models\GroupMembership;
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

    #[Url(as: 'grupo')]
    public ?int $selectedGroupId = null;

    public ?int $editingGroupId = null;

    public string $groupName = '';

    public string $memberSearch = '';

    public ?int $selectedMemberId = null;

    public bool $isCreatingMember = false;

    public string $membershipStartsOn = '';

    public ?string $membershipEndsOn = null;

    public ?int $editingMembershipId = null;

    public ?int $removingMembershipId = null;

    public string $removingMemberName = '';

    public ?int $duplicateMemberId = null;

    public string $catalogName = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function selectGroup(int $groupId): void
    {
        $this->ensureInternalUser();
        Group::query()->findOrFail($groupId);
        $this->selectedGroupId = $groupId;
        $this->memberSearch = '';
        $this->selectedMemberId = null;
        $this->isCreatingMember = false;
    }

    public function openCreateGroup(): void
    {
        $this->ensureInternalUser();
        $this->editingGroupId = null;
        $this->groupName = '';
        $this->membershipStartsOn = now()->toDateString();
        $this->membershipEndsOn = null;
        $this->resetValidation('groupName');
        $this->modal('group-form')->show();
    }

    public function openEditGroup(): void
    {
        $this->ensureInternalUser();
        $group = $this->selectedGroupOrFail();
        $this->editingGroupId = $group->id;
        $this->groupName = $group->name;
        $this->resetValidation('groupName');
        $this->modal('group-form')->show();
    }

    public function saveGroup(): void
    {
        $this->ensureInternalUser();
        $this->groupName = trim($this->groupName);
        $this->membershipEndsOn = blank($this->membershipEndsOn) ? null : $this->membershipEndsOn;

        $rules = [
            'groupName' => [
                'required',
                'string',
                'max:255',
                Rule::unique(Group::class, 'name')->ignore($this->editingGroupId),
            ],
        ];

        if ($this->editingGroupId === null) {
            $rules['membershipStartsOn'] = ['required', 'date_format:Y-m-d'];
            $rules['membershipEndsOn'] = ['nullable', 'date_format:Y-m-d', 'after_or_equal:membershipStartsOn'];
        }

        $validated = $this->validate($rules, [
            'groupName.required' => 'Escribe el nombre del grupo.',
            'groupName.unique' => 'Ya existe un grupo con este nombre.',
            'membershipEndsOn.after_or_equal' => 'La fecha final debe ser igual o posterior a la inicial.',
        ]);

        $group = $this->editingGroupId === null
            ? Group::query()->create(['name' => $validated['groupName']])
            : tap(Group::query()->findOrFail($this->editingGroupId))
                ->update(['name' => $validated['groupName']]);

        $wasCreated = $this->editingGroupId === null;
        $this->selectedGroupId = $group->id;
        session()->flash('status', $wasCreated ? 'El grupo fue creado. Ahora planifica sus integrantes.' : 'El nombre del grupo fue actualizado.');
        $this->modal('group-form')->close();

        if ($wasCreated) {
            $this->memberSearch = '';
            $this->selectedMemberId = null;
            $this->isCreatingMember = false;
            $this->modal('member-form')->show();
        }
    }

    public function openAddMember(): void
    {
        $this->ensureInternalUser();
        $this->selectedGroupOrFail();
        $this->memberSearch = '';
        $this->selectedMemberId = null;
        $this->isCreatingMember = false;
        $this->editingMembershipId = null;
        $this->membershipStartsOn = now()->toDateString();
        $this->membershipEndsOn = null;
        $this->resetValidation(['membershipPeriod', 'membershipStartsOn', 'membershipEndsOn']);
        $this->modal('member-form')->show();
    }

    public function selectExistingMember(int $memberId): void
    {
        $this->ensureInternalUser();
        Member::query()->findOrFail($memberId);
        $this->selectedMemberId = $memberId;
    }

    public function assignSelectedMember(CreateGroupMembership $createMembership): void
    {
        $this->ensureInternalUser();
        $group = $this->selectedGroupOrFail();
        abort_if($this->selectedMemberId === null, 404);
        $member = Member::query()->findOrFail($this->selectedMemberId);
        $createMembership->handle($group, $member, [
            'starts_on' => $this->membershipStartsOn,
            'ends_on' => $this->membershipEndsOn,
        ], auth()->user());

        session()->flash('status', $member->full_name.' fue planificado en '.$group->name.' para el período indicado.');
        $this->selectedMemberId = null;
        $this->modal('member-form')->close();
    }

    public function openEditMembership(int $membershipId): void
    {
        $this->ensureInternalUser();
        $membership = GroupMembership::query()
            ->where('group_id', $this->selectedGroupOrFail()->id)
            ->findOrFail($membershipId);
        $this->editingMembershipId = $membership->id;
        $this->membershipStartsOn = $membership->starts_on->toDateString();
        $this->membershipEndsOn = $membership->ends_on?->toDateString() ?? '';
        $this->resetValidation(['membershipPeriod', 'membershipStartsOn', 'membershipEndsOn']);
        $this->modal('membership-period-form')->show();
    }

    public function saveMembershipPeriod(UpdateGroupMembership $updateMembership): void
    {
        $this->ensureInternalUser();
        abort_if($this->editingMembershipId === null, 404);
        $membership = GroupMembership::query()
            ->where('group_id', $this->selectedGroupOrFail()->id)
            ->findOrFail($this->editingMembershipId);
        $updateMembership->handle($membership, [
            'starts_on' => $this->membershipStartsOn,
            'ends_on' => $this->membershipEndsOn,
        ], auth()->user());

        session()->flash('status', 'La vigencia del integrante fue actualizada.');
        $this->modal('membership-period-form')->close();
    }

    public function openRemoveMembership(int $membershipId): void
    {
        $this->ensureInternalUser();
        $membership = GroupMembership::query()
            ->with('member:id,full_name')
            ->where('group_id', $this->selectedGroupOrFail()->id)
            ->findOrFail($membershipId);
        $this->removingMembershipId = $membership->id;
        $this->removingMemberName = $membership->member->full_name;
        $this->resetValidation('membershipRemoval');
        $this->modal('remove-membership')->show();
    }

    public function removeMembership(RemoveGroupMembership $removeGroupMembership): void
    {
        $this->ensureInternalUser();
        abort_if($this->removingMembershipId === null, 404);
        $membership = GroupMembership::query()
            ->where('group_id', $this->selectedGroupOrFail()->id)
            ->findOrFail($this->removingMembershipId);

        $removeGroupMembership->handle($membership, auth()->user());

        session()->flash('status', $this->removingMemberName.' fue retirado del grupo.');
        $this->removingMembershipId = null;
        $this->removingMemberName = '';
        $this->modal('remove-membership')->close();
    }

    public function openCreateMemberForGroup(): void
    {
        $this->ensureInternalUser();
        $group = $this->selectedGroupOrFail();
        $this->memberForm->prepareForCreate($group->id);
        $this->duplicateMemberId = null;
        $this->isCreatingMember = true;
        $this->resetValidation();
    }

    public function cancelNewMember(): void
    {
        $this->isCreatingMember = false;
        $this->duplicateMemberId = null;
        $this->resetValidation();
    }

    public function saveMember(CreateGroupMembership $createMembership): void
    {
        $this->ensureInternalUser();
        $group = $this->selectedGroupOrFail();
        $this->memberForm->groupId = $group->id;
        $this->memberForm->normalize();

        if ($duplicate = $this->memberForm->duplicate()) {
            $this->duplicateMemberId = $duplicate->id;
            $this->addError('memberForm.identificationNumber', 'Ya existe un miembro con esta cédula. Puedes seleccionarlo para incorporarlo.');

            return;
        }

        $member = $this->memberForm->save();
        $createMembership->handle($group, $member, [
            'starts_on' => $this->membershipStartsOn,
            'ends_on' => $this->membershipEndsOn,
        ], auth()->user());
        session()->flash('status', $member->full_name.' fue creado y planificado en '.$group->name.'.');
        $this->modal('member-form')->close();
        $this->memberForm->prepareForCreate();
        $this->duplicateMemberId = null;
        $this->isCreatingMember = false;
    }

    public function useDuplicateMember(): void
    {
        $this->ensureInternalUser();
        abort_if($this->duplicateMemberId === null, 404);
        Member::query()->findOrFail($this->duplicateMemberId);

        $this->selectedMemberId = $this->duplicateMemberId;
        $this->duplicateMemberId = null;
        $this->isCreatingMember = false;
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
            'catalogName.required' => 'Escribe el nombre del rango.',
            'catalogName.unique' => 'Ya existe un rango con este nombre.',
        ]);

        $rank = MilitaryRank::query()->create(['name' => $validated['catalogName']]);
        $this->memberForm->militaryRankId = $rank->id;
        $this->modal('catalog-form')->close();
    }

    /**
     * @return array{
     *     groups: LengthAwarePaginator<int, Group>,
     *     selectedGroup: Group|null,
     *     memberCandidates: Collection<int, Member>,
     *     selectedMember: Member|null,
     *     allGroups: Collection<int, Group>,
     *     militaryRanks: Collection<int, MilitaryRank>
     * }
     */
    public function with(): array
    {
        $search = trim($this->search);
        $groups = Group::query()
            ->withCount('memberships')
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);

        $selectedGroup = $this->selectedGroupId === null
            ? null
            : Group::query()
                ->with([
                    'memberships' => fn ($query) => $query
                        ->with(['member.militaryRank:id,name', 'createdBy:id,name'])
                        ->latest('starts_on')
                        ->latest('id'),
                ])
                ->find($this->selectedGroupId);

        $memberCandidates = collect();
        $memberSearch = trim($this->memberSearch);

        if ($memberSearch !== '') {
            $normalizedIdentification = Member::normalizeIdentification($memberSearch);
            $memberCandidates = Member::query()
                ->with(['groupMemberships.group:id,name'])
                ->where(function (Builder $query) use ($memberSearch, $normalizedIdentification): void {
                    $query->where('full_name', 'like', "%{$memberSearch}%");

                    if (preg_match('/\A\d+\z/', $normalizedIdentification) === 1) {
                        $query->orWhere('identification_number', 'like', "%{$normalizedIdentification}%");
                    }
                })
                ->orderBy('full_name')
                ->limit(8)
                ->get();
        }

        return [
            'groups' => $groups,
            'selectedGroup' => $selectedGroup,
            'memberCandidates' => $memberCandidates,
            'selectedMember' => $this->selectedMemberId === null ? null : Member::query()->with(['groupMemberships.group:id,name'])->find($this->selectedMemberId),
            'allGroups' => Group::query()->orderBy('name')->get(['id', 'name']),
            'militaryRanks' => MilitaryRank::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function selectedGroupOrFail(): Group
    {
        abort_if($this->selectedGroupId === null, 404);

        return Group::query()->findOrFail($this->selectedGroupId);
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
                <p class="text-xs font-bold tracking-[0.18em] text-sky-300 uppercase">Organización de alojamiento</p>
                <flux:heading size="xl" class="!text-white">Grupos</flux:heading>
                <p class="max-w-2xl text-sm text-blue-100">Planifica quién pertenece a cada grupo y durante qué fechas, sin perder el historial.</p>
            </div>
            <flux:button variant="primary" icon="plus" wire:click="openCreateGroup" class="!bg-white !text-[#0b1b38]">Nuevo grupo</flux:button>
        </div>
    </header>

    @if (session('status'))
        <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(17rem,0.8fr)_minmax(0,1.7fr)]">
        <section class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
            <div class="border-b border-blue-100 p-4">
                <flux:input wire:model.live.debounce.300ms="search" label="Buscar grupo" placeholder="Nombre del grupo" icon="magnifying-glass" clearable />
            </div>
            <div class="grid gap-2 p-3">
                @forelse ($groups as $group)
                    <button
                        type="button"
                        wire:key="group-{{ $group->id }}"
                        wire:click="selectGroup({{ $group->id }})"
                        @class([
                            'flex w-full items-center justify-between gap-3 rounded-xl border p-4 text-left transition',
                            'border-[#0876ad] bg-blue-50' => $selectedGroupId === $group->id,
                            'border-slate-200 hover:border-blue-300 hover:bg-blue-50/50' => $selectedGroupId !== $group->id,
                        ])
                    >
                        <span class="min-w-0">
                            <span class="block truncate font-bold text-[#0b1b38]">{{ $group->name }}</span>
                            <span class="text-xs text-slate-500">{{ $group->memberships_count }} {{ $group->memberships_count === 1 ? 'vigencia registrada' : 'vigencias registradas' }}</span>
                        </span>
                        <flux:icon.chevron-right class="size-4 shrink-0 text-slate-400" />
                    </button>
                @empty
                    <p class="rounded-xl bg-slate-50 p-6 text-center text-sm text-slate-500">No se encontraron grupos.</p>
                @endforelse
            </div>
            @if ($groups->hasPages())
                <div class="border-t border-slate-100 p-3">{{ $groups->links() }}</div>
            @endif
        </section>

        <section class="overflow-hidden rounded-2xl border border-blue-100 bg-white shadow-sm">
            @if ($selectedGroup)
                <div class="grid gap-4 border-b border-blue-100 p-5 sm:grid-cols-[1fr_auto] sm:items-center">
                    <div>
                        <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Ficha del grupo</p>
                        <flux:heading size="lg" class="mt-1 text-[#0b1b38]">{{ $selectedGroup->name }}</flux:heading>
                        <flux:text>{{ $selectedGroup->memberships->count() }} {{ $selectedGroup->memberships->count() === 1 ? 'período de pertenencia' : 'períodos de pertenencia' }}</flux:text>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <flux:button variant="ghost" icon="pencil-square" wire:click="openEditGroup">Editar</flux:button>
                        <flux:button variant="primary" icon="plus" wire:click="openAddMember" class="!bg-[#0b1b38]">Planificar integrante</flux:button>
                    </div>
                </div>

                <div class="grid gap-3 p-4 md:hidden">
                    @forelse ($selectedGroup->memberships as $membership)
                        <article wire:key="group-mobile-membership-{{ $membership->id }}" class="grid gap-2 rounded-xl border border-slate-200 p-4">
                            <h3 class="font-bold text-[#0b1b38]">{{ $membership->member->full_name }}</h3>
                            <p class="text-sm text-slate-500">{{ $membership->member->identification_number }} · {{ $membership->member->phone }}</p>
                            <p class="text-sm font-semibold text-[#0876ad]">{{ $membership->starts_on->format('d/m/Y') }} — {{ $membership->ends_on?->format('d/m/Y') ?? 'Perpetuo' }}</p>
                            <div class="flex flex-wrap gap-2">
                                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEditMembership({{ $membership->id }})">Editar vigencia</flux:button>
                                <flux:button size="sm" variant="danger" icon="trash" wire:click="openRemoveMembership({{ $membership->id }})">Eliminar del grupo</flux:button>
                            </div>
                        </article>
                    @empty
                        <p class="rounded-xl bg-slate-50 p-8 text-center text-sm text-slate-500">Este grupo todavía no tiene integrantes planificados.</p>
                    @endforelse
                </div>

                <div class="hidden overflow-x-auto md:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-blue-100 bg-blue-50/60 text-xs font-bold tracking-wide text-slate-600 uppercase">
                            <tr>
                                <th class="px-5 py-4">Integrante</th>
                                <th class="px-5 py-4">Cédula</th>
                                <th class="px-5 py-4">Rango</th>
                                <th class="px-5 py-4">Vigencia</th>
                                <th class="px-5 py-4"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($selectedGroup->memberships as $membership)
                                <tr wire:key="group-membership-{{ $membership->id }}">
                                    <td class="px-5 py-4 font-semibold text-[#0b1b38]">{{ $membership->member->full_name }}</td>
                                    <td class="px-5 py-4 text-slate-600">{{ $membership->member->identification_number }}</td>
                                    <td class="px-5 py-4 text-slate-600">{{ $membership->member->militaryRank->name }}</td>
                                    <td class="px-5 py-4 text-slate-600">{{ $membership->starts_on->format('d/m/Y') }} — {{ $membership->ends_on?->format('d/m/Y') ?? 'Perpetuo' }}</td>
                                    <td class="px-5 py-4">
                                        <div class="flex justify-end gap-2">
                                            <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openEditMembership({{ $membership->id }})">Editar</flux:button>
                                            <flux:button size="sm" variant="danger" icon="trash" wire:click="openRemoveMembership({{ $membership->id }})">Eliminar</flux:button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-5 py-12 text-center text-slate-500">Este grupo todavía no tiene integrantes planificados.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @else
                <div class="grid min-h-80 place-items-center p-8 text-center">
                    <div class="grid max-w-sm gap-3">
                        <div class="mx-auto grid size-12 place-items-center rounded-2xl bg-blue-50 text-[#0876ad]"><flux:icon.user-group class="size-6" /></div>
                        <flux:heading size="lg">Selecciona un grupo</flux:heading>
                        <flux:text>Abre su ficha para consultar o planificar la vigencia de sus integrantes.</flux:text>
                    </div>
                </div>
            @endif
        </section>
    </div>

    <flux:modal name="group-form" class="w-full max-w-md" :dismissible="false">
        <form wire:submit="saveGroup" class="grid gap-5">
            <div>
                <flux:heading size="lg">{{ $editingGroupId === null ? 'Nuevo grupo' : 'Editar grupo' }}</flux:heading>
                <flux:text class="mt-1">El nombre debe ser único. Al crearlo continuarás con la composición para estas fechas.</flux:text>
            </div>
            <flux:input wire:model="groupName" label="Nombre del grupo" required autofocus />
            @if ($editingGroupId === null)
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input type="date" wire:model="membershipStartsOn" label="Composición desde" required />
                    <flux:input type="date" wire:model="membershipEndsOn" label="Composición hasta (opcional)" />
                </div>
                <flux:text>Si no indicas una fecha final, la composición se considerará perpetua.</flux:text>
            @endif
            <div class="flex justify-end gap-3">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" class="!bg-[#0b1b38]">Guardar grupo</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="member-form" class="w-full max-w-2xl" :dismissible="false">
        <div class="grid gap-5">
            <div>
                <flux:heading size="lg">Planificar integrante</flux:heading>
                <flux:text class="mt-1">Busca una persona registrada o créala sin salir de este formulario.</flux:text>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="membershipStartsOn" label="Desde" required />
                <flux:input type="date" wire:model="membershipEndsOn" label="Hasta (opcional)" />
            </div>
            <flux:text>Deja la fecha final vacía para registrar una pertenencia perpetua.</flux:text>
            @error('membershipPeriod')<flux:callout variant="danger" icon="exclamation-triangle" heading="No se puede planificar esta persona.">{{ $message }}</flux:callout>@enderror

            @if ($isCreatingMember)
                <form wire:submit="saveMember" class="grid gap-5">
                    <div>
                        <p class="text-xs font-bold tracking-[0.16em] text-[#0876ad] uppercase">Nuevo integrante</p>
                        <flux:heading size="lg" class="mt-1">Crear miembro</flux:heading>
                        <flux:text class="mt-1">La persona se creará y quedará planificada para el período indicado.</flux:text>
                    </div>

                    @if ($duplicateMemberId !== null)
                        <flux:callout variant="warning" icon="exclamation-triangle" heading="Esta cédula ya está registrada.">
                            <flux:button type="button" size="sm" class="mt-3" wire:click="useDuplicateMember">Seleccionar miembro existente</flux:button>
                        </flux:callout>
                    @endif

                    <x-admin.member-form-fields :groups="$allGroups" :military-ranks="$militaryRanks" :allow-group-creation="false" :group-locked="true" />

                    <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-between">
                        <flux:button type="button" variant="ghost" icon="magnifying-glass" wire:click="cancelNewMember">Buscar miembro existente</flux:button>
                        <div class="flex justify-end gap-3">
                            <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                            <flux:button type="submit" variant="primary" icon="check" class="!bg-[#0b1b38]">Crear e incorporar</flux:button>
                        </div>
                    </div>
                </form>
            @else
                <div class="grid gap-5">
                    <flux:input wire:model.live.debounce.300ms="memberSearch" label="Buscar miembro" placeholder="Nombre o cédula" icon="magnifying-glass" autofocus clearable />

                    @if ($memberSearch !== '')
                        <div class="grid max-h-72 gap-2 overflow-y-auto">
                            @forelse ($memberCandidates as $candidate)
                                <button
                                    type="button"
                                    wire:key="candidate-{{ $candidate->id }}"
                                    wire:click="selectExistingMember({{ $candidate->id }})"
                                    @class([
                                        'grid gap-1 rounded-xl border p-3 text-left',
                                        'border-[#0876ad] bg-blue-50' => $selectedMemberId === $candidate->id,
                                        'border-slate-200 hover:border-blue-300' => $selectedMemberId !== $candidate->id,
                                    ])
                                >
                                    <span class="font-semibold text-[#0b1b38]">{{ $candidate->full_name }}</span>
                                    <span class="text-sm text-slate-500">{{ $candidate->identification_number }} · Última planificación: {{ $candidate->groupMemberships->first()?->group?->name ?? 'Ninguna' }}</span>
                                </button>
                            @empty
                                <p class="rounded-xl bg-slate-50 p-5 text-center text-sm text-slate-500">No hay coincidencias. Puedes crear el miembro.</p>
                            @endforelse
                        </div>
                    @endif

                    @if ($selectedMember)
                        <flux:callout icon="information-circle" heading="{{ $selectedMember->full_name }}">
                            El sistema validará que no pertenezca a otro grupo en estas fechas.
                        </flux:callout>
                    @endif

                    <div class="flex flex-col-reverse gap-3 border-t border-slate-100 pt-5 sm:flex-row sm:justify-between">
                        <flux:button type="button" variant="ghost" icon="plus" wire:click="openCreateMemberForGroup">Crear nuevo miembro</flux:button>
                        <div class="flex justify-end gap-3">
                            <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                            <flux:button type="button" variant="primary" wire:click="assignSelectedMember" :disabled="$selectedMemberId === null" class="!bg-[#0b1b38]">Planificar</flux:button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </flux:modal>

    <flux:modal name="membership-period-form" class="w-full max-w-md" :dismissible="false">
        <form wire:submit="saveMembershipPeriod" class="grid gap-5">
            <div>
                <flux:heading size="lg">Editar vigencia</flux:heading>
                <flux:text class="mt-2">No podrás dejar fuera de este período un operativo activo al que la persona ya esté asignada.</flux:text>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input type="date" wire:model="membershipStartsOn" label="Desde" required />
                <flux:input type="date" wire:model="membershipEndsOn" label="Hasta (opcional)" />
            </div>
            <flux:text>Deja la fecha final vacía para mantener la pertenencia de forma perpetua.</flux:text>
            @error('membershipPeriod')<flux:callout variant="danger" icon="exclamation-triangle" heading="No se puede actualizar la vigencia.">{{ $message }}</flux:callout>@enderror
            <div class="flex justify-end gap-3">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" class="!bg-[#0b1b38]">Guardar vigencia</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="remove-membership" class="w-full max-w-md" :dismissible="false">
        <form wire:submit="removeMembership" class="grid gap-5">
            <div>
                <flux:heading size="lg">Eliminar integrante del grupo</flux:heading>
                <flux:text class="mt-2">Se eliminará la vigencia de {{ $removingMemberName }} en este grupo. Esta acción no elimina su ficha de miembro.</flux:text>
            </div>
            @error('membershipRemoval')
                <flux:callout variant="danger" icon="exclamation-triangle" heading="No se puede eliminar esta pertenencia.">{{ $message }}</flux:callout>
            @enderror
            <div class="flex justify-end gap-3">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="danger" icon="trash">Eliminar del grupo</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="catalog-form" class="w-full max-w-md" :dismissible="false">
        <form wire:submit="saveCatalog" class="grid gap-5">
            <div>
                <flux:heading size="lg">Nuevo rango</flux:heading>
                <flux:text class="mt-1">Al guardar quedará seleccionado en la ficha del miembro.</flux:text>
            </div>
            <flux:input wire:model="catalogName" label="Nombre del rango" required autofocus />
            <div class="flex justify-end gap-3">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary" class="!bg-[#0b1b38]">Crear y seleccionar</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
