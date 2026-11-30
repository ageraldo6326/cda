@props(['compact' => false])

<button
    type="button"
    role="switch"
    x-data
    x-on:click="$flux.dark = ! $flux.dark"
    x-bind:aria-checked="$flux.dark.toString()"
    x-bind:aria-label="$flux.dark ? 'Activar modo claro' : 'Activar modo oscuro'"
    x-bind:title="$flux.dark ? 'Activar modo claro' : 'Activar modo oscuro'"
    {{ $attributes->class([
        'group inline-flex min-h-11 items-center justify-center gap-2.5 rounded-2xl border-2 border-slate-300 bg-slate-50 px-2.5 py-1.5 text-sm font-semibold text-[#0b1b38] shadow-sm transition duration-200 hover:border-[#0876ad] hover:bg-white hover:shadow-md active:scale-[0.98] focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[#0876ad] dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:shadow-black/20 dark:hover:border-cyan-300 dark:hover:bg-slate-700 dark:focus-visible:outline-cyan-300',
        'size-11 px-0 py-0' => $compact,
    ]) }}
>
    <span
        class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-blue-100 text-[#075f8c] transition-colors group-hover:bg-blue-200 dark:bg-slate-700 dark:text-cyan-200 dark:group-hover:bg-slate-600"
        aria-hidden="true"
    >
        <flux:icon.moon x-show="! $flux.dark" class="size-4.5" />
        <flux:icon.sun x-show="$flux.dark" x-cloak class="size-4.5 text-amber-300" />
    </span>

    @unless ($compact)
        <span class="min-w-0 flex-1 text-left leading-tight">
            <span class="block whitespace-nowrap" x-text="$flux.dark ? 'Modo claro' : 'Modo oscuro'">Modo oscuro</span>
            <span
                class="mt-0.5 hidden text-[11px] font-medium text-slate-600 sm:block dark:text-slate-300"
                x-text="$flux.dark ? 'Cambiar a fondo claro' : 'Cambiar a fondo oscuro'"
            >Cambiar a fondo oscuro</span>
        </span>

        <span
            class="relative h-6 w-11 shrink-0 rounded-full bg-slate-400 shadow-inner transition-colors duration-200"
            x-bind:class="$flux.dark ? '!bg-cyan-500' : ''"
            aria-hidden="true"
        >
            <span
                class="absolute left-0.5 top-0.5 size-5 rounded-full bg-white shadow-md ring-1 ring-slate-900/10 transition-transform duration-200 dark:bg-slate-950 dark:ring-white/20"
                x-bind:class="$flux.dark ? 'translate-x-5' : 'translate-x-0'"
            ></span>
        </span>
    @endunless
</button>
