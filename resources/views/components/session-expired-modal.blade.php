<div
    class="contents"
    data-session-expiration
    data-session-lifetime-minutes="{{ config('session.lifetime') }}"
    data-login-url="{{ route('admin.login') }}"
>
    <flux:modal
        name="session-expired"
        class="w-[calc(100%-2rem)] max-w-xl overflow-hidden !rounded-2xl !border-4 !border-[#3157ad] !bg-white !p-0 dark:!border-cyan-500 dark:!bg-slate-900"
        :closable="false"
        aria-labelledby="session-expired-title"
        aria-describedby="session-expired-description"
    >
        <div class="flex items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 sm:px-6 dark:border-slate-700">
            <flux:heading id="session-expired-title" size="xl" class="!text-[#2442a3] dark:!text-cyan-300">
                La sesión expiró
            </flux:heading>

            <flux:modal.close>
                <flux:button
                    type="button"
                    variant="ghost"
                    icon="x-mark"
                    size="sm"
                    aria-label="Cerrar aviso de sesión expirada"
                    class="text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white"
                />
            </flux:modal.close>
        </div>

        <div class="px-5 py-6 sm:px-6">
            <flux:text id="session-expired-description" class="text-base leading-7 text-slate-600 dark:text-slate-300">
                Su sesión ha excedido el tiempo límite. Por favor, acceda de nuevo.
            </flux:text>
        </div>

        <div class="flex flex-col-reverse gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:flex-row sm:justify-end sm:px-6 dark:border-slate-700 dark:bg-slate-800/60">
            <flux:modal.close class="w-full sm:w-auto">
                <flux:button type="button" variant="danger" class="w-full sm:w-auto">
                    Cancelar
                </flux:button>
            </flux:modal.close>

            <flux:button
                :href="route('admin.login')"
                variant="primary"
                class="w-full !bg-[#2442a3] hover:!bg-[#1c347f] sm:w-auto dark:!bg-cyan-600 dark:hover:!bg-cyan-500"
            >
                Autenticarse nuevamente
            </flux:button>
        </div>
    </flux:modal>
</div>
