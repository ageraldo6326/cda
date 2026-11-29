<x-layouts.app>
    <div class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6">
        @if (session('status'))
            <flux:callout variant="success" icon="check-circle" heading="{{ session('status') }}" />
        @endif

        <section class="overflow-hidden rounded-3xl bg-[#0b1b38] p-6 text-white shadow-lg shadow-blue-950/15 sm:p-8">
            <div class="flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                <div class="grid gap-3">
                    <div class="flex items-center gap-2 text-sm font-semibold text-cyan-200">
                        <span class="size-2 rounded-full bg-emerald-400"></span>
                        Sesión interna activa
                    </div>
                    <div>
                        <p class="text-sm text-slate-300">Bienvenido al Control de Asistencia</p>
                        <h1 class="mt-1 text-2xl font-bold sm:text-3xl">{{ auth()->user()->name }}</h1>
                    </div>
                    <p class="max-w-2xl text-sm leading-6 text-slate-300">Desde aquí tendrás acceso a los módulos operativos habilitados para tu rol.</p>
                </div>

                <span class="w-fit rounded-lg bg-white/10 px-3 py-2 text-xs font-bold tracking-wide text-cyan-100 uppercase ring-1 ring-white/15">
                    {{ auth()->user()->role->label() }}
                </span>
            </div>
        </section>

        <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @if (auth()->user()->isSuperAdministrator())
                <a href="{{ route('admin.users.index') }}" wire:navigate class="group rounded-2xl border border-blue-100 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md">
                    <div class="flex items-start justify-between gap-4">
                        <span class="flex size-11 items-center justify-center rounded-xl bg-blue-100 text-[#0876ad]">
                            <flux:icon.users class="size-6" />
                        </span>
                        <flux:icon.arrow-up-right class="size-5 text-slate-400 transition group-hover:text-[#0876ad]" />
                    </div>
                    <h2 class="mt-5 text-lg font-bold text-[#0b1b38]">Usuarios administrativos</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-500">Crea cuentas internas, asigna roles y controla su acceso.</p>
                </a>
            @endif

            <a href="{{ route('admin.agenda.index') }}" wire:navigate class="group rounded-2xl border border-blue-100 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md">
                <span class="flex size-11 items-center justify-center rounded-xl bg-blue-100 text-[#0876ad]">
                    <flux:icon.calendar-days class="size-6" />
                </span>
                <h2 class="mt-5 text-lg font-bold text-[#0b1b38]">Dashboard operativo</h2>
                <p class="mt-1 text-sm leading-6 text-slate-500">Monitorea lo solicitado, los check-in y las diferencias de asistencia por grupo.</p>
                <span class="mt-4 inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700">Disponible</span>
            </a>

            <a href="{{ route('admin.operations.index') }}" wire:navigate class="group rounded-2xl border border-blue-100 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:border-blue-300 hover:shadow-md">
                <span class="flex size-11 items-center justify-center rounded-xl bg-cyan-100 text-cyan-700">
                    <flux:icon.clipboard-document-check class="size-6" />
                </span>
                <h2 class="mt-5 text-lg font-bold text-[#0b1b38]">Asistencia a operativos</h2>
                <p class="mt-1 text-sm leading-6 text-slate-500">Controla entradas, salidas, retornos e inasistencias sin depender del hospedaje.</p>
                <span class="mt-4 inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700">Disponible</span>
            </a>

            <div class="rounded-2xl border border-blue-100 bg-white p-5 shadow-sm">
                <span class="flex size-11 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700">
                    <flux:icon.shield-check class="size-6" />
                </span>
                <h2 class="mt-5 text-lg font-bold text-[#0b1b38]">Acceso protegido</h2>
                <p class="mt-1 text-sm leading-6 text-slate-500">Tu cuenta está activa y las solicitudes se verifican según tu rol.</p>
                <span class="mt-4 inline-flex rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700">Cuenta activa</span>
            </div>
        </section>

        @if (auth()->user()->isSuperAdministrator())
            <section class="rounded-2xl border border-blue-100 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="max-w-2xl">
                        <h2 class="text-lg font-bold text-[#0b1b38]">Datos de demostración</h2>
                        <p class="mt-1 text-sm leading-6 text-slate-500">Carga un conjunto identificado de grupos, miembros, operativos, asistencias y alojamientos para probar el sistema. La limpieza elimina únicamente ese conjunto y conserva todos los usuarios administrativos.</p>
                    </div>

                    <div class="flex flex-col gap-3 sm:flex-row">
                        <form method="POST" action="{{ route('admin.demo-data.store') }}">
                            @csrf
                            <flux:button type="submit" variant="primary" class="w-full sm:w-auto">
                                Cargar datos de prueba
                            </flux:button>
                        </form>

                        <form method="POST" action="{{ route('admin.demo-data.destroy') }}" onsubmit="return confirm('¿Eliminar todos los datos de demostración? Los usuarios administrativos se conservarán.');">
                            @csrf
                            @method('DELETE')
                            <flux:button type="submit" variant="danger" class="w-full sm:w-auto">
                                Limpiar datos de prueba
                            </flux:button>
                        </form>
                    </div>
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
