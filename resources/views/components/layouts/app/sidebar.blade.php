<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="admin-shell min-h-screen bg-[#e8eef8] text-[#0b1b38] dark:bg-slate-950 dark:text-slate-100">
        <flux:sidebar sticky stashable class="border-r border-slate-300 !bg-white text-slate-900 max-lg:shadow-2xl max-lg:shadow-slate-950/35 dark:border-slate-600 dark:!bg-[#0b1220] dark:text-white">
            <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

            <a href="{{ route('admin.dashboard') }}" class="mr-5 flex items-center gap-2" wire:navigate>
                <x-app-logo />
            </a>

            <flux:navlist variant="outline">
                <flux:navlist.group heading="General" class="grid">
                    <flux:navlist.item icon="home" :href="route('admin.dashboard')" :current="request()->routeIs('admin.dashboard')" wire:navigate>Inicio</flux:navlist.item>
                    <flux:navlist.item icon="clipboard-document-list" :href="route('admin.agenda.index')" :current="request()->routeIs('admin.agenda.*')" wire:navigate>Dashboard</flux:navlist.item>
                    <flux:navlist.item icon="document-text" :href="route('admin.reports.operations')" :current="request()->routeIs('admin.reports.*')" wire:navigate>Reportes</flux:navlist.item>
                </flux:navlist.group>

                <flux:navlist.group heading="Operativos" class="mt-4 grid">
                    <flux:navlist.item icon="user-group" :href="route('admin.operations.index')" :current="request()->routeIs('admin.operations.index')" wire:navigate>Operativos</flux:navlist.item>
                    <flux:navlist.item icon="building-office-2" :href="route('admin.lodgings.index')" :current="request()->routeIs('admin.lodgings.*')" wire:navigate>Alojamientos</flux:navlist.item>
                    <flux:navlist.item icon="users" :href="route('admin.operations.assignments')" :current="request()->routeIs('admin.operations.assignments')" wire:navigate>Asignar grupos</flux:navlist.item>
                    <flux:navlist.item icon="check-circle" :href="route('admin.operations.attendance.index')" :current="request()->routeIs('admin.operations.attendance*')" wire:navigate>Check in - Check out</flux:navlist.item>
                </flux:navlist.group>

                <flux:navlist.group heading="Catálogos" class="mt-4 grid">
                    <flux:navlist.item icon="user-group" :href="route('admin.groups.index')" :current="request()->routeIs('admin.groups.*')" wire:navigate>Grupos</flux:navlist.item>
                    <flux:navlist.item icon="identification" :href="route('admin.members.index')" :current="request()->routeIs('admin.members.*')" wire:navigate>Miembros</flux:navlist.item>
                </flux:navlist.group>

                @if (auth()->user()->isSuperAdministrator())
                    <flux:navlist.group heading="Administración" class="mt-4 grid">
                        <flux:navlist.item icon="users" :href="route('admin.users.index')" :current="request()->routeIs('admin.users.*')" wire:navigate>Usuarios</flux:navlist.item>
                        <flux:navlist.item icon="shield-check" :href="route('admin.audit-logs.index')" :current="request()->routeIs('admin.audit-logs.*')" wire:navigate>Auditoría</flux:navlist.item>
                    </flux:navlist.group>
                @endif
            </flux:navlist>

            <flux:spacer />

            <!-- Desktop User Menu -->
            <div class="grid gap-3 border-t border-slate-300 pt-4 dark:border-slate-600">
                <flux:dropdown position="bottom" align="start">
                    <flux:profile
                        class="min-w-0 border border-transparent px-1.5 py-1.5 hover:border-slate-300 dark:hover:border-slate-600"
                        :name="auth()->user()->name"
                        :initials="auth()->user()->initials()"
                        icon-trailing="chevrons-up-down"
                    />

                    <flux:menu class="w-[220px]">
                        <flux:menu.radio.group>
                            <div class="p-0 text-sm font-normal">
                                <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                    <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                        <span
                                            class="flex h-full w-full items-center justify-center rounded-lg bg-slate-200 text-slate-950 dark:bg-slate-700 dark:text-white"
                                        >
                                            {{ auth()->user()->initials() }}
                                        </span>
                                    </span>

                                    <div class="grid flex-1 text-left text-sm leading-tight">
                                        <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                        <span class="truncate text-xs">{{ auth()->user()->role->label() }}</span>
                                    </div>
                                </div>
                            </div>
                        </flux:menu.radio.group>

                        <flux:menu.separator />

                        <form method="POST" action="{{ route('admin.logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                                Cerrar sesión
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>

                <x-appearance-toggle class="w-full" />
            </div>
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="border-b border-blue-200 bg-white lg:hidden dark:border-slate-700 dark:bg-slate-900">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <x-appearance-toggle class="mr-1 max-w-[12rem] sm:mr-2 sm:max-w-[15rem]" />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                                <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                                    <span
                                        class="flex h-full w-full items-center justify-center rounded-lg bg-slate-200 text-slate-950 dark:bg-slate-700 dark:text-white"
                                    >
                                        {{ auth()->user()->initials() }}
                                    </span>
                                </span>

                                <div class="grid flex-1 text-left text-sm leading-tight">
                                    <span class="truncate font-semibold">{{ auth()->user()->name }}</span>
                                    <span class="truncate text-xs">{{ auth()->user()->role->label() }}</span>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('admin.logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                            Cerrar sesión
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        <x-session-expired-modal />

        @fluxScripts
    </body>
</html>
