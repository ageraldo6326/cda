<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-[#f4f7ff] antialiased text-[#0b1b38]">
        <div class="relative flex min-h-svh items-center justify-center overflow-hidden p-5 sm:p-8">
            <div class="absolute inset-x-0 top-0 h-72 bg-linear-to-b from-[#dceaff] to-transparent"></div>
            <div class="absolute -top-16 -right-16 size-56 rounded-full border-[28px] border-white/50"></div>
            <div class="absolute -bottom-24 -left-24 size-64 rounded-full bg-[#dceaff]/60"></div>
            <div class="relative flex w-full max-w-md flex-col gap-5 rounded-3xl border border-white bg-white/95 p-6 shadow-xl shadow-blue-950/10 sm:p-8">
                <div class="flex flex-col gap-6">
                    {{ $slot }}
                </div>
            </div>
        </div>
        @fluxScripts
    </body>
</html>
