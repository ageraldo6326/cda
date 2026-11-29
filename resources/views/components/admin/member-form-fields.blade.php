@props([
    'groups' => [],
    'militaryRanks',
    'allowGroupCreation' => true,
    'groupLocked' => false,
    'showGroup' => true,
])

<div class="grid gap-5 sm:grid-cols-2">
    <flux:input
        wire:model="memberForm.fullName"
        label="Nombre completo"
        class="sm:col-span-2"
        required
        autocomplete="name"
        placeholder="Nombre y apellidos"
    />

    <flux:input
        wire:model="memberForm.identificationNumber"
        label="Cédula"
        required
        inputmode="numeric"
        placeholder="001-1234567-8"
        description="Se guardará sin espacios ni guiones."
    />

    <flux:input
        wire:model="memberForm.phone"
        label="Teléfono"
        required
        type="tel"
        autocomplete="tel"
        placeholder="(809) 555-0100"
    />

    <div @class(['grid gap-2', 'sm:col-span-2' => ! $showGroup])>
        <flux:select wire:model="memberForm.militaryRankId" label="Rango militar" required>
            <flux:select.option value="">Selecciona un rango</flux:select.option>
            @foreach ($militaryRanks as $militaryRank)
                <flux:select.option :value="$militaryRank->id" wire:key="member-rank-{{ $militaryRank->id }}">
                    {{ $militaryRank->name }}
                </flux:select.option>
            @endforeach
        </flux:select>

        <flux:button type="button" size="sm" variant="ghost" icon="plus" wire:click="openCatalog('rank')" class="w-fit">
            Nuevo rango
        </flux:button>
    </div>

    @if ($showGroup)
        <div class="grid gap-2">
            <flux:select wire:model="memberForm.groupId" label="Grupo" required :disabled="$groupLocked">
                <flux:select.option value="">Selecciona un grupo</flux:select.option>
                @foreach ($groups as $group)
                    <flux:select.option :value="$group->id" wire:key="member-group-{{ $group->id }}">
                        {{ $group->name }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            @if ($allowGroupCreation)
                <flux:button type="button" size="sm" variant="ghost" icon="plus" wire:click="openCatalog('group')" class="w-fit">
                    Nuevo grupo
                </flux:button>
            @else
                <p class="text-xs text-slate-500">El grupo queda fijado por esta ficha.</p>
            @endif
        </div>
    @endif
</div>
