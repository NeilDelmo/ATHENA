<button
    id="research-assistant-launcher"
    x-cloak
    x-show="!$store.researchAssistant.workspaceOpen"
    type="button"
    @click="$store.researchAssistant.toggleDrawer($event.currentTarget)"
    :aria-expanded="$store.researchAssistant.drawerOpen"
    :aria-label="$store.researchAssistant.drawerOpen ? 'Close Athena AI research assistant' : 'Open Athena AI research assistant'"
    aria-controls="research-assistant-panel"
    aria-label="Open Athena AI research assistant"
    class="group fixed bottom-[calc(1rem+env(safe-area-inset-bottom))] right-[calc(1rem+env(safe-area-inset-right))] z-[71] inline-flex h-14 w-14 items-center justify-center rounded-full bg-brand enabled:!bg-brand enabled:hover:!bg-[#590013] text-white shadow-lg shadow-gray-950/20 transition hover:bg-[#590013] hover:shadow-xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-4 dark:focus-visible:ring-offset-slate-950 sm:bottom-[calc(1.5rem+env(safe-area-inset-bottom))] sm:right-[calc(1.5rem+env(safe-area-inset-right))] print:hidden"
>
    <span x-show="!$store.researchAssistant.drawerOpen" class="pointer-events-none absolute right-full mr-3 whitespace-nowrap rounded-lg bg-gray-900 px-3 py-2 text-xs font-semibold text-white opacity-0 shadow-lg transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 dark:bg-slate-700" aria-hidden="true">Ask ATHENA</span>
    <svg x-show="!$store.researchAssistant.drawerOpen" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M21 11.5c0 4.7-4 8.5-9 8.5a9.6 9.6 0 0 1-4-.9L3 21l1.4-5A8.1 8.1 0 0 1 3 11.5C3 6.8 7 3 12 3s9 3.8 9 8.5ZM8 10h8m-8 4h5" />
    </svg>
    <svg x-show="$store.researchAssistant.drawerOpen" class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />
    </svg>
</button>

<div
    x-cloak
    x-show="$store.researchAssistant.drawerOpen"
    @keydown.escape.window="if ($store.researchAssistant.drawerOpen && !$store.researchAssistant.sourcePreviewOpen && !$event.defaultPrevented) $store.researchAssistant.closeDrawer()"
    class="athena-readable pointer-events-none fixed inset-0 z-[70] print:hidden"
>
    <aside
        id="research-assistant-panel"
        x-show="$store.researchAssistant.drawerOpen"
        x-transition:enter="transition ease-out duration-200 motion-reduce:transition-none"
        x-transition:enter-start="opacity-0 translate-y-4 scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition ease-in duration-150 motion-reduce:transition-none"
        x-transition:leave-start="opacity-100 translate-y-0 scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 scale-95"
        role="dialog"
        aria-labelledby="research-assistant-drawer-title"
        class="athena-chat-panel pointer-events-auto absolute bottom-[calc(5.25rem+env(safe-area-inset-bottom))] left-[calc(1rem+env(safe-area-inset-left))] right-[calc(1rem+env(safe-area-inset-right))] flex h-[46rem] max-h-[calc(100dvh-6.25rem-env(safe-area-inset-top)-env(safe-area-inset-bottom))] origin-bottom-right flex-col overflow-hidden rounded-[1.25rem] border border-slate-200 bg-white shadow-2xl shadow-slate-950/15 dark:border-slate-700 dark:bg-slate-900 sm:bottom-[calc(5.75rem+env(safe-area-inset-bottom))] sm:left-auto sm:right-[calc(1.5rem+env(safe-area-inset-right))] sm:max-h-[calc(100dvh-7.25rem-env(safe-area-inset-top)-env(safe-area-inset-bottom))] sm:w-[33rem]"
    >
        <header class="relative flex min-h-16 shrink-0 items-center justify-between border-b border-slate-200 px-3 dark:border-slate-800 sm:px-5">
            <div class="flex min-w-0 items-center gap-3">
                <span class="athena-chat-mark" aria-hidden="true">A</span>
                <div class="min-w-0">
                    <h2 id="research-assistant-drawer-title" class="truncate text-base font-semibold tracking-tight text-slate-900 dark:text-white">Athena</h2>
                    <p class="hidden text-xs text-slate-500 dark:text-slate-400 sm:block">Research assistant</p>
                </div>
            </div>
            <div class="flex items-center gap-1">
                <x-research-assistant-menu id="drawer" />

                <button x-show="!$store.researchAssistant.workspaceOpen" type="button" @click="$store.researchAssistant.openWorkspace()" class="inline-flex h-11 w-11 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-red-500 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="Expand to full workspace" title="Expand to full workspace">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3m8 0h3a2 2 0 0 0 2-2v-3" /></svg>
                </button>

                <button type="button" @click="$store.researchAssistant.closeDrawer()" class="inline-flex h-11 w-11 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-red-500 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="Close research assistant">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M6 6l12 12M18 6 6 18" /></svg>
                </button>
            </div>
        </header>

        <x-research-assistant-thread>
            <x-research-assistant-proposal-help compact />
            <x-research-assistant-welcome compact />
        </x-research-assistant-thread>

        <footer class="shrink-0 bg-white px-3 pb-[max(.75rem,env(safe-area-inset-bottom))] pt-2 dark:bg-slate-900 sm:px-5 sm:pb-4">
            <div x-show="$store.researchAssistant.error" x-cloak role="alert" class="mb-3 flex flex-wrap items-start justify-between gap-3 rounded-2xl border border-red-600 bg-gray-50 px-4 py-3 text-xs text-red-800 dark:border-red-500 dark:bg-slate-800 dark:text-red-200">
                <div><p class="font-semibold" x-text="$store.researchAssistant.errorTitle || 'Athena needs attention'"></p><p class="mt-1 leading-5" x-text="$store.researchAssistant.error"></p></div>
                <button type="button" @click="$store.researchAssistant.retry()" :disabled="$store.researchAssistant.isLoading || $store.researchAssistant.retryAfter > 0" class="secondary-action" x-text="$store.researchAssistant.errorTitle === 'Chat is full' ? 'New chat' : ($store.researchAssistant.retryAfter > 0 ? `Retry in ${$store.researchAssistant.retryAfter}s` : 'Retry')"></button>
            </div>

            <div x-show="$store.researchAssistant.hasPaperContext()" x-cloak class="mb-2 px-1 text-sm leading-6 text-gray-600 dark:text-slate-300">
                <span class="break-words" x-text="$store.researchAssistant.paperContextLabel()"></span>
            </div>

            <x-research-assistant-composer id="drawer" input-id="research-assistant-drawer-message" />
            <p class="mt-2 text-center text-xs text-slate-600 dark:text-slate-400">Check important answers against the original source.</p>
        </footer>
    </aside>
</div>
