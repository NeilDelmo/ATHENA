<section
    id="athena-assistant-workspace"
    class="athena-readable flex h-full min-h-0 w-full overflow-hidden bg-white dark:bg-slate-900"
    x-data="{ historyVisible: true }"
    aria-labelledby="assistant-heading"
    role="dialog"
    aria-modal="true"
    x-trap.inert.noreturn="$store.researchAssistant.workspaceOpen && !$store.researchAssistant.sourcePreviewOpen"
    @keydown.escape.prevent="$store.researchAssistant.closeWorkspace()"
    data-assistant-workspace
>
    <aside id="assistant-history-sidebar" x-show="historyVisible" class="hidden w-[17rem] shrink-0 flex-col border-r border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-900 lg:flex" data-assistant-history-sidebar>
        <div class="p-4">
            <div class="flex items-center gap-3 px-1 py-2">
                <span class="athena-chat-mark" aria-hidden="true">A</span>
                <div>
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">Athena</p>
                </div>
            </div>

            <button type="button" @click="$store.researchAssistant.newConversation()" class="mt-3 flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-brand enabled:!bg-brand enabled:hover:!bg-[#590013] px-3 py-3 text-sm font-medium text-white transition hover:bg-[#590013] focus:outline-none focus:ring-2 focus:ring-brand">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                New chat
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto p-4">
            <div class="flex items-center justify-between gap-2 px-2">
                <p class="text-xs font-medium text-gray-500">Chat history</p>
                <span class="text-xs font-semibold text-gray-500" x-text="$store.researchAssistant.history.length ? `${$store.researchAssistant.history.length} ${$store.researchAssistant.history.length === 1 ? 'chat' : 'chats'}` : ''"></span>
            </div>

            <button type="button" @click="$store.researchAssistant.openHistorySearch()" class="mt-3 flex min-h-11 w-full items-center gap-2 whitespace-nowrap rounded-lg px-2 text-left text-xs font-medium text-slate-600 transition hover:bg-slate-200 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white">
                <svg class="h-4 w-4 shrink-0 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z" /></svg>
                Search history
                <kbd class="ml-auto shrink-0 whitespace-nowrap rounded border border-slate-300 px-1.5 py-0.5 text-xs font-medium text-slate-500 dark:border-slate-600 dark:text-slate-400">Ctrl K</kbd>
            </button>

            <div class="mt-3 space-y-1">
                <template x-for="conversation in $store.researchAssistant.history" :key="conversation.id">
                    <button type="button" @click="$store.researchAssistant.openConversation(conversation.id)" :aria-current="Number($store.researchAssistant.currentConversationId) === Number(conversation.id) ? 'true' : null" :class="Number($store.researchAssistant.currentConversationId) === Number(conversation.id) ? 'bg-slate-200 text-slate-950 dark:bg-slate-800 dark:text-white' : 'text-slate-700 hover:bg-slate-200 dark:text-slate-200 dark:hover:bg-slate-800'" class="w-full rounded-lg px-3 py-2.5 text-left transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                        <span class="block truncate text-xs font-medium" x-text="conversation.title"></span>
                        <span class="mt-1 block text-xs font-normal text-slate-600 dark:text-slate-400" x-text="$store.researchAssistant.formatHistoryDate(conversation.updated_at)"></span>
                    </button>
                </template>
                <p x-show="$store.researchAssistant.historyLoading" role="status" class="px-2 py-6 text-center text-xs leading-5 text-gray-500 dark:text-slate-400">Loading saved chats…</p>
                <div x-show="$store.researchAssistant.historyLoadError" class="px-2 py-4 text-center">
                    <p class="text-xs text-gray-500 dark:text-slate-400" x-text="$store.researchAssistant.historyLoadError"></p>
                    <button type="button" @click="$store.researchAssistant.loadHistory()" class="mt-3 rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200">Retry loading history</button>
                </div>
                <p x-show="!$store.researchAssistant.historyLoading && !$store.researchAssistant.historyLoadError && !$store.researchAssistant.history.length" class="px-2 py-6 text-center text-xs leading-5 text-gray-500 dark:text-slate-400">Your saved chats will appear here.</p>
            </div>

            <div x-show="$store.researchAssistant.hasPaperContext()" x-cloak class="mt-6 text-sm leading-6 text-slate-600 dark:text-slate-300">
                <p class="mt-1 font-semibold leading-4" x-text="$store.researchAssistant.paperContextLabel()"></p>
            </div>

        </div>
    </aside>

    <div class="flex min-h-0 min-w-0 flex-1 flex-col bg-white dark:bg-slate-900">
        <header class="relative flex min-h-16 shrink-0 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6 dark:border-slate-700 dark:bg-slate-900" data-assistant-header>
            <div class="flex min-w-0 items-center gap-3">
                <button type="button" @click="historyVisible = !historyVisible" :aria-expanded="historyVisible" aria-controls="assistant-history-sidebar" aria-label="Toggle chat history" title="Toggle chat history" class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-700 hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800 lg:inline-flex" data-assistant-history-toggle>
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16" /></svg>
                </button>
                <span class="athena-chat-mark lg:!hidden" aria-hidden="true">A</span>
                <div class="min-w-0">
                    <h3 id="assistant-heading" class="truncate text-base font-semibold tracking-tight text-slate-900 dark:text-white"><span class="hidden sm:inline">Research assistant</span><span class="sm:hidden">Athena</span></h3>
                </div>
            </div>
            <div class="flex items-center gap-1">
                <x-research-assistant-menu id="workspace" />

                <button type="button" @click="$store.researchAssistant.newConversation()" aria-label="Start a new chat" :class="historyVisible ? 'lg:hidden' : ''" class="inline-flex h-11 items-center gap-2 rounded-lg bg-brand enabled:!bg-brand enabled:hover:!bg-[#590013] px-3 text-xs font-medium text-white hover:bg-[#590013]">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                    <span class="hidden sm:inline">New chat</span>
                </button>
                <button type="button" @click="$store.researchAssistant.collapseWorkspace()" class="inline-flex h-11 w-11 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-brand dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="Collapse to side panel" title="Collapse to side panel">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3m8 0h3a2 2 0 0 0 2-2v-3" /></svg>
                </button>
                <button type="button" @click="$store.researchAssistant.closeWorkspace()" class="inline-flex h-11 w-11 items-center justify-center rounded-xl text-gray-500 hover:bg-gray-100 hover:text-gray-900 focus:outline-none focus:ring-2 focus:ring-brand dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white" aria-label="Back to Research Support" title="Back to Research Support">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" /></svg>
                </button>
            </div>
        </header>

        <x-research-assistant-thread>
            <x-research-assistant-proposal-help />
            <x-research-assistant-welcome />
        </x-research-assistant-thread>

        <footer class="shrink-0 bg-white px-4 pb-[max(.75rem,env(safe-area-inset-bottom))] pt-2 dark:bg-slate-900 sm:px-6">
            <div class="mx-auto max-w-3xl">
                <div x-show="$store.researchAssistant.error" x-cloak role="alert" class="mb-3 flex items-start justify-between gap-3 rounded-lg border border-red-600 bg-gray-50 px-4 py-3 text-xs text-red-800 dark:border-red-500 dark:bg-slate-800 dark:text-red-200">
                    <div><p class="font-semibold" x-text="$store.researchAssistant.errorTitle || 'Athena needs attention'"></p><p class="mt-1 leading-5" x-text="$store.researchAssistant.error"></p></div>
                    <button type="button" @click="$store.researchAssistant.retry()" :disabled="$store.researchAssistant.isLoading || $store.researchAssistant.retryAfter > 0" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg border border-red-700 bg-brand enabled:!bg-brand enabled:hover:!bg-[#590013] px-3 py-2 font-medium text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 disabled:opacity-50 dark:border-red-400" x-text="$store.researchAssistant.errorTitle === 'Chat is full' ? 'New chat' : ($store.researchAssistant.retryAfter > 0 ? `Retry in ${$store.researchAssistant.retryAfter}s` : 'Retry')"></button>
                </div>

                <div x-show="$store.researchAssistant.hasPaperContext()" x-cloak class="mb-2 px-1 text-sm leading-6 text-slate-600 dark:text-slate-300 lg:hidden">
                    <span class="break-words" x-text="$store.researchAssistant.paperContextLabel()"></span>
                </div>

                <x-research-assistant-composer id="workspace" input-id="research-assistant-message" />
                <p class="mt-2 text-center text-xs leading-4 text-slate-600 dark:text-slate-400">Check important answers against the original source.<span class="hidden sm:inline"> Shift+Enter adds a new line.</span></p>
            </div>
        </footer>
    </div>

    <div x-cloak x-show="$store.researchAssistant.historySearchOpen" x-trap.inert.noreturn="$store.researchAssistant.historySearchOpen && $store.researchAssistant.workspaceOpen" @click.self="$store.researchAssistant.closeHistorySearch()" @keydown.escape.stop.prevent="$store.researchAssistant.closeHistorySearch()" class="fixed inset-0 z-[100] flex items-start justify-center bg-slate-950/40 px-4 py-[12vh]" role="presentation">
        <div x-show="$store.researchAssistant.historySearchOpen" x-transition role="dialog" aria-modal="true" aria-labelledby="assistant-history-search-title" class="flex max-h-[min(70vh,38rem)] w-full max-w-2xl flex-col overflow-hidden rounded-xl border border-slate-300 bg-white dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center gap-3 border-b border-gray-100 px-4 py-3 dark:border-slate-800">
                <svg class="h-5 w-5 shrink-0 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z" /></svg>
                <label id="assistant-history-search-title" for="assistant-history-search" class="sr-only">Search chat history</label>
                <input id="assistant-history-search" type="search" x-model="$store.researchAssistant.historySearchQuery" @input="$store.researchAssistant.queueHistorySearch()" placeholder="Search your chats" autocomplete="off" class="min-w-0 flex-1 border-0 bg-transparent text-sm text-gray-900 placeholder:text-gray-500 focus:ring-0 dark:text-white">
                <span x-show="$store.researchAssistant.historySearchLoading || $store.researchAssistant.historyLoading" class="h-4 w-4 animate-spin rounded-full border-2 border-gray-200 border-t-red-600" aria-label="Loading history"></span>
                <button type="button" @click="$store.researchAssistant.closeHistorySearch()" class="rounded-lg px-2 py-1 text-xs font-medium text-gray-500 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-slate-800 dark:hover:text-white">Esc</button>
            </div>
            <div class="overflow-y-auto p-2">
                <template x-for="conversation in $store.researchAssistant.historySearchResults" :key="`search-${conversation.id}`">
                    <button type="button" @click="$store.researchAssistant.openConversation(conversation.id)" class="w-full rounded-xl px-3 py-3 text-left transition hover:bg-gray-50 dark:hover:bg-slate-800">
                        <span class="block text-sm font-medium text-gray-800 dark:text-slate-100" x-html="$store.researchAssistant.highlightHistoryText(conversation.title)"></span>
                        <span class="mt-1 block text-xs leading-5 text-gray-500 dark:text-slate-400" x-html="$store.researchAssistant.highlightHistoryText(conversation.preview)"></span>
                        <span class="mt-1 block text-xs font-normal text-gray-500" x-text="$store.researchAssistant.formatHistoryDate(conversation.updated_at)"></span>
                    </button>
                </template>
                <p x-show="$store.researchAssistant.historyLoadError" class="px-4 py-4 text-center text-sm text-gray-500 dark:text-slate-400" x-text="$store.researchAssistant.historyLoadError"></p>
                <p x-show="!$store.researchAssistant.historySearchLoading && !$store.researchAssistant.historyLoading && !$store.researchAssistant.historyLoadError && !$store.researchAssistant.historySearchResults.length" class="px-4 py-10 text-center text-sm text-gray-500 dark:text-slate-400">No chats found.</p>
            </div>
            <div class="border-t border-gray-100 px-4 py-2.5 text-xs text-gray-500 dark:border-slate-800">Search matches words in your chat titles and messages.</div>
        </div>
    </div>
</section>
