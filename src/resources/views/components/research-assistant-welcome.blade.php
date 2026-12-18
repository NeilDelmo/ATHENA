@props(['compact' => false])

<div x-show="!$store.researchAssistant.proposalHelpOpen && !$store.researchAssistant.historyRestoring && !$store.researchAssistant.hasConversation()" @class(['mx-auto flex min-h-full w-full max-w-2xl flex-col justify-center px-5', 'py-5' => $compact, 'py-10 sm:px-8' => ! $compact])>
    <h4 @class(['font-semibold tracking-tight text-slate-950 dark:text-white', 'text-2xl' => $compact, 'text-2xl sm:text-3xl' => ! $compact]) x-text="$store.researchAssistant.starterPromptHeading()"></h4>
    <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-400" x-text="$store.researchAssistant.starterPromptDescription()"></p>
    <div x-show="!$store.researchAssistant.hasStarterPrompts()" x-cloak class="mt-5 divide-y divide-slate-200 dark:divide-slate-700">
        @foreach (['Can I submit a proposal without a research call?', 'How do I respond to a reviewer’s comment?', 'Which reports do I need to submit each quarter?'] as $question)
            <button type="button" @click="$store.researchAssistant.usePrompt(@js($question))"
                    :disabled="!!$store.researchAssistant.draft?.trim()" class="group flex min-h-12 w-full items-center justify-between gap-3 py-3 text-left text-sm text-slate-700 transition-colors hover:text-brand disabled:cursor-not-allowed disabled:opacity-60 dark:text-slate-200 dark:hover:text-white">
                <span>{{ $question }}</span>
                <svg class="h-4 w-4 shrink-0 text-slate-500 group-hover:text-brand dark:text-slate-400 dark:group-hover:text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 18 18 6M7 6h11v11" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        @endforeach
    </div>
    <div x-show="$store.researchAssistant.hasStarterPrompts()" x-cloak class="mt-6 divide-y divide-slate-200 dark:divide-slate-700">
        <template x-for="item in $store.researchAssistant.starterPrompts()" :key="item.prompt">
            <button type="button" @click="item.action?.type === 'review_proposal' ? $store.researchAssistant.startSuggestedReview(item, $event.currentTarget) : $store.researchAssistant.sendPrompt(item.prompt, item.action || null)" :disabled="$store.researchAssistant.reviewLaunchBusy()" :title="item.evidence" class="group flex w-full items-center gap-4 py-3.5 text-left transition-colors focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50">
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-semibold text-slate-800 group-hover:text-brand dark:text-slate-100 dark:group-hover:text-white" x-text="item.label"></span>
                    <span class="mt-1 block text-xs leading-5 text-slate-600 dark:text-slate-400" x-text="item.description"></span>
                    <span class="sr-only" x-text="item.evidence"></span>
                </span>
                <svg data-assistant-icon class="h-5 w-5 shrink-0 text-slate-500 transition-transform group-hover:text-brand motion-safe:group-hover:-translate-y-0.5 dark:text-slate-400 dark:group-hover:text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M6 18 18 6M7 6h11v11" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
        </template>
    </div>
</div>
