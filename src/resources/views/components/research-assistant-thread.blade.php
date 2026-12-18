<div x-data="{
        below: false,
        measure() {
            const list = this.$refs.messages;
            this.below = list.clientHeight > 0 && list.scrollHeight - list.clientHeight - list.scrollTop > 64;
        },
        init() {
            const observer = new ResizeObserver(() => this.measure());
            this.$nextTick(() => {
                observer.observe(this.$refs.messages);
                observer.observe(this.$refs.thread);
            });
            this.destroy = () => observer.disconnect();
        }
    }" class="relative flex min-h-0 flex-1 flex-col">
    <div data-assistant-messages x-ref="messages"
         @scroll.passive="measure(); $el.toggleAttribute('data-reading-earlier', below)"
         class="min-h-0 flex-1 overflow-y-auto overscroll-contain bg-white dark:bg-slate-900"
         role="log" aria-label="Conversation" aria-live="polite" :aria-busy="$store.researchAssistant.isLoading">
        {{ $slot }}

        <div x-cloak x-show="$store.researchAssistant.hasConversation()" data-assistant-thread x-ref="thread" class="mx-auto w-full max-w-[51rem] px-4 py-6 [&>article+article]:mt-6 sm:px-6">
            <template x-for="message in $store.researchAssistant.messages" :key="message.id">
                <article :data-role="message.role" :aria-label="message.role === 'user' ? 'You' : 'Athena'" class="min-w-0">
                    <template x-if="message.role === 'user'">
                        <div data-assistant-user-message class="ml-auto w-fit max-w-[90%] rounded-[1.25rem] bg-slate-100 px-4 py-2.5 text-slate-900 dark:bg-slate-700 dark:text-white sm:max-w-[82%]">
                            <p class="whitespace-pre-wrap [overflow-wrap:anywhere]" x-text="message.content"></p>
                        </div>
                    </template>
                    <template x-if="message.role === 'assistant'">
                        <div data-assistant-response x-data="researchAssistantCitations" @click="openCitation($event, message)" class="min-w-0 bg-white text-slate-900 dark:bg-slate-900 dark:text-slate-100">
                            <div class="mb-3 flex items-center gap-2" aria-hidden="true">
                                <span class="athena-chat-mark">A</span>
                                <span class="text-sm font-semibold tracking-tight">Athena</span>
                            </div>
                            <x-research-assistant-evidence />
                            <x-research-assistant-document-reading />
                            <div x-html="$store.researchAssistant.renderMessage(message)"></div>
                            <x-research-assistant-reply-notice />
                            <x-research-assistant-citation />
                            <x-research-assistant-literature />
                            <x-research-assistant-proposal-changes />
                            <x-research-assistant-report-changes />
                            <x-research-assistant-dissemination />
                            <x-research-assistant-sources />
                            <div x-show="message.literature?.kind !== 'draft'" class="-ml-2 mt-1"><x-research-assistant-copy /></div>
                        </div>
                    </template>
                </article>
            </template>
            <div x-show="$store.researchAssistant.isLoading" x-cloak class="mt-6 flex items-center gap-2.5 text-sm text-slate-600 dark:text-slate-300" role="status" aria-label="Athena is preparing a response">
                <span class="athena-chat-mark motion-safe:animate-pulse" aria-hidden="true">A</span>
                <span x-text="$store.researchAssistant.activeDocument ? 'Reading the selected document…' : $store.researchAssistant.reviewContext ? 'Reviewing the proposal…' : 'Preparing a response…'"></span>
            </div>
        </div>
    </div>
    <button type="button" x-cloak x-show="below && $store.researchAssistant.hasConversation()" x-transition.opacity.duration.150ms
            @click="$refs.messages.scrollTop = $refs.messages.scrollHeight"
            aria-label="Jump to latest message" title="Jump to latest message"
            class="absolute bottom-2 left-1/2 flex h-10 w-10 -translate-x-1/2 items-center justify-center rounded-full border border-slate-300 bg-white text-slate-700 shadow-md hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-white dark:hover:bg-slate-700">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m-7-7 7 7 7-7"/></svg>
    </button>
</div>
