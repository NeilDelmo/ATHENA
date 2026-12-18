<div
    x-data
    x-init="$store.researchSupport.mount($refs.tools, @js($canUseResearcherTools && $journalTopic ? 'journal-finder' : 'rrl-finder'))"
    @hashchange.window="$store.researchSupport.sync($refs.tools)"
    @popstate.window="$store.researchSupport.sync($refs.tools)"
    x-on:livewire:navigate.window="$store.researchSupport.handleHistory($event)"
>
    <div class="sticky top-[120px] z-20 -mt-2 mb-3 bg-[#F5F7FA] py-2 dark:bg-slate-950">
        <nav
            x-ref="tools"
            role="tablist"
            aria-label="Research Support"
            @keydown="$store.researchSupport.moveFocus($event)"
            class="grid max-w-full gap-1 overflow-x-auto rounded-xl border border-slate-300/70 bg-[#E8EBF0] p-1 dark:border-slate-700 dark:bg-slate-800 md:flex md:w-fit {{ $canUseResearcherTools ? 'grid-cols-2 min-[430px]:grid-cols-4' : 'grid-cols-[1.15fr_1fr_1fr]' }}"
        >
            @foreach ([
                'shared-literature-library' => ['Saved literature', 'Saved'],
                'rrl-finder' => ['Literature search', 'Search'],
                'turnitin' => ['Turnitin', 'Turnitin'],
                ...($canUseResearcherTools ? ['journal-finder' => ['Journal Finder', 'Journals']] : []),
            ] as $tool => [$label, $shortLabel])
                <button
                    type="button"
                    id="{{ $tool }}-tab"
                    role="tab"
                    aria-controls="{{ $tool }}"
                    :aria-selected="$store.researchSupport.active === '{{ $tool }}'"
                    :tabindex="$store.researchSupport.active === '{{ $tool }}' ? 0 : -1"
                    @click="$store.researchSupport.select('{{ $tool }}')"
                    class="group flex min-h-11 shrink-0 items-center justify-center gap-1 whitespace-nowrap rounded-lg px-0.5 py-2 text-[0.875rem] font-semibold text-slate-700 transition-colors hover:bg-white/75 hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand aria-selected:bg-brand aria-selected:text-white aria-selected:focus-visible:outline-white dark:text-slate-200 dark:hover:bg-slate-700 dark:hover:text-white dark:focus-visible:outline-red-200 dark:aria-selected:bg-[#98203A] dark:aria-selected:text-white md:gap-2 md:px-4 md:text-[0.9375rem] lg:px-5"
                >
                    <span class="sr-only lg:not-sr-only">{{ $label }}</span>
                    <span class="lg:hidden" aria-hidden="true">{{ $shortLabel }}</span>
                    @if ($tool === 'shared-literature-library')
                        <span class="border-slate-400 text-[0.875rem] font-medium tabular-nums group-aria-selected:border-white/40 md:border-l md:pl-2" x-text="$store.literatureSearch.sharedSources.length"></span>
                    @endif
                </button>
            @endforeach
        </nav>
    </div>

    <x-rrl-finder
        :proposal-drafts="$proposalDrafts"
        :literature-collections="$literatureCollections"
        :shared-literature-sources="$sharedLiteratureSources"
    />

    <div id="turnitin" role="tabpanel" aria-labelledby="turnitin-tab" x-show="$store.researchSupport.active === 'turnitin'" x-cloak>
        <x-turnitin-resource />
    </div>

    @if ($canUseResearcherTools)
        <div id="journal-finder" role="tabpanel" aria-labelledby="journal-finder-tab" x-show="$store.researchSupport.active === 'journal-finder'" x-cloak class="athena-readable mb-6">
            @if ($journalTopic)
                <x-back-link wire:navigate href="{{ route('topics.show', $journalTopic) }}#project-monitoring">Back to project</x-back-link>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-300 bg-gray-50 p-4 dark:border-slate-600 dark:bg-slate-800">
                    <div>
                        <p class="text-sm font-bold text-gray-950 dark:text-white">{{ $journalTopic->title }}</p>
                        <p class="mt-1 text-sm text-gray-600 dark:text-slate-300">The manuscript title and report abstract are ready. Searches and submissions stay linked to this project.</p>
                    </div>
                    <div class="flex flex-wrap gap-4 text-sm font-semibold text-red-700 dark:text-red-300">
                        <a href="#journal-submissions" class="secondary-action">Submission tracker</a>
                        <a wire:navigate href="{{ route('research.dissemination.show', $journalTopic) }}#conferences" class="secondary-action">Conference shortlist</a>
                    </div>
                </div>
            @endif
            <x-journal-finder
                id="journal-search"
                :endpoint="$journalTopic ? route('research.dissemination.journals.search', $journalTopic) : route('research-support.journal-search')"
                :initial-query="$journalTopic?->title ?? ''"
                :initial-context="$projectAbstract"
                :can-track="$journalTopic !== null"
                :finder-url="route('research-support.index', $journalTopic ? ['topic' => $journalTopic->id] : []).'#journal-finder'"
                heading="Find a journal for your paper"
                description="Search by manuscript title, topic, or abstract. ATHENA recommends journals using related indexed articles and shows the evidence behind each match."
            />
            @if ($journalTopic)
                <div class="mt-6 [&_#journal-submissions]:scroll-mt-48">
                    <x-journal-submission-tracker :topic="$journalTopic" :journal-submissions="$journalSubmissions" :can-track-journals="true" :return-to-finder="true" />
                </div>
            @endif
        </div>
    @endif
</div>
