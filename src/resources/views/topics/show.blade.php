<x-app-layout>
    @php
        $liveSnapshot = app(\App\Services\TopicLiveStatus::class)->snapshot($topic, Auth::user(), $latestVersion);
        $statusClass = match ($topic->status) {
            'approved' => 'bg-gray-950 text-white dark:bg-white dark:text-gray-950',
            'ready_for_signature' => 'bg-gray-100 text-red-800 dark:text-red-200',
            'rejected' => 'bg-gray-100 text-red-700',
            'revision_requested' => 'bg-gray-100 text-red-700 dark:bg-slate-800 dark:text-red-300',
            'resubmitted', 'expert_review', 'for_final_decision' => 'bg-gray-100 text-gray-800 dark:bg-gray-800 dark:text-gray-200',
            default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200',
        };
        $statusLabel = $topic->workflowStatusLabel($latestVersion);
        $decisionReviews = $topic->reviews
            ->where('decision', '!=', 'head_upload')
            ->sortByDesc('created_at')
            ->values();
        if ($topic->isAwaitingNoticeToProceed()) {
            $statusClass = 'bg-amber-100 text-amber-800';
            $statusLabel = 'Final signing';
        } elseif ($topic->isCompletedProject()) {
            $statusClass = 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200';
            $statusLabel = 'Completed - archived';
        }
        $isResearchOffice = Auth::user()->isUsingWorkspace(\App\Models\User::WORKSPACE_RESEARCH_OFFICE);
        $canViewLrecProposal = Auth::user()->can('viewLrecProposal', $topic);
        $canDecide = Auth::user()->isUsingWorkspace('research_head') && in_array($topic->status, ['pending', 'resubmitted', 'expert_review', 'for_final_decision', \App\Models\TopicProposal::STATUS_GAD_REVIEW, 'lrec_review'], true);
        $isResearchHead = Auth::user()->isUsingWorkspace('research_head');
        $isAssessmentStage = $isResearchHead && $topic->status === \App\Models\TopicProposal::STATUS_GAD_REVIEW;
        $canManageNoticeToProceed = Auth::user()->can('manageNoticeToProceed', $topic);
        $canViewSigningDocuments = Auth::user()->can('viewSigningDocuments', $topic);
        $canReturnToRevision = $isResearchHead && $topic->status === \App\Models\TopicProposal::STATUS_READY_FOR_SIGNATURE;
        $isFacultyWorkspace = Auth::user()->isUsingWorkspace('faculty');
        $isFacultyRevision = $isFacultyWorkspace && $topic->status === 'revision_requested' && $topic->user_id === Auth::id();
        $proposalPaperCount = $submittedFiles->reject(fn (\App\Models\ProposalVersionFile $file): bool => $file->isGeneratedAssessmentForm())->count();
        $assessmentFormCount = $submittedFiles->count() - $proposalPaperCount;
          $hasProjectAccess = $isResearchHead || $canViewSigningDocuments || $topic->isAccessibleTo(Auth::user());
          $canViewNoticeToProceed = ! $isResearchHead && ($topic->isAwaitingNoticeToProceed() || $topic->hasIssuedNoticeToProceed() || ($canViewSigningDocuments && $topic->status === 'ready_for_signature'))
              && $hasProjectAccess && (! $topic->hasIssuedNoticeToProceed() || $isResearchHead || $canViewSigningDocuments);
          $canViewMonitoring = ($topic->hasIssuedNoticeToProceed() || $topic->isCompletedProject())
              && $hasProjectAccess && ! $isFacultyWorkspace;
        $canViewFinal = $canViewMonitoring && ! empty($projectDocumentLibrary['final_deliverables'])
            && Auth::user()->canAny(['submitFinalDeliverables', 'reviewFinalDeliverables'], $topic);
        [$workspaceBackRoute, $workspaceBackLabel] = match (true) {
            $isResearchHead && $topic->isCompletedProject() => ['research_head.completed-projects.index', 'Back to projects'],
            $isResearchHead && $canViewMonitoring => ['research_head.projects.index', 'Back to projects'],
            $isResearchHead => ['research_head.proposal-submissions.index', 'Back to proposal reviews'],
            Auth::user()->isUsingWorkspace('faculty_researcher') => ['research.index', 'Back to projects'],
            $isFacultyWorkspace => ['faculty.submissions', 'Back to submitted proposals'],
            default => ['dashboard', 'Back to dashboard'],
        };
        $canAskAthenaAboutProposal = $topic->user_id === Auth::id() && Auth::user()->isUsingWorkspace(['faculty', 'faculty_researcher']);
        $resubmissionErrors = $errors->getBag('resubmission');
        $noticeToProceedErrors = $errors->hasAny([
            'notice_to_proceed',
            'signed_notice_to_proceed',
            'notice_date',
            'researcher_names',
            'researcher_names.*',
            'campus_line',
            'project_title',
            'resolution_number',
            'resolution_year',
            'approved_start_date',
            'approved_end_date',
            'approved_duration_months',
            'approved_budget',
            'issuing_officer_name',
            'issuing_officer_title',
            'issuing_officer_committee_role',
            'verifying_officer_name',
            'verifying_officer_title',
            'verifying_officer_committee_role',
        ]);
        $reviewTabHash = 'proposal-review';
        $initialTopicTab = $resubmissionErrors->any()
            || $errors->hasAny(['status', 'revision_file_ids', 'revision_file_notes.*', 'committee_comments.*', 'research_head_clearance_confirmed', 'initial_clearance_confirmed', 'lrec_clearance_confirmed', 'signature_file_ids'])
            || ($isFacultyWorkspace && $topic->status === 'revision_requested')
            ? 'review'
            : (($noticeToProceedErrors || ($canViewNoticeToProceed && $errors->getBag('headUpload')->any()))
                ? 'notice'
                : (in_array(session('topic_tab'), ['details', 'review', 'notice', 'history', 'monitoring'], true) ? session('topic_tab') : null));
        if ($initialTopicTab === 'notice' && $canViewMonitoring) {
            $initialTopicTab = 'files';
        }
        if (($initialTopicTab === 'monitoring' && ! $canViewMonitoring) || ($initialTopicTab === 'notice' && ! $canViewNoticeToProceed)) {
            $initialTopicTab = 'details';
        }
    @endphp

    <x-slot name="header">
        <x-page-header :title="$topic->title" :subtitle="'Proposal #'.$topic->id.' · '.$topic->user->name.' · '.($topic->researchCall?->title ?? 'Research proposal').($topic->researchManual ? ' · Research manual: '.$topic->researchManual->title.' ('.$topic->researchManual->edition.')' : '')" :class="$canViewMonitoring ? 'project-page-header' : ''">
            <x-slot name="actions">
                    @if ($sampleProposalDraft)
                        <a href="{{ route('faculty.proposal-drafts.show', $sampleProposalDraft) }}" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-gray-300 bg-white px-5 py-3 text-base font-bold text-gray-900 transition hover:bg-gray-50 dark:border-slate-600 dark:bg-slate-900 dark:text-white dark:hover:bg-slate-800">Open sample proposal draft</a>
                    @endif
                    @if ($sampleReportProject)
                        <a href="{{ route('research.show', $sampleReportProject) }}#project-monitoring" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-red-700 px-5 py-3 text-base font-bold text-white transition hover:bg-red-800">Open editable report sample</a>
                    @endif
                    @if ($topic->isDisseminationAvailable() && Auth::user()->isUsingWorkspace('faculty_researcher') && $topic->isAccessibleTo(Auth::user()))
                        <a data-find-journals wire:navigate href="{{ route('research-support.index', ['topic' => $topic->id]) }}#journal-finder" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-red-700 bg-white px-4 py-2.5 text-base font-semibold text-red-800 transition hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 dark:border-red-500 dark:bg-slate-900 dark:text-red-200 dark:hover:bg-slate-800">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path stroke-linecap="round" d="m16 16 4 4"/></svg>
                            Find journals
                        </a>
                    @endif
                    @if ($draftHistoryCount > 0 && ($isFacultyWorkspace || $isResearchHead))
                        <a href="{{ route('topics.draft-history.index', $topic) }}" class="inline-flex items-center justify-center rounded-xl border border-gray-300 bg-white px-3 py-2 text-sm font-bold text-gray-700 shadow-sm transition hover:bg-gray-50">Draft history ({{ $draftHistoryCount }})</a>
                    @endif
                    @if ($canAskAthenaAboutProposal)
                        <button type="button" @click="$store.researchAssistant.openWithContext({{ $topic->id }})" class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-bold text-red-700 shadow-sm transition hover:bg-gray-100">
                            <x-assistant-icon />
                            Ask Athena about this proposal
                        </button>
                    @endif
                    @unless ($isFacultyRevision || ($topic->status === 'approved' && $topic->hasIssuedNoticeToProceed() && ! $topic->isCompletedProject()))
                        <span data-live-proposal-status class="rounded-full px-3 py-1.5 text-sm font-black {{ $statusClass }}">{{ $statusLabel }}</span>
                    @else
                        <span data-live-proposal-status hidden class="rounded-full px-3 py-1.5 text-sm font-black {{ $statusClass }}"></span>
                    @endunless
            </x-slot>
        </x-page-header>
    </x-slot>

    <div
        class="mx-auto max-w-7xl space-y-6"
        data-topic-workspace
        data-topic-live-status data-status-url="{{ route('topics.live-status', $topic) }}"
        data-workspace="{{ Auth::user()->activeWorkspace() }}" data-account-id="{{ Auth::id() }}"
        data-live-snapshot="{{ json_encode($liveSnapshot) }}"
        x-data="{
            projectFileCategoryCount: @js($projectDocumentLibrary['categories']->count()),
            activeTopicTab: @js($initialTopicTab) || (
                window.location.hash === '#project-files' ? 'files' :
                ['#proposal-review', '#submit-revision', '#review-and-submit', '#initial-review-workflow'].includes(window.location.hash) || window.location.hash.startsWith('#file-review-card-')
                    ? 'review'
                    : window.location.hash === '#notice-to-proceed'
                        ? (@js($canViewMonitoring) ? 'files' : (@js($canViewNoticeToProceed) ? 'notice' : 'details'))
                    : (@js($canViewMonitoring) && (['#project-monitoring', '#quarterly-reports', '#progress-reports', '#terminal-reports'].includes(window.location.hash) || (window.location.hash.startsWith('#monitoring-tool-') || window.location.hash.startsWith('#narrative-report-'))))
                        ? 'monitoring'
                        : window.location.hash === '#proposal-details'
                        ? 'details'
                        : window.location.hash === '#version-history'
                        ? 'history'
                        : @js($canViewMonitoring ? 'monitoring' : ($canViewLrecProposal || $canDecide || ($isResearchHead && $topic->status === 'revision_requested') ? 'review' : 'details'))
            ),
            decisionHistoryOpen: false,
            setTopicTab(tab, hash) {
                this.activeTopicTab = tab;
                window.location.hash = hash;
            },
            syncTopicTab() {
                if (window.location.hash === '#project-files') {
                    this.activeTopicTab = 'files';
                } else if (['#proposal-review', '#submit-revision', '#review-and-submit', '#initial-review-workflow'].includes(window.location.hash) || window.location.hash.startsWith('#file-review-card-')) {
                    this.activeTopicTab = 'review';
                } else if (window.location.hash === '#notice-to-proceed') {
                    this.activeTopicTab = @js($canViewMonitoring) ? 'files' : (@js($canViewNoticeToProceed) ? 'notice' : 'details');
                } else if (@js($canViewMonitoring) && (['#project-monitoring', '#quarterly-reports', '#progress-reports', '#terminal-reports'].includes(window.location.hash) || (window.location.hash.startsWith('#monitoring-tool-') || window.location.hash.startsWith('#narrative-report-')))) {
                    this.activeTopicTab = 'monitoring';
                } else if (window.location.hash === '#version-history') {
                    this.activeTopicTab = 'history';
                } else {
                    this.activeTopicTab = window.location.hash === '#proposal-details' ? 'details' : @js($canViewMonitoring ? 'monitoring' : 'details');
                }
                this.scrollToTopicHash();
            },
            init() {
                this.scrollToTopicHash();
            },
            scrollToTopicHash() {
                if (window.location.hash === '#final-deliverables') {
                    const table = document.getElementById('final-deliverables');
                    this.activeTopicTab = table ? 'final' : 'files';

                    return;
                }
                if (window.location.hash === '#notice-to-proceed') {
                    if (@js($canViewMonitoring)) {
                        this.activeTopicTab = 'files';
                        window.history.replaceState(window.history.state, '', '#project-files');

                        return;
                    }
                    this.$nextTick(() => document.getElementById('notice-to-proceed')?.scrollIntoView({ block: 'start' }));

                    return;
                }
                if (['#submit-revision', '#review-and-submit', '#initial-review-workflow'].includes(window.location.hash) || window.location.hash.startsWith('#file-review-card-')) {
                    this.$nextTick(() => {
                        const card = document.getElementById(window.location.hash.slice(1));
                        if (!card) {
                            return;
                        }
                        const top = card.getBoundingClientRect().top + window.scrollY - 130;
                        window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
                    });

                    return;
                }

                this.scrollToProjectMonitoring();
            },
            scrollToProjectMonitoring() {
                if (!['#project-monitoring', '#quarterly-reports', '#progress-reports', '#terminal-reports'].includes(window.location.hash) && ! (window.location.hash.startsWith('#monitoring-tool-') || window.location.hash.startsWith('#narrative-report-'))) {
                    return;
                }
                this.$nextTick(() => {
                    const targetId = window.location.hash.slice(1);
                    const section = document.getElementById(targetId) || document.getElementById('project-monitoring');
                    if (!section) {
                        return;
                    }
                    const top = section.getBoundingClientRect().top + window.scrollY - 130;
                    window.scrollTo({ top: Math.max(top, 0), behavior: 'smooth' });
                });
            },
        }"
        @hashchange.window="syncTopicTab()"
        @open-project-documents.window="setTopicTab('files', 'project-files')"
        @project-library-updated.window="if ($event.detail.topicId === @js($topic->id)) projectFileCategoryCount = $event.detail.count"
    >
        @include('topics.partials.live-status-notice')
        @if (session('revision_submitted'))
            <div id="revision-submitted" data-revision-submission-success role="status" class="rounded-2xl border border-green-200 bg-green-50 p-5 text-green-950 shadow-sm dark:border-green-900 dark:bg-green-950/40 dark:text-green-100">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-green-700 text-white" aria-hidden="true">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4 4L19 7" /></svg>
                    </span>
                    <div>
                        <p class="font-black">Revision sent successfully</p>
                        <p class="mt-1 text-sm leading-6">{{ session('success') }} It is now waiting for the Research Head’s review.</p>
                    </div>
                </div>
            </div>
        @elseif (session('success'))
            <div data-topic-success role="status" class="rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-semibold text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-100">{{ session('success') }}</div>
        @endif
        @if ($errors->any() || $resubmissionErrors->any())
            <div class="rounded-2xl border border-red-600 bg-gray-50 px-4 py-3 text-sm text-red-700">
                <p class="font-bold">The action could not be completed.</p>
                <p class="mt-1 text-sm">{{ $resubmissionErrors->first() ?: $errors->first() }}</p>
            </div>
        @endif

        @if ($isFacultyWorkspace && ($topic->hasIssuedNoticeToProceed() || $topic->isCompletedProject()) && $hasProjectAccess)
            <section data-research-workspace-handoff class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900 sm:flex-row sm:items-center sm:justify-between">
                <div class="max-w-xl">
                    <h2 class="text-base font-semibold text-slate-900 dark:text-white">{{ $topic->isCompletedProject() ? 'Research completed' : 'In monitoring' }}</h2>
                    <p class="mt-1 text-sm leading-6 text-slate-500 dark:text-slate-400">The signed proposal papers and Notice to Proceed are in Files. Use Switch Workspace in your account menu to manage monitoring and reports as Faculty Researcher.</p>
                </div>
            </section>
        @endif

        <div class="space-y-3">
            @if ($canDownloadSigningPapers)
                <section id="papers-for-signing" aria-labelledby="signing-heading" class="scroll-mt-24 rounded-xl border border-slate-200 bg-white p-5 sm:px-6 dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                        <h2 id="signing-heading" class="text-xl font-bold tracking-tight text-slate-950 dark:text-white">Papers for signing</h2>
                        <span class="text-sm font-semibold text-brand dark:text-red-300">LREC cleared version {{ $latestVersion->version_number }}</span>
                    </div>
                    @if ($papersOnFile)
                        <p class="mt-2 text-base text-slate-700 dark:text-slate-200">The Research Office Secretary has uploaded all three signed papers. Wait for the Notice to Proceed before starting the project.</p>
                    @elseif ($signingPapers->isEmpty() || $signingPapers->pluck('id')->diff($viewableSubmittedFileIds)->isNotEmpty())
                        <p role="status" class="mt-2 text-base text-slate-700 dark:text-slate-200">The cleared set is unavailable. Contact the Research Office before collecting signatures. Do not use earlier copies.</p>
                    @else
                        <p class="mt-2 text-base leading-6 text-slate-700 dark:text-slate-200">Print these PDFs, obtain all required signatures and give the signed originals to the Research Office Secretary.</p>
                        <ul class="mt-4 grid gap-3 lg:grid-cols-3">
                            @foreach ($signingPapers as $paper)
                                <li class="flex min-w-0">
                                    @if ($signedPaperIds->contains($paper->id))
                                        <span class="flex w-full items-center justify-center rounded-md bg-slate-100 px-3 py-2 text-center text-sm font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">{{ $paper->label() }} · Signed copy on file</span>
                                    @else
                                        <a href="{{ route('topics.versions.files.signing-copy', [$topic, $latestVersion, $paper]) }}"
                                            class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-md bg-brand px-3 py-2 text-center text-sm font-semibold text-white hover:bg-red-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">
                                            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4" stroke-linecap="round" stroke-linejoin="round" /></svg>
                                            <span><span class="sr-only">Download </span>{{ $paper->label() }}<span class="sr-only"> PDF</span></span>
                                        </a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endif

            @if ($canViewMonitoring)
                @php
                    $projectRecordSections = collect([
                        ['id' => 'proposal-details', 'tab' => 'details', 'hash' => 'proposal-details', 'label' => 'Proposal'],
                        ['id' => 'proposal-review', 'tab' => 'review', 'hash' => $reviewTabHash, 'label' => 'Review history'],
                        ['id' => 'version-history', 'tab' => 'history', 'hash' => 'version-history', 'label' => 'Versions'],
                    ]);
                @endphp
                <nav data-project-workspace-navigation role="tablist" aria-label="Project workspace sections" class="flex min-h-14 flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-gray-50 px-5 py-1.5 dark:border-slate-700 dark:bg-slate-900 sm:px-6">
                    <div class="flex min-w-0 flex-wrap gap-1">
                    <button id="project-monitoring-tab-button" type="button" role="tab" aria-controls="project-monitoring-tab" :aria-selected="activeTopicTab === 'monitoring'" @click="setTopicTab('monitoring', 'project-monitoring')" class="inline-flex min-h-11 items-center gap-2 rounded-md px-4 py-2.5 text-base font-semibold text-slate-700 transition hover:bg-white hover:text-brand focus-visible:outline-brand aria-selected:bg-brand aria-selected:text-white dark:text-slate-200 dark:hover:bg-slate-800 dark:aria-selected:bg-brand dark:aria-selected:text-white">
                        {{ $topic->isCompletedProject() ? 'Archived reports' : 'Monitoring & reports' }}
                    </button>
                    @if ($canViewFinal)
                        <button id="final-deliverables-tab-button" type="button" role="tab" aria-controls="final-deliverables-tab"
                            :aria-selected="activeTopicTab === 'final'" @click="setTopicTab('final', 'final-deliverables')"
                            class="inline-flex min-h-11 items-center gap-2 rounded-md px-4 py-2.5 text-base font-semibold text-slate-700 transition hover:bg-white hover:text-brand focus-visible:outline-brand aria-selected:bg-brand aria-selected:text-white dark:text-slate-200 dark:hover:bg-slate-800 dark:aria-selected:bg-brand dark:aria-selected:text-white">Final deliverables</button>
                    @endif
                    <button id="project-files-tab-button" type="button" role="tab" aria-controls="project-files-tab" :aria-selected="activeTopicTab === 'files'" @click="setTopicTab('files', 'project-files')" class="inline-flex min-h-11 items-center gap-2 rounded-md px-4 py-2.5 text-base font-semibold text-slate-700 transition hover:bg-white hover:text-brand focus-visible:outline-brand aria-selected:bg-brand aria-selected:text-white dark:text-slate-200 dark:hover:bg-slate-800 dark:aria-selected:bg-brand dark:aria-selected:text-white">Folders <span class="text-sm font-normal" x-text="projectFileCategoryCount">{{ $projectDocumentLibrary['categories']->count() }}</span></button>
                    </div>
                    <details data-project-record-menu x-ref="projectRecordMenu" x-data="{ expanded: false }" @toggle="expanded = $el.open" class="group relative ml-auto shrink-0" @click.outside="$el.open = false" @keydown.escape.prevent.stop="$el.open = false; $el.querySelector('summary').focus()">
                        <summary aria-label="Project details and history" title="Project details and history" aria-controls="project-record-options-{{ $topic->id }}" :aria-expanded="expanded.toString()" :class="['details', 'review', 'history'].includes(activeTopicTab) ? 'border-slate-300 bg-brand-wash text-brand dark:border-rose-800 dark:bg-slate-800 dark:text-rose-200' : 'border-slate-200 bg-slate-50 text-slate-600 hover:border-brand/30 hover:bg-brand-wash hover:text-brand dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300 dark:hover:text-white'" class="flex h-11 w-11 cursor-pointer list-none items-center justify-center rounded-lg border transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 group-open:ring-2 group-open:ring-slate-300 dark:group-open:ring-rose-400/30 [&::-webkit-details-marker]:hidden">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.75"/><circle cx="12" cy="12" r="1.75"/><circle cx="19" cy="12" r="1.75"/></svg>
                        </summary>
                        <div id="project-record-options-{{ $topic->id }}" class="absolute right-0 top-full z-40 mt-2 w-60 max-w-[calc(100vw-2rem)] space-y-1 rounded-xl border border-slate-200 bg-white p-2 shadow-bubble dark:border-slate-700 dark:bg-slate-900">
                            @foreach ($projectRecordSections as $recordSection)
                                <button id="{{ $recordSection['id'] }}-tab-button" type="button" role="tab" aria-controls="{{ $recordSection['id'] }}-tab" :aria-selected="activeTopicTab === '{{ $recordSection['tab'] }}'" @click="setTopicTab('{{ $recordSection['tab'] }}', '{{ $recordSection['hash'] }}'); $refs.projectRecordMenu.open = false; $refs.projectRecordMenu.querySelector('summary').focus()" :class="activeTopicTab === '{{ $recordSection['tab'] }}' ? 'bg-brand-wash text-brand dark:bg-slate-800 dark:text-rose-200' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white'" class="border border-slate-400 dark:border-slate-500 flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-base font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700">
                                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                        @switch($recordSection['tab'])
                                            @case('details')
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 13h8m-8 4h5"/>
                                                @break
                                            @case('review')
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 4H6a2 2 0 0 0-2 2v14h16V6a2 2 0 0 0-2-2h-3M9 3h6v4H9V3Zm-1 10 2 2 5-5m-7 8h8"/>
                                                @break
                                            @case('history')
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 11a9 9 0 1 1 2.6 7M3 4v7h7m2-4v5l3 2"/>
                                                @break
                                        @endswitch
                                    </svg>
                                    <span>{{ $recordSection['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </details>
                </nav>
                <button x-show="activeTopicTab === 'history'" x-cloak type="button" @click="decisionHistoryOpen = ! decisionHistoryOpen" data-decision-history-toggle :aria-expanded="decisionHistoryOpen.toString()" aria-expanded="false" aria-controls="decision-history-list" class="secondary-action">View Decision History ({{ $decisionReviews->count() }})</button>
            @else
            <nav class="flex items-center justify-between gap-4 overflow-x-auto rounded-xl border border-gray-200 bg-white p-1.5 dark:border-slate-800 dark:bg-slate-900" aria-label="{{ $canViewMonitoring ? 'Project workspace sections' : 'Proposal workspace sections' }}">
                <div class="flex shrink-0 gap-1" role="tablist" aria-label="{{ $canViewMonitoring ? 'Project workspace sections' : 'Proposal workspace sections' }}">
                <button id="proposal-details-tab-button" type="button" role="tab" aria-controls="proposal-details-tab" :aria-selected="activeTopicTab === 'details'" @click="setTopicTab('details', 'proposal-details')" :class="activeTopicTab === 'details' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white'" class="border border-slate-400 dark:border-slate-500 flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5.25A2.25 2.25 0 0 1 6.25 3h11.5A2.25 2.25 0 0 1 20 5.25v13.5A2.25 2.25 0 0 1 17.75 21H6.25A2.25 2.25 0 0 1 4 18.75V5.25Z" /><path stroke-linecap="round" d="M8 8h8M8 12h8M8 16h5" /></svg>
                    Proposal
                </button>
                <button id="proposal-review-tab-button" type="button" role="tab" aria-controls="proposal-review-tab" :aria-selected="activeTopicTab === 'review'" @click="setTopicTab('review', '{{ $reviewTabHash }}')" :class="activeTopicTab === 'review' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white'" class="border border-slate-400 dark:border-slate-500 flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3.75h10.5A2.25 2.25 0 0 1 19.5 6v14.25H4.5V6a2.25 2.25 0 0 1 2.25-2.25Z" /><path stroke-linecap="round" d="M8.25 9.5h7.5M8.25 13h5.25" /></svg>
                    {{ $isResearchHead ? (($canReturnToRevision || $topic->status === 'approved') ? 'Review history' : 'Review & decision') : ($canViewLrecProposal ? 'LREC comments' : 'Review status') }}
                </button>
                @if ($canViewNoticeToProceed)
                    <button id="notice-to-proceed-tab-button" type="button" role="tab" aria-controls="notice-to-proceed-tab" :aria-selected="activeTopicTab === 'notice'" @click="setTopicTab('notice', 'notice-to-proceed')" :class="activeTopicTab === 'notice' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white'" class="border border-slate-400 dark:border-slate-500 flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /><path stroke-linecap="round" d="M9 13.5l2 2 4-4" /></svg>
                        {{ $topic->hasIssuedNoticeToProceed() ? 'Released documents' : 'Signing & release' }}
                    </button>
                @endif

                <button id="version-history-tab-button" type="button" role="tab" aria-controls="version-history-tab" :aria-selected="activeTopicTab === 'history'" @click="setTopicTab('history', 'version-history')" :class="activeTopicTab === 'history' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white'" class="border border-slate-400 dark:border-slate-500 flex items-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                    Versions
                </button>
                <button id="project-files-tab-button" type="button" role="tab" aria-controls="project-files-tab" :aria-selected="activeTopicTab === 'files'" @click="setTopicTab('files', 'project-files')" :class="activeTopicTab === 'files' ? 'bg-gray-900 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white'" class="border border-slate-400 dark:border-slate-500 flex min-h-11 items-center gap-2 rounded-xl px-4 py-2.5 text-base font-semibold transition">Folders <span class="text-sm font-normal" x-text="projectFileCategoryCount">{{ $projectDocumentLibrary['categories']->count() }}</span></button>
                </div>
                <div x-show="activeTopicTab === 'history'" x-cloak class="flex shrink-0 items-center justify-end gap-2 border-l border-slate-200 pl-3 dark:border-slate-700">
                    <button
                        type="button"
                        x-show="activeTopicTab === 'history'"
                        x-cloak
                        @click="decisionHistoryOpen = ! decisionHistoryOpen"
                        data-decision-history-toggle
                        :aria-expanded="decisionHistoryOpen.toString()"
                        aria-expanded="false"
                        aria-controls="decision-history-list"
                        class="shrink-0 secondary-action"
                    >
                        View Decision History ({{ $decisionReviews->count() }})
                    </button>
                </div>
            </nav>
            @endif
        </div>

        @if (! $isFacultyRevision && Auth::user()->can('updatePackage', $topic))
            <section data-proposal-package-update class="rounded-xl border border-blue-200 bg-blue-50 p-5 dark:border-blue-900 dark:bg-blue-950/30">
                <h3 class="font-bold text-gray-950 dark:text-white">Update before review</h3>
                <p class="mt-2 text-sm leading-6 text-gray-700 dark:text-slate-200">The Research Head has not opened this proposal. Edit the papers or replace PDFs, then submit Version {{ ($latestVersion?->version_number ?? 1) + 1 }}. Version {{ $latestVersion?->version_number ?? 1 }} stays in Versions. Editing closes when the Research Head opens the submission.</p>
                <a href="{{ route('faculty.topics.edit-package', $topic) }}" class="mt-4 inline-flex min-h-11 items-center rounded-lg bg-red-700 px-4 py-2 font-semibold text-white hover:bg-red-800">{{ $topic->revisionDraft ? 'Continue proposal update' : 'Update submitted proposal' }}</a>
            </section>
        @endif

        <section id="proposal-details-tab" x-show="activeTopicTab === 'details'" x-cloak role="tabpanel" aria-labelledby="proposal-details-tab-button">
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <section id="submitted-files" aria-labelledby="submitted-files-heading" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div class="flex flex-col gap-3 border-b border-gray-100 px-5 py-4 sm:flex-row sm:items-start sm:justify-between sm:px-6">
                        <div>
                            <p class="text-xs font-black uppercase tracking-wider text-red-600">Latest faculty submission</p>
                            <h3 id="submitted-files-heading" class="mt-1 text-lg font-black text-gray-900">Project</h3>
                            <p class="mt-1 text-sm text-gray-600">
                                @if ($latestVersion)
                                    Version {{ $latestVersion->version_number }} submitted by {{ $latestVersion->submitter?->name ?? $topic->user->name }} on {{ $latestVersion->created_at->format('M j, Y g:i A') }}.
                                @else
                                    No submitted version is available.
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex w-fit rounded-full px-3 py-1.5 text-xs font-black uppercase tracking-wider {{ $availableSubmittedFileIds->count() === $submittedFiles->count() && $submittedFiles->isNotEmpty() ? 'bg-gray-950 text-white dark:bg-white dark:text-gray-950' : 'bg-gray-100 text-red-800 dark:bg-slate-800 dark:text-red-200' }}">
                                {{ $availableSubmittedFileIds->count() }}/{{ $submittedFiles->count() }} files available
                            </span>
                        </div>
                    </div>

                    <div class="p-5 sm:p-6" data-latest-package-summary="{{ $latestVersion?->id }}">
                        <div class="flex flex-col gap-4 rounded-2xl border border-gray-200 bg-gray-50 p-5 dark:border-gray-700 dark:bg-gray-900 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h4 class="text-sm font-black text-gray-950 dark:text-white">Latest submission</h4>
                                <p class="mt-1 max-w-3xl text-sm leading-6 text-gray-600 dark:text-gray-300">
                                    @if ($latestVersion)
                                        Version {{ $latestVersion->version_number }} contains {{ $proposalPaperCount }} proposal {{ \Illuminate\Support\Str::plural('paper', $proposalPaperCount) }}{{ $assessmentFormCount > 0 ? ' and '.$assessmentFormCount.' automatically generated assessment '.\Illuminate\Support\Str::plural('form', $assessmentFormCount) : '' }}. Open the project folder to view them in separate categories alongside signed papers, review responses, and later project records.
                                    @else
                                        No submission is available yet. Generated and uploaded PDFs will appear in the project folder.
                                    @endif
                                </p>
                            </div>
                            <button type="button" @click="$dispatch('open-project-documents')" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-gray-950 px-4 py-2.5 text-sm font-black text-white transition hover:bg-gray-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-gray-900 focus-visible:ring-offset-2 dark:bg-white dark:text-gray-950">
                                Browse {{ $projectDocumentLibrary['categories']->count() }} {{ \Illuminate\Support\Str::plural('folder', $projectDocumentLibrary['categories']->count()) }}
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.25" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" /></svg>
                            </button>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="research-details-heading" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h3 id="research-details-heading" class="text-sm font-black text-gray-900">Research details</h3>
                    <dl class="mt-4 space-y-4">
                        <div>
                            <dt class="text-xs font-bold uppercase text-gray-500">Total project cost</dt>
                            <dd class="mt-1 text-lg font-black text-gray-900">PHP {{ number_format($displayProjectCost, 2) }}</dd>
                        </div>
                        <div class="border-t border-gray-100 pt-3">
                            <dt class="text-xs font-bold uppercase text-gray-500">Duration</dt>
                            <dd class="mt-1 text-sm font-bold text-gray-700">{{ $topic->estimated_duration_months }} months</dd>
                        </div>
                        @if ($topic->hasIssuedNoticeToProceed() && ! $canViewNoticeToProceed)
                            <div id="notice-to-proceed" data-released-notice-summary class="scroll-mt-32 border-t border-gray-100 pt-3 dark:border-slate-800">
                                <dt class="text-xs font-semibold text-gray-500 dark:text-slate-400">Notice to Proceed issued</dt>
                                <dd class="mt-1 text-sm font-semibold text-gray-700 dark:text-slate-200">{{ $topic->notice_to_proceed_issued_at->format('M j, Y g:i A') }}</dd>
                                <p class="mt-1 text-xs leading-5 text-gray-500 dark:text-slate-400">The signed copy and released proposal papers are available in Files.</p>
                            </div>
                            <div class="border-t border-gray-100 pt-3 dark:border-slate-800">
                                <dt class="text-xs font-semibold text-gray-500 dark:text-slate-400">Approved period</dt>
                                <dd class="mt-1 text-sm font-semibold text-gray-700 dark:text-slate-200">{{ data_get($topic->notice_to_proceed_data, 'approved_start_date', '—') }} to {{ data_get($topic->notice_to_proceed_data, 'approved_end_date', '—') }}</dd>
                            </div>
                            <div class="border-t border-gray-100 pt-3 dark:border-slate-800">
                                <dt class="text-xs font-semibold text-gray-500 dark:text-slate-400">Approved budget</dt>
                                <dd class="mt-1 text-sm font-semibold text-gray-700 dark:text-slate-200">PHP {{ number_format((float) data_get($topic->notice_to_proceed_data, 'approved_budget', $topic->estimated_budget), 2) }}</dd>
                            </div>
                        @endif
                        @if ($topic->category)
                            <div class="border-t border-gray-100 pt-3">
                                <dt class="text-xs font-bold uppercase text-gray-500">Category</dt>
                                <dd class="mt-1 text-sm font-bold text-gray-700">{{ $topic->category->name }}</dd>
                            </div>
                        @endif
                    </dl>
                    <p class="mt-4 whitespace-pre-line border-t border-gray-100 pt-4 text-sm leading-6 text-gray-600">{{ $topic->description ?: 'No proposal summary provided.' }}</p>
                </section>

                @if ($topic->collaborators->isNotEmpty())
                    <section aria-labelledby="project-team-heading" class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-xs font-black uppercase tracking-wider text-red-600">Shared workspace</p>
                        <h3 id="project-team-heading" class="mt-1 text-sm font-black text-gray-900">Project team</h3>
                        <p class="mt-1 text-xs leading-5 text-gray-500">The same team remains attached through review, final signing, and project monitoring.</p>
                        <ul class="mt-4 space-y-3">
                            <li class="flex items-start gap-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-950 text-xs font-black text-white">PL</span>
                                <span class="min-w-0">
                                    <span class="block truncate text-sm font-bold text-gray-900">{{ $topic->user->name }}</span>
                                    <span class="block text-xs text-gray-500">Project leader</span>
                                </span>
                            </li>
                            @foreach ($topic->collaborators as $collaborator)
                                <li class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-xs font-black text-red-700">PS</span>
                                    <div class="min-w-0">
                                        <span class="block truncate text-sm font-bold text-gray-900">{{ $collaborator->name }}</span>
                                        <span class="block truncate text-xs text-gray-500">{{ $collaborator->email }}</span>
                                        <span class="mt-0.5 block text-xs font-semibold {{ $collaborator->accepted_at ? 'text-emerald-700' : 'text-amber-700' }}">{{ $collaborator->accepted_at ? 'Confirmed' : 'Invitation pending' }}</span>
                                        @if ($isFacultyWorkspace && Auth::id() === $topic->user_id && ($invitationEmail = $collaborator->latestInvitationEmail))
                                            <span class="mt-1 block text-xs text-gray-600">{{ $invitationEmail->statusMessage() }}</span>
                                            @if ($collaborator->accepted_at === null)
                                                <form method="POST" action="{{ route('faculty.topic-collaborators.invitation', [$topic, $collaborator]) }}">
                                                    @csrf
                                                    <button type="submit" class="mt-1 secondary-action">Resend invitation</button>
                                                </form>
                                            @endif
                                        @endif
                                        @if (! Auth::user()->isUsingWorkspace(['research_head', 'research_secretary']) && ($collaborator->isProjectSecretary() || $collaborator->user_id === $topic->research_secretary_id))
                                            <span class="mt-1 inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wider text-amber-800">Project Secretary</span>
                                        @elseif ($collaborator->accepted_at)
                                            <span class="mt-1 inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-[9px] font-black uppercase tracking-wider text-gray-700">Project staff</span>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        </section>

        @php
            $initialResearchHeadDecision = old('status', request()->query('decision') === 'revision_requested' ? 'revision_requested' : '');
            if (! array_key_exists($initialResearchHeadDecision, $researchHeadDecisionOptions)) {
                $initialResearchHeadDecision = '';
            }
        @endphp
        <section id="proposal-review-tab" x-data="{ decision: @js($initialResearchHeadDecision) }" x-show="activeTopicTab === 'review'" x-cloak role="tabpanel" aria-labelledby="proposal-review-tab-button" class="space-y-4">
            <div data-visible-proposal-workflow>
                <x-proposal-workflow :topic="$topic" :version="$latestVersion" :reviews="$topic->reviews">
                    @if ($isFacultyRevision)
                        <x-slot name="footerActions" data-faculty-revision-summary>
                            <div class="min-w-0">
                                <h4 class="text-base font-semibold text-brand dark:text-red-300">Revise and resubmit</h4>
                                <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">Address the feedback above and submit an updated proposal.</p>
                            </div>
                            <div class="flex shrink-0 flex-col gap-2 sm:items-end">
                                <dl class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500 dark:text-slate-400">
                                    <div class="flex items-baseline gap-1.5"><dt class="order-2">papers requested</dt><dd class="font-semibold tabular-nums">{{ $pendingFileRevisions->groupBy('document_type')->count() }}</dd></div>
                                    <div class="flex items-baseline gap-1.5"><dt class="order-2">{{ count($commentResponseRows) === 1 ? 'review comment' : 'review comments' }}</dt><dd class="font-semibold tabular-nums">{{ count($commentResponseRows) }}</dd></div>
                                </dl>
                                <a href="{{ route('faculty.topics.revision', $topic) }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-red-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700 dark:focus-visible:outline-red-300">
                                    Revise proposal
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6" /></svg>
                                </a>
                            </div>
                        </x-slot>
                    @endif
                </x-proposal-workflow>
            </div>

            @if ($isResearchHead && $latestVersion && $topic->review_stage !== 'lrec' && in_array($topic->status, ['pending', 'resubmitted', 'expert_review', 'for_final_decision'], true))
                <div class="flex flex-wrap justify-end gap-2">
                    <a data-research-head-screening-form href="{{ route('research_head.topics.initial-screening-form.edit', [$topic, $latestVersion]) }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-gray-700 hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-red-700 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200 dark:hover:bg-gray-800">{{ Auth::user()->can('fillInitialScreeningForm', [$topic, $latestVersion]) ? 'Fill Initial Screening Form' : 'View Initial Screening Form' }}</a>
                </div>
            @endif
            @if ($canDecide || ($isResearchHead && $topic->status === 'revision_requested'))
                <section @if ($isAssessmentStage) data-assessment-revision-papers x-show="decision === 'revision_requested'" x-cloak @else data-active-paper-review @endif class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900 sm:p-6" aria-labelledby="file-review-checklist-heading">
                    <h3 id="file-review-checklist-heading" class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ $isAssessmentStage ? 'Select papers for revision' : 'Proposal papers for review' }} <span class="ml-2 text-sm font-normal text-gray-500">Version {{ $latestVersion?->version_number ?? 1 }}</span></h3>
                    <div data-review-feedback-preview class="my-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <p class="max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">{{ $isAssessmentStage ? 'Select the papers affected by this assessment and add any instructions for the faculty revision. Recorded co-evaluator comments are included in the Comment Response paper.' : ($canDecide ? ($topic->review_stage === 'lrec' ? 'Committee comments and saved highlights are included in the Comment Response paper.' : 'Highlight sections that require revision and add a comment. Saved comments are included in the Comment Response paper.') : 'Revision request sent. Open a paper to view its saved comments while the faculty member prepares the next version.') }} @unless ($isAssessmentStage) The generated GAD and screening forms are in the project folder; their completed copies are handled in the separate assessment steps. @endunless</p>
                        @if ($canDecide && $latestVersion)
                            <button type="button" data-comment-response-preview-button aria-haspopup="dialog" @click="$dispatch('open-modal', 'review-comment-response-{{ $topic->id }}')" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-gray-700 shadow-sm transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 focus-visible:ring-offset-2 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-200 dark:hover:bg-gray-800 dark:focus-visible:ring-offset-gray-950"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>Preview Comment Response Paper</button>
                        @endif
                    </div>
                    @include('topics.partials.revision-file-selector', ['files' => $submittedFiles, 'disableUnlessRevision' => $canDecide, 'decisionFormId' => $canDecide ? 'research-head-decision-form' : null, 'prioritizeRevisedFiles' => true, 'showGuidance' => false, 'showReviewChecks' => ! $isAssessmentStage, 'readOnlyReview' => ! $canDecide])
                    @error('revision_file_ids')<p class="mt-4 text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
                </section>
            @endif
            @if ($canViewLrecProposal)
                <section data-lrec-office-feedback class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="text-xs font-black uppercase tracking-wider text-red-700 dark:text-red-300">Research Office · LREC</p>
                            <h3 class="mt-1 text-xl font-black text-gray-950 dark:text-white">Committee feedback</h3>
                        </div>
                        <button type="button" @click="$dispatch('open-project-documents')" class="inline-flex min-h-11 items-center rounded-xl border border-gray-300 px-4 py-2 text-sm font-bold text-gray-700 hover:bg-gray-50 dark:border-slate-700 dark:text-slate-200">Open project folder</button>
                    </div>
                    @if ($topic->status === \App\Models\TopicProposal::STATUS_LREC_REVIEW)
                        <p class="mt-3 max-w-3xl text-sm leading-6 text-gray-600 dark:text-slate-300">Record each LREC comment below. Sending feedback opens a faculty revision round and places these comments in the Comment Response paper. Only the Research Head can clear, reject, or sign the proposal.</p>
                        <form method="POST" action="{{ route('research_secretary.topics.lrec-feedback.store', $topic) }}" x-data="{ decision: 'revision_requested' }" class="mt-5 space-y-5">
                            @csrf
                            @php
                                $lrecRevisionPapers = $submittedFiles->whereNotIn('document_type', [
                                    \App\Models\ProposalVersionFile::TYPE_HEAD_UPLOAD,
                                    \App\Models\ProposalVersionFile::TYPE_COMMENT_RESPONSE,
                                    ...\App\Models\ProposalVersionFile::GENERATED_ASSESSMENT_FORM_TYPES,
                                ]);
                                $lrecSelectedPaperIds = old('revision_file_ids', $lrecRevisionPapers->where('document_type', \App\Models\ProposalVersionFile::TYPE_DETAILED_PROPOSAL)->pluck('id')->all());
                            @endphp
                            @if ($lrecRevisionPapers->isNotEmpty())
                                <fieldset class="space-y-3">
                                    <legend class="text-sm font-semibold text-gray-900 dark:text-white">Papers to revise</legend>
                                    <p class="text-sm text-gray-600 dark:text-slate-300">Select each paper affected by the committee comments. The Detailed Proposal is requested when no selection is provided.</p>
                                    @foreach ($lrecRevisionPapers as $file)
                                        <label class="flex min-h-11 items-center gap-3 text-sm text-gray-700 dark:text-slate-200">
                                            <input type="checkbox" name="revision_file_ids[]" value="{{ $file->id }}" @checked(in_array($file->id, $lrecSelectedPaperIds)) class="h-4 w-4 rounded border-gray-300 text-red-700 focus:ring-red-700 dark:border-slate-600 dark:bg-slate-950">
                                            {{ $file->label() }}
                                        </label>
                                    @endforeach
                                    @error('revision_file_ids')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
                                    @error('revision_file_ids.*')<p class="text-sm font-semibold text-red-600">{{ $message }}</p>@enderror
                                </fieldset>
                            @endif
                            @include('topics.partials.lrec-comments', ['initialCommitteeComments' => [['reviewer' => 'LREC committee', 'location' => '', 'comment' => '']]])
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-red-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-800">Send LREC comments to faculty</button>
                        </form>
                    @elseif ($topic->status === \App\Models\TopicProposal::STATUS_LREC_QUEUED)
                        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-slate-300">This proposal is awaiting its LREC presentation. After the presentation, open the review stage to record committee comments.</p>
                        <form method="POST" action="{{ route('research_secretary.topics.lrec-review.start', $topic) }}" class="mt-4">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-red-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-800">Presentation complete — record comments</button>
                        </form>
                    @elseif ($topic->status === 'revision_requested')
                        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-slate-300">The LREC comments have been sent. The faculty member is preparing a revised submission; the Comment Response paper is available in the project folder and decision history.</p>
                    @else
                        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-slate-300">The faculty revision has been submitted. The Research Head will review the response and record the next LREC outcome.</p>
                    @endif
                </section>
            @endif
            @if (! $isResearchHead && ! $canViewLrecProposal && ! $isFacultyRevision)
                <div class="rounded-2xl border border-slate-300 bg-gray-50 p-5 sm:p-6">
                    <h3 class="text-lg font-black text-gray-900">What happens next</h3>
                    <p class="mt-2 max-w-4xl text-sm leading-6 text-gray-700">
                        @if ($topic->status === 'revision_requested')
                            The Research Head requested changes. Review the highlighted comments and file-specific instructions, then replace only the files marked for revision.
                        @elseif (! $hasApprovedAssessments && ($topic->isAwaitingNoticeToProceed() || $topic->status === \App\Models\TopicProposal::STATUS_READY_FOR_SIGNATURE))
                            The Research Head needs to verify the assessments for the latest proposal version before the Notice to Proceed can be issued.
                        @elseif ($topic->isAwaitingNoticeToProceed())
                            Final signing is complete. Wait for the Research Office Secretary to issue the Notice to Proceed before beginning the project or entering monitoring.
                        @elseif ($topic->isCompletedProject())
                            This project is complete and archived. Its approved papers, Notice to Proceed, and previous monitoring records remain available as read-only records.
                        @elseif ($topic->status === 'approved')
                            Your Notice to Proceed has been issued. The proposal is now an active research project and monitoring is open.
                        @elseif ($topic->status === \App\Models\TopicProposal::STATUS_READY_FOR_SIGNATURE)
                            The Research Office Secretary will release the verified papers and the signed Notice to Proceed together.
                        @elseif ($topic->status === 'lrec_queued')
                            Initial review is complete. Await the LREC presentation schedule from the research office.
                        @elseif ($topic->status === 'lrec_review')
                            The proposal is under LREC review. The research office will share committee revisions or move it to signing.
                        @elseif ($topic->status === 'rejected')
                            This proposal received a final rejection.
                        @else
                            The proposal is with the Research Head. You will be notified when a decision or revision request is shared.
                        @endif
                    </p>
                </div>
            @endif

            @if ($isResearchHead && $topic->status === \App\Models\TopicProposal::STATUS_GAD_REVIEW && $headUploadWorkspace)
                <x-research-head-file-workspace :topic="$topic" :workspace="$headUploadWorkspace" :return-to-review="true" />
            @endif

            @if ($isResearchHead && $topic->status === 'lrec_queued')
                <section data-lrec-waiting-workspace aria-labelledby="lrec-waiting-heading" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-950">
                    <div class="grid lg:grid-cols-[minmax(0,1fr)_21rem]">
                        <div class="p-5 sm:p-7">
                            <div class="flex items-start gap-4">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-red-700 dark:bg-slate-800 dark:text-red-300" aria-hidden="true">
                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="5" width="16" height="15" rx="2" /><path stroke-linecap="round" d="M8 3v4m8-4v4M4 10h16m-11 5h6" /></svg>
                                </span>
                                <div class="min-w-0">
                                    <h3 id="lrec-waiting-heading" class="text-xl font-bold tracking-tight text-gray-950 dark:text-white">Awaiting LREC presentation</h3>
                                    <p class="mt-2 max-w-2xl text-sm leading-6 text-gray-600 dark:text-gray-300">Initial review is complete and this proposal has been sent to LREC. The next decision can be recorded after the presentation.</p>
                                    @if ($latestVersion)
                                        <p class="mt-3 text-xs font-semibold text-gray-500 dark:text-gray-400">Project · Version {{ $latestVersion->version_number }} · {{ $proposalPaperCount }} proposal {{ \Illuminate\Support\Str::plural('paper', $proposalPaperCount) }}{{ $assessmentFormCount > 0 ? ' + '.$assessmentFormCount.' assessment '.\Illuminate\Support\Str::plural('form', $assessmentFormCount) : '' }}</p>
                                    @endif
                                </div>
                            </div>

                            <ol aria-label="LREC review progress" class="mt-6 grid gap-3 border-t border-gray-100 pt-5 dark:border-gray-800 sm:grid-cols-3 sm:gap-4">
                                <li class="flex items-center gap-3 text-sm">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300" aria-hidden="true"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m5 12 4 4L19 6" /></svg></span>
                                    <span><span class="block font-semibold text-gray-900 dark:text-white">Initial review</span><span class="block text-xs text-gray-500 dark:text-gray-400">Complete</span></span>
                                </li>
                                <li class="flex items-center gap-3 text-sm" aria-current="step">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 border-red-700 bg-gray-100 text-red-700 dark:border-red-400 dark:bg-slate-800 dark:text-red-300" aria-hidden="true"><span class="h-2 w-2 rounded-full bg-current"></span></span>
                                    <span><span class="block font-semibold text-gray-900 dark:text-white">Presentation</span><span class="block text-xs font-semibold text-red-700 dark:text-red-300">Awaiting LREC</span></span>
                                </li>
                                <li class="flex items-center gap-3 text-sm">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border border-gray-300 text-xs font-bold text-gray-500 dark:border-gray-700 dark:text-gray-400" aria-hidden="true">3</span>
                                    <span><span class="block font-semibold text-gray-900 dark:text-white">Committee outcome</span><span class="block text-xs text-gray-500 dark:text-gray-400">Next</span></span>
                                </li>
                            </ol>
                        </div>

                        <div class="flex flex-col justify-between gap-5 border-t border-gray-200 bg-gray-50 p-5 dark:border-gray-800 dark:bg-gray-900 lg:border-l lg:border-t-0 sm:p-7">
                            <div>
                                <h4 class="text-base font-bold text-gray-950 dark:text-white">After the presentation</h4>
                                <p class="mt-2 text-sm leading-6 text-gray-600 dark:text-gray-300">Continue here to record the committee’s comments or its clearance for signing.</p>
                            </div>
                            <div class="grid gap-2">
                                <form action="{{ route('research_head.topics.updateStatus', $topic) }}" method="POST">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="lrec_review">
                                    <input type="hidden" name="redirect_to" value="topic">
                                    <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-red-700 px-4 py-2.5 text-sm font-bold text-white transition hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900">Presentation complete — record outcome</button>
                                </form>
                                <button type="button" @click="$dispatch('open-project-documents')" class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-gray-800 transition hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 focus-visible:ring-offset-2 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100 dark:hover:bg-gray-800 dark:focus-visible:ring-offset-gray-900">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75A2.25 2.25 0 0 1 6 4.5h3.19c.597 0 1.17.237 1.591.659l1.06 1.06c.422.422.994.659 1.591.659H18A2.25 2.25 0 0 1 20.25 9.13v7.62A2.25 2.25 0 0 1 18 19H6a2.25 2.25 0 0 1-2.25-2.25v-10Z" /></svg>
                                    Open project folder
                                </button>
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            @if ($canDecide && $researchHeadDecisionOptions !== [])
                <section x-data="{ open: true }" data-review-decision-disclosure data-initially-open="true" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-950" data-latest-review-version="{{ $latestVersion?->version_number }}" data-latest-review-version-id="{{ $latestVersion?->id }}">
                    <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="review-decision-content" class="flex min-h-12 w-full items-center justify-between gap-4 px-5 py-3 text-left hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700 dark:hover:bg-gray-900 sm:px-6">
                        <span class="text-base font-bold text-gray-950 dark:text-white">{{ $topic->review_stage === 'lrec' ? 'Record the LREC outcome' : ($topic->status === \App\Models\TopicProposal::STATUS_GAD_REVIEW ? 'Record the review outcome' : 'Record the Research Head decision') }}</span>
                        <svg :class="open ? 'rotate-180' : ''" class="h-5 w-5 text-gray-500 transition-transform motion-reduce:transition-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                    </button>
                    <div id="review-decision-content" x-show="open" x-cloak x-transition class="border-t border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950">
                        <form
                            id="research-head-decision-form"
                            action="{{ route('research_head.topics.updateStatus', $topic) }}"
                            method="POST"
                            x-data="{
                                submitting: false,
                                researchHeadClearanceConfirmed: @js((bool) old('research_head_clearance_confirmed')),
                                initialClearanceConfirmed: @js((bool) old('initial_clearance_confirmed')),
                                lrecClearanceConfirmed: @js((bool) old('lrec_clearance_confirmed')),
                                rejectionConfirmed: @js((bool) old('rejection_confirmed')),
                                async submitDecision(event) {
                                    const form = event.currentTarget;
                                    if (this.submitting || !form.reportValidity()) return;

                                    const confirmation = {
                                        rejected: {
                                            title: 'Reject this proposal?',
                                            text: 'This closes the submission and shares the rejection reason with the faculty member. It cannot continue to signing.',
                                            confirmButtonText: 'Reject proposal',
                                            confirmButtonColor: '#dc2626',
                                        },
                                    }[this.decision];

                                    if (confirmation) {
                                        const result = await window.Swal.fire({
                                            icon: 'warning',
                                            ...confirmation,
                                            showCancelButton: true,
                                            cancelButtonText: 'Go back',
                                            reverseButtons: true,
                                            focusCancel: true,
                                        });
                                        if (!result.isConfirmed) return;
                                    }

                                    this.submitting = true;
                                    HTMLFormElement.prototype.submit.call(form);
                                },
                            }"
                            @submit.prevent="submitDecision"
                            class="space-y-5 p-5 sm:p-6"
                        >
                            @csrf @method('PATCH')
                            @if ($errors->any())
                                <div role="alert" class="text-sm text-red-700 dark:text-red-300">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
                            @endif
                            <input type="hidden" name="redirect_to" value="topic">
                            <fieldset>
                                <legend class="sr-only">Review decision</legend>
                                <div class="flex flex-wrap gap-2" data-review-decision-options>
                                    @foreach ($researchHeadDecisionOptions as $decisionValue => $decisionLabel)
                                        <label
                                            class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-4 py-2.5 text-base font-semibold transition focus-within:ring-2 focus-within:ring-red-600 focus-within:ring-offset-2 dark:focus-within:ring-offset-gray-900"
                                            :class="decision === @js($decisionValue) ? 'border-red-700 bg-brand-wash text-red-800 dark:border-red-500 dark:bg-slate-700 dark:text-red-200' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800'"
                                        >
                                            <input class="h-4 w-4 border-gray-400 text-red-700 focus:ring-red-600" type="radio" name="status" value="{{ $decisionValue }}" x-model="decision" required>
                                            {{ $decisionLabel }}
                                        </label>
                                    @endforeach
                                </div>
                                @error('status')<p class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
                            </fieldset>

                            <section x-show="decision === 'gad_review'" x-cloak>
                                <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-slate-200">
                                    <input type="checkbox" name="research_head_clearance_confirmed" value="1" x-model="researchHeadClearanceConfirmed" :disabled="decision !== 'gad_review'" :required="decision === 'gad_review'" class="mt-1 rounded border-gray-300 text-red-700">
                                    <span>I reviewed the latest proposal version and confirm that all Research Head comments have been addressed. This version may proceed to the GAD Office.</span>
                                </label>
                            </section>
                            <section x-show="decision === 'lrec_queued'" x-cloak>
                                <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-slate-200">
                                    <input type="checkbox" name="initial_clearance_confirmed" value="1" x-model="initialClearanceConfirmed" :disabled="decision !== 'lrec_queued'" :required="decision === 'lrec_queued'" class="mt-1 rounded border-gray-300 text-red-700">
                                    <span>A passing GAD Office assessment and the co-evaluator’s Narrative Evaluation are recorded for this version.</span>
                                </label>
                            </section>
                            <section x-show="decision === 'ready_for_signature'" x-cloak class="space-y-3">
                                <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-slate-200">
                                    <input type="checkbox" name="lrec_clearance_confirmed" value="1" x-model="lrecClearanceConfirmed" :disabled="decision !== 'ready_for_signature'" :required="decision === 'ready_for_signature'" class="mt-1 rounded border-gray-300 text-red-700">
                                    <span>LREC has cleared this version and all committee comments have been addressed.</span>
                                </label>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                        <p class="text-sm font-semibold text-gray-900 dark:text-white">Required signed proposal papers</p>
                                        <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-slate-200">
                                            @foreach ($submittedFiles->whereIn('document_type', \App\Services\ProposalSignatureWorkflow::FACULTY_DOCUMENT_TYPES) as $signatureFile)
                                                <li>{{ $signatureFile->label() }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    <div class="rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                        <p class="text-sm font-semibold text-gray-900 dark:text-white">Required signed assessment forms</p>
                                        <ul class="mt-2 space-y-1 text-sm text-gray-700 dark:text-slate-200">
                                            @foreach ($submittedFiles->whereIn('document_type', \App\Models\ProposalVersionFile::GENERATED_ASSESSMENT_FORM_TYPES) as $signatureFile)
                                                <li>{{ $signatureFile->label() }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                                <p class="text-sm leading-6 text-gray-600 dark:text-gray-300">Clearance lets faculty download the three proposal papers for signing. The Secretary verifies and uploads the signed originals. The two completed assessment forms stay on file. Attachment C and Estimated Expense Breakdown do not require signatures.</p>
                            </section>
                            @if ($topic->review_stage === 'lrec')
                                @include('topics.partials.lrec-comments')
                            @endif

                            <section x-show="decision === 'rejected'" x-cloak class="space-y-3" aria-labelledby="rejection-reason-heading">
                                <label id="rejection-reason-heading" class="block text-base font-semibold text-gray-900 dark:text-gray-100" for="rejection_reason">Reason for rejection</label>
                                <textarea id="rejection_reason" name="rejection_reason" rows="4" maxlength="2000" x-bind:required="decision === 'rejected'" aria-describedby="rejection-reason-help" class="block w-full rounded-xl border-gray-300 text-base leading-7 focus:border-red-600 focus:ring-red-600 dark:border-gray-700 dark:bg-gray-900 dark:text-white" placeholder="Explain why this proposal cannot proceed.">{{ old('rejection_reason') }}</textarea>
                                <p id="rejection-reason-help" class="text-sm text-gray-500 dark:text-gray-400">Shared with the faculty member. Maximum 2,000 characters.</p>
                                @error('rejection_reason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                <label class="flex items-start gap-2 text-sm text-gray-700 dark:text-gray-300">
                                    <input id="rejection_confirmed" name="rejection_confirmed" type="checkbox" value="1" x-model="rejectionConfirmed" x-bind:required="decision === 'rejected'" class="mt-0.5 rounded border-gray-400 text-red-700 focus:ring-red-600">
                                    <span>I understand this closes the submission and the rejection is final.</span>
                                </label>
                                @error('rejection_confirmed')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            </section>

                            <p x-show="decision === 'revision_requested'" x-cloak class="text-sm text-gray-600 dark:text-gray-300">Select the papers that need further changes in the document list above.</p>

                            <div data-review-revision-actions class="flex flex-wrap items-center gap-3">
                                <button type="submit" :disabled="submitting || !decision || (decision === 'gad_review' && !researchHeadClearanceConfirmed) || (decision === 'lrec_queued' && !initialClearanceConfirmed) || (decision === 'ready_for_signature' && !lrecClearanceConfirmed) || (decision === 'rejected' && !rejectionConfirmed)" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-red-700 px-6 py-3 text-base font-bold text-white transition hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-600 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                                    <span x-text="submitting ? 'Saving decision…' : ({ rejected: 'Reject proposal', revision_requested: 'Send revision request', gad_review: 'Clear for GAD assessment', lrec_queued: 'For email to LREC', ready_for_signature: 'Proceed to signing' }[decision] || 'Save decision')">Send revision request</span>
                                </button>
                            </div>
                        </form>
                        @if ($latestVersion)
                            <x-modal name="review-comment-response-{{ $topic->id }}" maxWidth="6xl" focusable class="!z-[140]" data-comment-response-preview-modal>
                                <template x-if="show">
                                    <section data-comment-response-preview-content role="dialog" aria-modal="true" aria-labelledby="review-comment-response-heading-{{ $topic->id }}">
                                        <header class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                                            <h3 id="review-comment-response-heading-{{ $topic->id }}" class="text-base font-bold text-gray-950 dark:text-white">Comment Response paper preview</h3>
                                            <button type="button" @click="$dispatch('close')" class="inline-flex min-h-11 shrink-0 items-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-gray-800 hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-700 dark:border-gray-700 dark:bg-gray-950 dark:text-gray-100 dark:hover:bg-gray-800">Close preview</button>
                                        </header>
                                        <x-proposal-revision-pdf :configuration="['pdfUrl' => route('research_head.topics.comment-response-form.pdf', ['topic' => $topic, 'draft_version' => $latestVersion->id]), 'annotations' => [], 'canAnnotate' => false]" loading-label="Loading Comment Response paper…" viewer-label="Comment Response paper" class="!h-[75dvh]" />
                                    </section>
                                </template>
                            </x-modal>
                        @endif
                    </div>
                </section>
            @elseif (Auth::user()->isUsingWorkspace('research_head'))
                @if ($canReturnToRevision || $topic->status === 'approved')
                    <x-proposal-review-summary :topic="$topic" :version="$latestVersion" />
                @elseif ($topic->status === 'revision_requested')
                    <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">
                        <p class="font-bold">Waiting for the faculty revision</p>
                        <p class="mt-1 leading-6">This revision request is locked while the faculty member works. Review the resubmitted version before requesting another round of changes.</p>
                    </div>
                @elseif ($topic->status !== 'lrec_queued')
                    <div class="rounded-2xl bg-gray-100 p-5 text-center text-sm font-bold text-gray-600">This proposal is already {{ $statusLabel }}. No further decision is available.</div>
                @endif
            @endif


        </section>

        @if ($canViewNoticeToProceed && ! $canViewMonitoring)
            <section id="notice-to-proceed-tab" x-show="activeTopicTab === 'notice'" x-cloak role="tabpanel" aria-labelledby="notice-to-proceed-tab-button" class="space-y-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 dark:text-white">{{ $topic->hasIssuedNoticeToProceed() ? 'Released documents' : 'Signing & release' }}</h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-slate-300">
                            @if ($topic->hasIssuedNoticeToProceed())
                                The signed proposal papers and Notice to Proceed are ready for faculty.
                            @elseif (! $hasApprovedAssessments)
                                Release is paused until the assessments for the latest version are complete.
                            @elseif ($canManageNoticeToProceed)
                                Verify the signed originals returned by the faculty member against the cleared version. Upload each signed paper, then prepare and release the signed Notice to Proceed.
                            @else
                                Faculty collect signatures on the cleared papers. The Research Office Secretary verifies the signed originals and releases the scans with the Notice to Proceed.
                            @endif
                        </p>
                    </div>
                </div>
                @if (($isResearchHead || $canViewSigningDocuments) && $headUploadWorkspace)
                    <x-research-head-file-workspace :topic="$topic" :workspace="$headUploadWorkspace" />
                @endif
                @include('topics.partials.notice-to-proceed')

            </section>
        @endif

        <section id="version-history-tab" x-show="activeTopicTab === 'history'" x-cloak role="tabpanel" aria-labelledby="version-history-tab-button" class="space-y-5">
            @if ($reviewDocuments->isNotEmpty())
                <section x-data="{ open: false }" data-review-documents-disclosure data-initially-open="false" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-950">
                    <button type="button" @click="open = !open" :aria-expanded="open" aria-controls="review-documents-content" class="flex min-h-11 w-full items-center justify-between gap-4 px-5 py-3 text-left transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-red-700 dark:hover:bg-gray-900 sm:px-6">
                        <span class="text-sm font-semibold text-gray-950 dark:text-white">Research Head documents <span class="ml-2 font-normal text-gray-500 dark:text-gray-400">{{ $reviewDocuments->count() }} documents</span></span>
                    <svg :class="open ? 'rotate-180' : ''" class="h-5 w-5 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                </button>
                    <div id="review-documents-content" x-show="open" x-cloak x-transition class="border-t border-gray-100 dark:border-gray-800">
                        <div class="divide-y divide-gray-100">
                            @foreach ($reviewDocuments as $reviewDocument)
                            @php
                                $reviewDocumentAvailable = $availableReviewDocumentIds->contains($reviewDocument->id);
                                $reviewDocumentViewable = $viewableReviewDocumentIds->contains($reviewDocument->id);
                                $documentDecision = $reviewDocument->source_data['decision'] ?? null;
                                $documentPurpose = $reviewDocument->source_data['purpose'] ?? null;
                            @endphp
                            <article class="flex flex-col gap-4 px-5 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="text-lg font-bold text-gray-950 dark:text-white">{{ $reviewDocument->label() }}</h4>
                                        @if ($documentDecision)
                                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-black text-red-700">{{ str($documentDecision)->replace('_', ' ')->title() }}</span>
                                        @endif
                                        @if ($documentPurpose)
                                            <span class="rounded-full px-2.5 py-1 text-xs font-black {{ $documentPurpose === \App\Models\ProposalVersionFile::HEAD_UPLOAD_PURPOSE_SIGNED ? 'bg-gray-950 text-white dark:bg-white dark:text-gray-950' : ($documentPurpose === \App\Models\ProposalVersionFile::HEAD_UPLOAD_PURPOSE_REVISION ? 'bg-gray-100 text-red-800 dark:bg-slate-800 dark:text-red-200' : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200') }}">{{ $reviewDocument->headUploadPurposeLabel() }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-1 break-all text-sm font-semibold text-gray-600">{{ $reviewDocument->original_filename }}</p>
                                    <p class="mt-1 text-sm leading-6 text-gray-500 dark:text-gray-400">Shared by {{ $reviewDocument->uploadedBy?->name ?? 'Research Head' }} on {{ $reviewDocument->created_at->format('M j, Y g:i A') }}</p>
                                </div>
                                <div class="flex w-full shrink-0 gap-2 sm:w-auto">
                                    @if ($reviewDocumentViewable)
                                        <a href="{{ route('topics.versions.files.view', [$topic, $latestVersion, $reviewDocument]) }}" target="_blank" rel="noopener" class="inline-flex flex-1 items-center justify-center rounded-xl border border-gray-300 bg-white px-4 py-2.5 text-sm font-bold text-gray-700 hover:bg-gray-50 sm:flex-none">View</a>
                                    @endif
                                    @if ($reviewDocumentAvailable)
                                        <a href="{{ route('topics.versions.files.download', [$topic, $latestVersion, $reviewDocument]) }}" class="inline-flex flex-1 items-center justify-center rounded-xl bg-gray-900 px-4 py-2.5 text-sm font-bold text-white hover:bg-gray-800 sm:flex-none">Download</a>
                                    @endif
                                </div>
                            </article>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            <section x-show="decisionHistoryOpen" x-cloak x-transition data-decision-history data-initially-open="false" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-950">
                <h3 class="px-5 py-3 text-sm font-semibold text-gray-950 dark:text-white sm:px-6">Decision history <span class="ml-2 font-normal text-gray-500 dark:text-gray-400">{{ $decisionReviews->count() }} {{ str('decision')->plural($decisionReviews->count()) }}</span></h3>
                <div id="decision-history-list" class="max-h-[42rem] overflow-y-auto overscroll-contain border-t border-gray-100 dark:border-gray-800" data-decision-history-list>
                    @if ($decisionReviews->isNotEmpty())
                        <ol class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($decisionReviews as $review)
                            <li class="p-5 sm:p-6">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="text-lg font-bold text-gray-900 dark:text-gray-100">{{ str($review->decision)->replace('_', ' ')->title() }}</p>
                                        @if ($loop->first)
                                            <span class="rounded-full bg-gray-100 px-2.5 py-1 text-sm font-bold text-red-700 dark:bg-slate-800 dark:text-red-300">Latest</span>
                                        @endif
                                    </div>
                                    <time datetime="{{ $review->created_at->toIso8601String() }}" class="text-sm text-gray-500 dark:text-gray-400">{{ $review->created_at->format('M d, Y h:i A') }}</time>
                                </div>
                                <p class="mt-1 text-sm font-semibold text-gray-500 dark:text-gray-400">{{ $review->reviewer?->name ?? 'Former Research Head' }}</p>
                                @if ($review->comment)
                                    <div class="mt-3 rounded-xl bg-gray-50 p-4 text-base leading-7 text-gray-700 dark:bg-gray-900 dark:text-gray-300">
                                        @if ($review->decision === 'rejected')
                                            <p class="text-sm font-bold text-red-700 dark:text-red-300">Rejection reason</p>
                                        @endif
                                        <p @class(['whitespace-pre-line', 'mt-1' => $review->decision === 'rejected'])>{{ $review->comment }}</p>
                                    </div>
                                @endif
                                <p class="mt-2 text-sm text-gray-500">{{ match ($review->review_stage) { 'lrec' => 'LREC review', 'gad' => 'GAD / Co-evaluator review', default => 'Research Head review' } }}</p>
                                @if ($review->decision === 'revision_requested')
                                    @can('generateCommentResponseForm', $topic)
                                        <p class="mt-3 text-sm leading-6 text-gray-600 dark:text-gray-300">This review’s comments and submitted Faculty responses are collected in the Comment Response paper.</p>
                                        <button type="button" @click="$dispatch('open-modal', 'history-comment-response-{{ $review->id }}')" aria-haspopup="dialog" class="mt-2 inline-flex min-h-11 items-center justify-center rounded-xl border border-red-700 bg-white px-4 py-2.5 text-sm font-bold text-red-800 hover:bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700 dark:border-red-500 dark:bg-slate-900 dark:text-red-200 dark:hover:bg-slate-800">View this review’s Comment Response Paper</button>
                                        <x-modal name="history-comment-response-{{ $review->id }}" maxWidth="6xl" focusable class="!z-[140]" data-history-comment-response-preview>
                                            <template x-if="show">
                                                <section role="dialog" aria-modal="true" aria-labelledby="history-comment-response-heading-{{ $review->id }}">
                                                    <header class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                                                        <h3 id="history-comment-response-heading-{{ $review->id }}" class="text-base font-bold text-gray-950 dark:text-white">Comment Response paper · {{ $review->created_at->format('M j, Y') }}</h3>
                                                        <button type="button" @click="$dispatch('close')" class="inline-flex min-h-11 items-center rounded-xl border border-gray-300 px-4 py-2 text-sm font-bold text-gray-800 hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700 dark:border-gray-700 dark:text-gray-100 dark:hover:bg-gray-800">Close preview</button>
                                                    </header>
                                                     <x-proposal-revision-pdf :configuration="['pdfUrl' => route(($isResearchHead ? 'research_head' : ($isResearchOffice ? 'research_coordinator' : (Auth::user()->isUsingWorkspace('research_secretary') ? 'research_secretary' : 'faculty'))).'.topics.comment-response-form.pdf', ['topic' => $topic, 'review' => $review->id]), 'annotations' => [], 'canAnnotate' => false]" loading-label="Loading Comment Response paper…" viewer-label="Comment Response paper" class="!h-[75dvh]" />
                                                </section>
                                            </template>
                                        </x-modal>
                                    @endcan
                                    @foreach ($review->committee_comments ?? [] as $commentIndex => $committeeComment)
                                        <div class="mt-3 rounded-xl border border-gray-200 p-4 text-base leading-7 dark:border-slate-700">
                                            <p class="text-sm text-gray-500">{{ $committeeComment['location'] ?? '' }}</p>
                                            <p class="mt-2 whitespace-pre-line">{{ $committeeComment['comment'] }}</p>
                                            @if ($answer = ($review->feedback_responses['committee_'.$commentIndex] ?? null))
                                                <p class="mt-2 font-semibold">Faculty response</p><p class="whitespace-pre-line">{{ $answer['response'] }}</p><p class="text-sm text-gray-500">{{ $answer['remarks'] ?? '' }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                @endif
                                @if ($review->fileRevisions->isNotEmpty())
                                    <div class="mt-3 space-y-2">
                                        @foreach ($review->fileRevisions as $fileRevision)
                                            @php
                                                $annotationVersion = $topic->versions->firstWhere('id', $fileRevision->file?->proposal_version_id);
                                            @endphp
                                            <div class="rounded-xl border px-4 py-4 text-base {{ $fileRevision->resolved_at ? 'border-gray-300 bg-gray-100 text-gray-800 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200' : 'border-slate-300 bg-gray-50 text-red-900 dark:border-slate-600 dark:bg-slate-800 dark:text-red-200' }}">
                                                <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-bold">{{ $fileRevision->file?->label() ?? str($fileRevision->document_type)->replace('_', ' ')->title() }}</span><span class="text-sm font-bold">{{ ! $fileRevision->resolved_at ? 'Revision required' : ($fileRevision->resolution_type === 'no_file_change' ? 'Resolved — no file change' : 'Resolved — revised file') }}</span></div>
                                                <p class="mt-1 text-sm opacity-75">{{ $fileRevision->original_filename }}</p>
                                                @if ($fileRevision->revision_note)<p class="mt-2 leading-6">{{ $fileRevision->revision_note }}</p>@endif
                                                @if ($fileRevision->resolved_at && $fileRevision->faculty_response)<div class="mt-3 rounded-lg border border-blue-200 bg-blue-50 p-3 text-blue-900 dark:border-blue-900 dark:bg-blue-950/30 dark:text-blue-200"><p class="text-sm font-bold">Faculty response</p><p class="mt-1 whitespace-pre-line leading-7">{{ $fileRevision->faculty_response }}</p></div>@endif
                                                @if ($fileRevision->annotations->isNotEmpty() && $annotationVersion && $fileRevision->file)
                                                    @php
                                                        $firstAnnotation = $fileRevision->annotations->sortBy([['page_number', 'asc'], ['id', 'asc']])->first();
                                                        $annotationDeepLink = route('topics.versions.files.annotations.index', [$topic, $annotationVersion, $fileRevision->file]).'?annotation='.$firstAnnotation->id.'#proposal-review';
                                                    @endphp
                                                    <a href="{{ $annotationDeepLink }}" class="mt-3 inline-flex min-h-11 items-center rounded-xl bg-red-700 px-4 py-2.5 text-sm font-bold text-white hover:bg-red-800">View {{ $fileRevision->annotations->count() }} highlighted comment(s)</a>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </li>
                        @endforeach
                        </ol>
                    @else
                        <p class="p-6 text-center text-sm text-gray-500 dark:text-gray-400">No Research Head decision has been recorded.</p>
                    @endif
                </div>
            </section>

            @if ($topic->status === 'revision_requested')
                <section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-amber-950 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-100" data-working-revision-status>
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-xl font-bold">{{ $isFacultyRevision ? 'Revision in progress' : 'Faculty revision in progress' }}</h3>
                                <span class="rounded-full bg-amber-200/70 px-2.5 py-1 text-sm font-bold text-amber-900 dark:bg-amber-900 dark:text-amber-100">Working draft</span>
                            </div>
                            @if ($isFacultyRevision)
                                <p class="mt-2 text-base leading-7">Your editor changes, including added images, stay in this private working revision. They are not part of Version {{ $latestVersion?->version_number ?? 1 }}.</p>
                                <p class="mt-1 text-base font-semibold leading-7">Submitting the revision creates Version {{ ($latestVersion?->version_number ?? 1) + 1 }}, sends it to the Research Head, and enables the comparison below.</p>
                            @else
                                <p class="mt-2 text-base leading-7">Version {{ $latestVersion?->version_number ?? 1 }} remains the latest submission while the faculty member works. The Research Head receives the changes only after the faculty submits the revision.</p>
                            @endif
                        </div>
                        @if ($isFacultyRevision)
                            <a href="{{ route('faculty.topics.revision', $topic) }}" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-amber-950 px-4 py-2.5 text-sm font-bold text-white hover:bg-black focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-950 dark:bg-amber-100 dark:text-amber-950">Continue revision</a>
                        @endif
                    </div>
                </section>
            @endif

            <section class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-6 py-4">
                    <h3 class="text-lg font-black text-gray-900">Submitted version comparison</h3>
                    <p class="mt-1 text-sm text-gray-600 dark:text-slate-400">Compare the saved sections and figures in submitted ATHENA papers. Uploaded and older PDFs are compared at file level. Highlighted passages were added, removed, or revised; both submitted versions remain available below.</p>
                </div>
                @if ($previousVersion && $latestVersion)
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-100 text-left text-sm">
                            <thead class="bg-gray-50 text-xs font-black uppercase tracking-wider text-gray-500"><tr><th class="px-5 py-3">Field</th><th class="px-5 py-3">Version {{ $previousVersion->version_number }}</th><th class="px-5 py-3">Version {{ $latestVersion->version_number }}</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($comparisonRows as $row)
                                    <tr class="{{ $row['changed'] ? 'bg-gray-50 dark:bg-slate-800' : '' }}"><th class="px-5 py-3 font-black text-gray-700">{{ $row['label'] }} @if ($row['changed'])<span class="ml-1 text-xs uppercase text-red-700 dark:text-red-400">Changed</span>@endif</th><td class="max-w-xs px-5 py-3 text-gray-500">{{ $row['previous'] }}</td><td class="max-w-xs px-5 py-3 font-semibold text-gray-700">{{ $row['latest'] }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="border-t border-gray-100 p-5">
                        <p class="text-sm font-black text-gray-700">Files changed in version {{ $latestVersion->version_number }}</p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @forelse ($latestVersion->files->where('is_carried_forward', false)->whereNotIn('document_type', [\App\Models\ProposalVersionFile::TYPE_COMMENT_RESPONSE, \App\Models\ProposalVersionFile::TYPE_HEAD_UPLOAD]) as $file)
                                <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-bold text-red-700 dark:bg-slate-800 dark:text-red-300">{{ $file->label() }}</span>
                            @empty
                                <span class="text-xs text-gray-400">No submitted documents were replaced.</span>
                            @endforelse
                        </div>
                    </div>
                    <x-proposal-version-content-comparison :papers="$contentComparisons" :previous-number="$previousVersion->version_number" :latest-number="$latestVersion->version_number" />
                @else
                    <div class="p-8 text-center">
                        <p class="text-base font-bold text-gray-700">Only one submitted version</p>
                        <p class="mt-1 text-sm text-gray-500">
                            @if ($topic->status === 'revision_requested')
                                The current revision is still a working draft. This comparison appears after the faculty submits it as Version {{ ($latestVersion?->version_number ?? 1) + 1 }}.
                            @else
                                A comparison appears after the first revision is submitted.
                            @endif
                        </p>
                    </div>
                @endif
            </section>

            @include('topics.partials.version-history', ['topic' => $topic, 'expanded' => true])
        </section>

        @if ($canViewMonitoring)
            <section id="project-monitoring-tab" x-show="activeTopicTab === 'monitoring'" x-cloak role="tabpanel" aria-labelledby="project-monitoring-tab-button">
                @include('topics.partials.project-monitoring')
            </section>
            @if ($canViewFinal)
                <section id="final-deliverables-tab" x-show="activeTopicTab === 'final'" x-cloak role="tabpanel" aria-labelledby="final-deliverables-tab-button">
                    <x-final-project-deliverables :topic="$topic" :rows="$projectDocumentLibrary['final_deliverables']" />
                </section>
            @endif
        @endif

        <section id="project-files-tab" x-show="activeTopicTab === 'files'" x-cloak role="tabpanel" aria-labelledby="project-files-tab-button">
            <x-project-document-drawer :topic="$topic" :library="$projectDocumentLibrary" :inline="true" />
        </section>

        <x-back-link
            fixed
            x-ref="workspaceBackLink"
            x-show="!$store.researchAssistant.drawerOpen && !$store.researchAssistant.workspaceOpen"
            x-cloak
            data-topic-workspace-back-link
            href="{{ route($workspaceBackRoute) }}"
        >{{ $workspaceBackLabel }}</x-back-link>
    </div>
</x-app-layout>
