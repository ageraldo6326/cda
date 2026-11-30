@props(['compact' => false])

<button
    type="button"
    role="switch"
    x-data="{ darkMode: document.documentElement.classList.contains('dark') }"
    x-init="darkMode = document.documentElement.classList.contains('dark')"
    x-on:click="darkMode = ! darkMode; $flux.appearance = darkMode ? 'dark' : 'light'"
    x-bind:aria-checked="darkMode.toString()"
    x-bind:aria-label="darkMode ? 'Activar modo claro' : 'Activar modo oscuro'"
    x-bind:title="darkMode ? 'Activar modo claro' : 'Activar modo oscuro'"
    {{ $attributes->class([
        'inline-flex h-10 items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-800 shadow-sm transition hover:border-[#0876ad] hover:bg-blue-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0876ad] dark:border-slate-600 dark:bg-slate-900 dark:text-slate-100 dark:hover:border-cyan-400 dark:hover:bg-slate-800',
        'w-10 px-0' => $compact,
    ]) }}
>
    <flux:icon.moon x-show="! darkMode" class="size-5 text-[#0876ad] dark:text-cyan-300" aria-hidden="true" />
    <flux:icon.sun x-show="darkMode" x-cloak class="size-5 text-amber-500" aria-hidden="true" />

    @unless ($compact)
        <span>Modo oscuro</span>
        <span
            class="relative h-5 w-9 rounded-full bg-slate-300 transition-colors dark:bg-slate-600"
            x-bind:class="darkMode ? '!bg-[#0876ad] dark:!bg-cyan-500' : ''"
            aria-hidden="true"
        >
            <span
                class="absolute left-0.5 top-0.5 size-4 rounded-full bg-white shadow-sm transition-transform"
                x-bind:class="darkMode ? 'translate-x-4' : 'translate-x-0'"
            ></span>
        </span>
    @endunless
</button>
