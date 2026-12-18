@props(['topic', 'preparedReport' => null, 'narrativeReportDraft' => null, 'standalone' => false, 'progressDefaults' => [], 'terminalDefaults' => [], 'terminalEvidence' => [], 'quarterOptions' => [], 'selectedReportingDate' => null, 'draftRecoveryState' => null])
@php
    $reportType = $preparedReport?->report_type ?? request('report_type', data_get($narrativeReportDraft?->source_data, 'report_type', 'progress'));
    $restoreNarrativeInput = old('report_type') === $reportType;
    $old = fn ($key, $fallback = null) => $restoreNarrativeInput ? old($key, $fallback) : $fallback;
    $draftVersion = (int) $old('draft_version', $narrativeReportDraft?->lock_version ?? 0);
    $draftId = (int) $old('draft_id', $narrativeReportDraft?->id ?? 0);
    $reportLabel = $reportType === 'terminal' ? 'Terminal report' : 'Progress report';
    $schedule = app(\App\Services\MonitoringQuarterService::class);
    $submissionOpen = $reportType === 'terminal' ? $schedule->canSubmitTerminal($topic) : ($selectedReportingDate && $schedule->canSubmitForDate($topic, $selectedReportingDate));
    $submissionOpensAt = $reportType === 'terminal' ? $schedule->terminalOpensAt($topic)?->format('M j, Y') : ($selectedReportingDate ? $schedule->forDate($selectedReportingDate, $topic)['opens_at']->format('M j, Y') : '');
@endphp

@if ($preparedReport)
    <section class="rounded-2xl border border-red-600 bg-gray-50 p-5 dark:border-red-500 dark:bg-slate-950">
        @if ($errors->narrativeProgress->has('preparation'))
            <p class="mb-4 rounded-xl border border-red-600 bg-gray-50 px-4 py-3 text-xs font-semibold text-red-700">{{ $errors->narrativeProgress->first('preparation') }}</p>
        @endif
        <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-sm font-semibold text-gray-950 dark:text-white">{{ $reportLabel }} PDF prepared</p>
                @if ($preparedReport->reporting_period_label)<p class="mt-2 text-base font-semibold text-red-700 dark:text-red-300">{{ $preparedReport->reporting_period_label }} · Version {{ $preparedReport->version_number }}</p>@endif
                <p class="mt-1 max-w-2xl text-sm leading-6 text-gray-700 dark:text-slate-300">Review this exact stored PDF before sending it to the Research Office Secretary. The secretary checks it and handles corrections before forwarding it to the Research Head. To change its contents or figures, discard it and prepare a new file.</p>
                <p class="mt-2 text-[11px] font-semibold text-red-700 dark:text-red-300">Prepared {{ $preparedReport->prepared_at?->format('M d, Y g:i A') }}</p>
            </div>
            @if ($standalone)
                <x-back-link data-paper-cancel-exit href="{{ route('research.show', $topic) }}#project-monitoring">Back to monitoring</x-back-link>
            @endif
            <x-monitoring-action-dock :fixed="$standalone">
                <a href="{{ route('project-narrative-reports.download', $preparedReport) }}" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-gray-300 bg-white px-5 py-3 text-sm font-bold text-gray-900 shadow-sm transition hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2 dark:border-slate-600 dark:bg-slate-900 dark:text-white dark:hover:bg-slate-800">Download prepared PDF</a>
                @if (Auth::id() === $topic->user_id)
                <form method="POST" action="{{ route('project-narrative-reports.submit-prepared', [$topic, $preparedReport]) }}">
                    @csrf
                    <button class="inline-flex min-h-12 items-center justify-center rounded-xl bg-red-700 px-5 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2">Submit to Research Office Secretary</button>
                </form>
                @else
                    <p class="text-sm font-semibold text-red-700 dark:text-red-300">Only the project leader can submit this report.</p>
                @endif
                @if (in_array(Auth::id(), [$topic->user_id, $preparedReport->submitted_by], true))
                <form method="POST" action="{{ route('project-narrative-reports.discard-prepared', [$topic, $preparedReport]) }}">
                    @csrf
                    @method('DELETE')
                    <button class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-300 bg-white px-5 py-3 text-sm font-bold text-red-700 shadow-sm transition hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-600 focus-visible:ring-offset-2 dark:border-slate-600 dark:bg-slate-900 dark:text-red-300 dark:hover:bg-slate-700">Discard</button>
                </form>
                @endif
            </x-monitoring-action-dock>
        </div>
        <x-progress-report-evidence :report="$preparedReport" class="mt-5 border-t border-red-200 pt-4 dark:border-red-900" />
    </section>
@else
@if ($reportType === 'terminal')
    <x-terminal-report-form :topic="$topic" :draft="$narrativeReportDraft" :defaults="$terminalDefaults" :evidence="$terminalEvidence" :standalone="$standalone" :draft-recovery-state="$draftRecoveryState" />
@else
@php
    $proposalDraft = $topic->revisionDraft;
    $draftData = is_array($narrativeReportDraft?->source_data) ? $narrativeReportDraft->source_data : [];
    $researcherNames = collect([$proposalDraft?->project_leader ?: $topic->user->name])
        ->merge($proposalDraft?->members?->pluck('name') ?? collect())
        ->filter()
        ->unique()
        ->implode("\n");
    $approvedStart = $proposalDraft?->planned_start ?? $topic->notice_to_proceed_issued_at?->copy()->startOfDay();
    $approvedEnd = $proposalDraft?->planned_end ?? $approvedStart?->copy()->addMonths((int) $topic->estimated_duration_months);
    $draftData = array_replace($progressDefaults, $draftData);
    $monitoringReportId = $old('monitoring_report_id', $draftData['monitoring_report_id'] ?: ($progressDefaults['monitoring_report_id'] ?? null));
    $linkedMonitoringReport = $monitoringReportId ? app(\App\Services\ProgressReportMonitoringService::class)->forDate($topic, $selectedReportingDate, (int) $monitoringReportId) : null;
    $approvedObjectives = (bool) ($progressDefaults['objectives_from_work_plan'] ?? false);
    $draftData = app(\App\Support\ProgressReportData::class)->normalize($topic, [...$draftData, 'accomplishments' => $old('accomplishments', $draftData['accomplishments'] ?? [])]);
    $blankAccomplishment = ['objective' => '', 'target' => '', 'actual' => '', 'activities' => ''];
    $approvedActivities = collect($progressDefaults['accomplishments'] ?? [])->pluck('activities', 'objective');
    $accomplishmentRows = collect($draftData['accomplishments'] ?? [])
        ->map(function ($row) use ($blankAccomplishment, $approvedActivities) {
            $row = array_merge($blankAccomplishment, is_array($row) ? $row : []);
            $row['activities'] = $row['activities'] ?: $approvedActivities->get($row['objective'], '');

            return $row;
        })
        ->values()->all();
    if ($accomplishmentRows === []) {
        $accomplishmentRows = [$blankAccomplishment];
    }
    $figureRows = $old('figures', $draftData['figures'] ?? []);
    if ($figureRows === []) {
        foreach (array_keys($draftData) as $key) {
            if (preg_match('/^photo_caption_(\d+)$/', $key, $matches) === 1) {
                $index = (int) $matches[1];
                $figureRows[] = ['caption' => $draftData[$key] ?? '', 'section' => $draftData['photo_section_'.$index] ?? 'results_discussion', 'after_paragraph' => $draftData['photo_after_paragraph_'.$index] ?? 0, 'image_id' => $draftData['saved_photo_'.$index] ?? ''];
            }
        }
    }
    $savedImages = app(\App\Services\ReportFigureDraftService::class)->displayImages($topic, [...$draftData, 'figures' => $figureRows]);
    $figureRows = collect($figureRows)->map(fn ($row, $index) => [...(is_array($row) ? \Illuminate\Support\Arr::only($row, ['caption', 'section', 'after_paragraph', 'image_id']) : []), 'previewUrl' => $savedImages['figures'][$index]['image']['preview_url'] ?? '', 'imageName' => $savedImages['figures'][$index]['image']['name'] ?? ''])->values()->all();
    $defaultSubmissionDate = array_key_exists('submission_date', $draftData) ? $draftData['submission_date'] : now()->toDateString();
    $defaultTrackingNumber = array_key_exists('tracking_number', $draftData) ? $draftData['tracking_number'] : '';
    $defaultResearchers = array_key_exists('researchers', $draftData) ? $draftData['researchers'] : $researcherNames;
    $defaultImplementationStart = array_key_exists('implementation_start', $draftData) ? $draftData['implementation_start'] : $approvedStart?->toDateString();
    $defaultImplementationEnd = array_key_exists('implementation_end', $draftData) ? $draftData['implementation_end'] : $approvedEnd?->toDateString();
    $defaultFundingAgency = array_key_exists('funding_agency', $draftData) ? $draftData['funding_agency'] : 'Batangas State University';
    $defaultPreparedByDate = array_key_exists('prepared_by_date_signed', $draftData) ? $draftData['prepared_by_date_signed'] : '';
@endphp

<section
    class="rounded-2xl border border-slate-300 bg-gray-50 dark:border-slate-600 dark:bg-slate-950"
    data-proposal-paper-workspace
    data-monitoring-paper-workspace
    data-narrative-progress-autosave="true"
    x-data="narrativeProgressReportForm({
        initialAccomplishments: @js($accomplishmentRows),
        evidenceUrlTemplate: @js(route('project-narrative-reports.evidence', ['topic' => $topic, 'evidence' => '__EVIDENCE__'])),
        initialFigures: @js($figureRows),
        previewUrl: @js(route('project-narrative-reports.preview', $topic)),
        previewTitle: 'Progress Report preview',
        draftSaveUrl: @js(route('project-narrative-reports.draft', $topic)),
        initialDraftVersion: @js($draftVersion),
        initialReportingDate: @js($old('reporting_date', $selectedReportingDate)),
        csrfToken: @js(csrf_token()),
        submissionOpen: @js((bool) $submissionOpen),
        submissionOpensAt: @js($submissionOpensAt),
    })"
>
    @if (! $standalone)
    <header class="flex items-center justify-between gap-3 px-5 py-4 text-lg font-bold text-gray-950 dark:text-white">
        <span>
            Submit {{ strtolower($reportLabel) }}
            <span class="mt-1 block text-xs font-normal text-red-700 dark:text-red-300">BatStateU-REC-RES-02 · Revision 02</span>
        </span>
    </header>
    @endif

    <x-proposal-collaboration-monitor
        :loaded-version="$draftVersion"
        :state-url="route('project-report-drafts.edit-state', ['topic' => $topic, 'kind' => 'progress', 'reportingDate' => $selectedReportingDate, 'source' => 0])"
        :state-scope="$draftRecoveryState['scope'] ?? null"
        :reload-url="route('project-narrative-reports.create', ['topic' => $topic, 'reporting_date' => $selectedReportingDate])"
        label="Progress Report"
        report-recovery
    />

    <x-monitoring-writing-toolbar
        :topic="$topic"
        report-label="Progress Report"
        figures-id="progress-report-figures"
        panel-id="progress-preview-{{ $topic->id }}"
        form-id="progress-form-{{ $topic->id }}"
        save-method="saveNarrativeDraft"
        :standalone="$standalone"
        class="mb-4"
    />

    <div class="proposal-preview-workspace proposal-writing-columns" :class="{ 'proposal-writing-preview-hidden': !previewPaneOpen }" @resize.window.debounce.150ms="resizeProposalPaperPreview()">
    <div class="proposal-edit-pane min-w-0" :inert="previewFullscreen">
    <form id="progress-form-{{ $topic->id }}" x-ref="form" data-narrative-progress-autosave-form data-assistant-report-type="progress-report" data-assistant-report-key="progress-report:topic:{{ $topic->id }}" method="POST" action="{{ route('project-narrative-reports.prepare', $topic) }}" enctype="multipart/form-data" class="space-y-6 border-t border-red-200 bg-white p-5 dark:border-red-950 dark:bg-slate-900" @submit="submitNarrativeReport($event)">
        @csrf
        <input type="hidden" name="draft_version" value="{{ $draftVersion }}">
        <input type="hidden" name="draft_id" value="{{ $draftId }}">
        <input type="hidden" name="recovery_scope" value="{{ $draftRecoveryState['scope'] ?? '' }}">
        <input type="hidden" name="report_type" value="{{ $reportType }}">
        <x-assistant-report-editor :context="['report_type' => 'progress-report', 'topic_id' => $topic->id]" />
        <div class="rounded-xl border border-red-200 bg-white p-4 dark:border-red-900 dark:bg-slate-900">
            <label for="progress-reporting-date" class="block text-base font-semibold text-gray-950 dark:text-white">Reporting quarter</label>
            <p class="mt-1 text-sm leading-6 text-gray-600 dark:text-slate-300">Use the same three-month period as the Monitoring Tool. Submit during the final week, by the period's last day; the final period may be shorter.</p>
            <select id="progress-reporting-date" @input.stop @change="selectReportingPeriod($event)" :aria-busy="switchingPeriod" name="reporting_date" required class="mt-3 block min-h-11 w-full rounded-lg border-gray-300 text-base focus:border-red-700 focus:ring-red-700 dark:border-slate-600 dark:bg-slate-950 dark:text-white">
                <option value="">Choose a quarter</option>
                @foreach ($quarterOptions as $period)
                    <option data-editor-url="{{ route('project-narrative-reports.create', ['topic' => $topic, 'reporting_date' => $period['reporting_date']]) }}" value="{{ $period['reporting_date'] }}" @selected($old('reporting_date', $selectedReportingDate) === $period['reporting_date'])>{{ $period['label'] }} · {{ $period['period'] }}{{ $period['report']?->review_status === 'revision_requested' ? ' · Corrections requested' : '' }}</option>
                @endforeach
            </select>
            @error('reporting_date', 'narrativeProgress')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        </div>

        @if ($errors->narrativeProgress->any())
            <div class="rounded-xl border border-red-600 bg-gray-50 p-4 text-xs text-red-700">
                <p class="font-semibold">Please correct the highlighted progress-report fields.</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($errors->narrativeProgress->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm leading-6 text-gray-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">Attach evidence for each accomplishment before submitting. Reviewers can open these files separately from the PDF.</p>
        <input type="hidden" name="monitoring_report_id" value="{{ $linkedMonitoringReport?->id }}">
        @if ($linkedMonitoringReport)
            <x-progress-report-monitoring :topic="$topic" :monitoring-report="$linkedMonitoringReport" :accomplishments="$accomplishmentRows" />
        @else
            <p class="text-sm leading-6 text-gray-600 dark:text-slate-300">Submit the Monitoring Tool for this quarter first to reuse its accomplishments, calculated progress, and supporting evidence here.</p>
        @endif
        <p data-report-submission-lock x-show="!submissionOpen" class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
            @if ($submissionOpensAt === null)
                Contact the Research Office Secretary to confirm the approved project dates before submitting.
            @else
                Fill and save this draft now. PDF preparation and submission open <span x-text="submissionOpensAt">{{ $submissionOpensAt }}</span>.
            @endif
        </p>

        <div class="grid gap-3 rounded-xl bg-gray-50 p-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="sm:col-span-2">
                <p class="text-sm font-medium text-gray-400">Research project title</p>
                <p class="mt-1 text-base font-bold text-gray-800">{{ $topic->title }}</p>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-400">Project leader</p>
                <p class="mt-1 text-base font-bold text-gray-800">{{ $topic->user->name }}</p>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-400">Approved budget</p>
                <p class="mt-1 text-base font-bold text-gray-800">₱{{ number_format((float) $topic->estimated_budget, 2) }}</p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="progress_submission_date" class="text-sm font-semibold text-gray-600">Submission date</label>
                <x-date-picker id="progress_submission_date" name="submission_date" :value="$old('submission_date', $defaultSubmissionDate)" :restore-old-input="false" :max="now()->toDateString()" required class="mt-1" />
            </div>
            <label class="text-sm font-semibold text-gray-600">Tracking number <span class="font-normal text-gray-400">(optional)</span>
                <input type="text" name="tracking_number" value="{{ $old('tracking_number', $defaultTrackingNumber) }}" maxlength="100" class="mt-1 block w-full rounded-xl border-gray-200 text-base" placeholder="Enter the official tracking number">
            </label>
        </div>

        <section class="grid gap-4 md:grid-cols-2">
            <label class="text-sm font-semibold text-gray-600 md:col-span-2">II. Researchers
                <textarea name="researchers" rows="3" maxlength="1000" required class="mt-1 block w-full rounded-xl border-gray-200 text-base" placeholder="Enter one researcher per line">{{ $old('researchers', $defaultResearchers) }}</textarea>
            </label>
            <div>
                <label for="implementation_start" class="text-sm font-semibold text-gray-600">III. Approved implementation start</label>
                <x-date-picker id="implementation_start" name="implementation_start" :value="$old('implementation_start', $defaultImplementationStart)" :restore-old-input="false" required class="mt-1" />
            </div>
            <div>
                <label for="implementation_end" class="text-sm font-semibold text-gray-600">III. Approved implementation end</label>
                <x-date-picker id="implementation_end" name="implementation_end" :value="$old('implementation_end', $defaultImplementationEnd)" :restore-old-input="false" required class="mt-1" />
            </div>
            <label class="text-sm font-semibold text-gray-600 md:col-span-2">V. Funding agency
                <input type="text" name="funding_agency" value="{{ $old('funding_agency', $defaultFundingAgency) }}" maxlength="255" required class="mt-1 block w-full rounded-xl border-gray-200 text-base">
            </label>
        </section>

        <section class="space-y-4">
            <div>
                <p class="text-lg font-bold text-gray-900">VI. Summary of Accomplishment for the Monitoring Period</p>
                <p class="mt-1 text-sm leading-6 text-slate-600 dark:text-slate-300">
                    @if ($approvedObjectives)
                        The objectives and targets come from the approved work plan. Record this quarter’s progress for each objective, including work that has yet to start.
                    @else
                        Compare each target with what you completed this quarter.
                    @endif
                </p>
            </div>

            <div class="space-y-5">
                <template x-for="(row, index) in accomplishmentRows" :key="row.id">
                    <section data-progress-accomplishment :aria-labelledby="`progress-objective-${row.id}`" class="min-w-0 space-y-4 rounded-lg border border-slate-300 bg-white p-4 sm:p-5 dark:border-slate-600 dark:bg-slate-900">
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                            <h4 :id="`progress-objective-${row.id}`" class="text-lg font-bold text-brand dark:text-white" x-text="'Objective ' + (index + 1)"></h4>
                            @unless ($approvedObjectives)
                                <button type="button" x-cloak x-show="accomplishmentRows.length > 1" @click="removeAccomplishment(index)" class="min-h-10 rounded px-2 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-100 hover:text-brand focus-visible:ring-2 focus-visible:ring-brand dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white dark:focus-visible:ring-white">Remove row</button>
                            @endunless
                        </div>
                        <p x-show="row.activities" x-text="'Planned activities: ' + row.activities" class="whitespace-pre-line text-sm leading-6 text-slate-600 [overflow-wrap:anywhere] dark:text-slate-300"></p>
                        <div data-accomplishment-fields class="grid gap-4 md:grid-cols-2" :class="{ 'lg:grid-cols-3': !previewPaneOpen }">
                            <label class="min-w-0 text-sm font-semibold text-slate-800 dark:text-slate-200">Approved objective
                                <textarea :name="'accomplishments[' + index + '][objective]'" x-model="row.objective" @readonly($approvedObjectives) rows="2" maxlength="1000" required class="mt-2 block min-h-20 w-full resize-y rounded-md border-slate-300 text-base font-normal leading-6 read-only:bg-slate-50 focus:border-brand focus:ring-brand dark:border-slate-600 dark:bg-slate-950 dark:text-white dark:read-only:bg-slate-800 dark:focus:ring-white"></textarea>
                            </label>
                            <label class="min-w-0 text-sm font-semibold text-slate-800 dark:text-slate-200">Target accomplishment
                                <textarea :name="'accomplishments[' + index + '][target]'" x-model="row.target" @readonly($approvedObjectives) rows="2" maxlength="2000" required class="mt-2 block min-h-20 w-full resize-y rounded-md border-slate-300 text-base font-normal leading-6 read-only:bg-slate-50 focus:border-brand focus:ring-brand dark:border-slate-600 dark:bg-slate-950 dark:text-white dark:read-only:bg-slate-800 dark:focus:ring-white" placeholder="Expected result from the work plan"></textarea>
                            </label>
                            <label class="min-w-0 text-sm font-semibold text-slate-800 md:col-span-2 dark:text-slate-200" :class="{ 'lg:col-span-1': !previewPaneOpen }">Actual accomplishment
                                <textarea :name="'accomplishments[' + index + '][actual]'" x-model="row.actual" rows="2" maxlength="{{ \App\Support\ProgressReportData::MAXIMUM_ACCOMPLISHMENT_LENGTH }}" required class="mt-2 block min-h-20 w-full resize-y rounded-md border-slate-300 text-base font-normal leading-6 focus:border-brand focus:ring-brand dark:border-slate-600 dark:bg-slate-950 dark:text-white dark:focus:ring-white" placeholder="What did you complete this quarter?"></textarea>
                            </label>
                        </div>
                        <div data-progress-evidence class="min-w-0 space-y-3 border-t border-slate-200 pt-4 dark:border-slate-700 print:hidden">
                            <input type="hidden" :name="`accomplishments[${index}][evidence_key]`" :value="row.evidence_key">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-baseline gap-x-3">
                                        <h5 class="font-semibold text-slate-900 dark:text-white">Evidence</h5>
                                        <span class="text-sm tabular-nums text-slate-600 dark:text-slate-300" aria-live="polite" x-text="row.evidence.length + ' of 5 files'"></span>
                                    </div>
                                    <p :id="`progress-evidence-help-${row.id}`" class="mt-1 text-sm leading-5 text-slate-600 dark:text-slate-300">PDF, Word, Excel, JPG or PNG. Up to 10 MB per file.</p>
                                </div>
                                <input hidden :id="`progress-evidence-${row.id}`" :name="`accomplishment_evidence[${row.evidence_key}][]`" type="file" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" @change="selectAccomplishmentEvidence(row, $event)">
                                <button type="button" @click="accomplishmentEvidenceInput(row).click()" :aria-describedby="`progress-evidence-help-${row.id}`" :disabled="row.evidence.length >= 5" class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-md bg-brand px-4 py-2 text-sm font-semibold text-white transition-colors enabled:hover:bg-red-800 enabled:active:bg-red-950 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:bg-slate-600 dark:bg-red-700 dark:enabled:hover:bg-red-600 dark:focus-visible:outline-white">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m20.5 11.5-8.6 8.6a6 6 0 0 1-8.5-8.5l9-9a4 4 0 0 1 5.7 5.7l-9 9a2 2 0 0 1-2.8-2.8l8.1-8.1"/></svg>
                                    Attach files
                                </button>
                            </div>
                            <p x-show="row.evidenceError" x-text="row.evidenceError" role="alert" class="text-sm font-semibold text-red-700 dark:text-red-300"></p>
                            <ul x-show="row.evidence.length || row.pendingEvidenceFiles.length" class="divide-y divide-slate-200 rounded-md bg-slate-50 px-3 dark:divide-slate-600 dark:bg-slate-800">
                                <template x-for="file in row.evidence" :key="file.id">
                                    <li class="flex min-w-0 items-center gap-3 py-1">
                                        <input type="hidden" :name="`accomplishments[${index}][evidence_ids][]`" :value="file.id">
                                        <a :href="evidenceUrl(file.id)" class="inline-flex min-h-11 min-w-0 items-center gap-2 rounded text-sm font-semibold text-brand underline underline-offset-4 hover:text-red-700 focus-visible:ring-2 focus-visible:ring-brand dark:text-white dark:hover:text-slate-200 dark:focus-visible:ring-white">
                                            <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Zm0 0v6h6M8 12h8m-8 4h5"/></svg>
                                            <span class="min-w-0 [overflow-wrap:anywhere]" x-text="file.name"></span>
                                        </a>
                                        <button type="button" @click="removeAccomplishmentEvidence(row, file.id)" :aria-label="`Remove ${file.name}`" class="ml-auto inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center gap-1.5 rounded px-1 text-sm font-medium text-slate-600 transition-colors hover:bg-slate-200 hover:text-brand focus-visible:ring-2 focus-visible:ring-brand dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-white dark:focus-visible:ring-white">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M9 6V3h6v3m4 0-1 14a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1L5 6m5 4v7m4-7v7"/></svg>
                                            <span class="hidden sm:inline">Remove</span>
                                        </button>
                                    </li>
                                </template>
                                <template x-for="(file, fileIndex) in row.pendingEvidenceFiles" :key="fileIndex">
                                    <li class="py-3 text-sm text-slate-600 [overflow-wrap:anywhere] dark:text-slate-300" x-text="file.name + ' (waiting to save)'"></li>
                                </template>
                            </ul>
                            <button type="button" x-show="row.pendingEvidenceFiles.length" @click="clearPendingAccomplishmentEvidence(row)" class="secondary-action">Clear selected files</button>
                        </div>
                    </section>
                </template>
            </div>
            @unless ($approvedObjectives)
                <button type="button" @click="addAccomplishment" class="inline-flex min-h-11 items-center rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-brand hover:border-red-700 hover:bg-gray-100 dark:border-slate-600 dark:text-red-200">Add accomplishment row</button>
            @endunless
        </section>

        <section class="space-y-4">
            <div>
                <p class="text-lg font-bold text-gray-900">Narrative sections</p>
                <p class="mt-1 text-sm text-gray-600">Update the proposal text to reflect the work completed this quarter.</p>
            </div>
            @foreach ([
                'introduction' => 'VII. Introduction',
                'rationale' => 'VIII. Rationale',
                'objectives' => 'VIII. Objectives',
                'methodology' => 'IX. Methodology',
                'results_discussion' => 'X. Results and Discussion',
            ] as $field => $label)
                <label class="block text-sm font-semibold text-gray-600">{{ $label }}
                    <textarea name="{{ $field }}" @readonly($field === 'objectives' && filled($progressDefaults['objectives'])) rows="4" maxlength="{{ config('detailed_proposal.maximum_narrative_length') }}" required class="mt-2 block w-full rounded-xl border-gray-200 text-base leading-7 dark:border-slate-700 dark:bg-slate-950 dark:text-white">{{ $field === 'objectives' && filled($progressDefaults['objectives']) ? $progressDefaults['objectives'] : $old($field, $draftData[$field] ?? '') }}</textarea>
                </label>
            @endforeach
        </section>

        <section class="space-y-4 rounded-xl border border-slate-300 bg-gray-50 p-4 dark:border-slate-600 dark:bg-slate-800" id="progress-report-figures" data-progress-report-figures>
            <div class="space-y-2">
                <h3 class="text-xl font-bold text-brand dark:text-red-200">Figures</h3>
                <p class="text-base leading-7 text-gray-600 dark:text-slate-300">Add diagrams, charts, screenshots, or research photos that support your methods and results. Use a caption for each figure. JPG or PNG, up to 10 MB per file.</p>
                <p class="text-sm text-gray-600 dark:text-slate-300">Add as many figures as the report needs. Figures are optional; files must fit the server’s upload limits.</p>
            </div>
            <p x-show="figureRows.length === 0" class="text-base text-gray-600 dark:text-slate-300">No figures added.</p>
            <template x-for="(figure, index) in figureRows" :key="figure.id">
                <div data-report-image class="space-y-4 rounded-xl border border-red-200 bg-white p-4 dark:border-red-900 dark:bg-slate-900" @report-image-saved="if (figure.previewUrl.startsWith('blob:')) URL.revokeObjectURL(figure.previewUrl); figure.image_id = $event.detail.id; figure.imageName = $event.detail.name; figure.previewUrl = $event.detail.preview_url">
                    <input type="hidden" :name="'figures[' + index + '][image_id]'" x-model="figure.image_id">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h4 class="text-base font-bold text-brand dark:text-red-200" x-text="'Figure entry ' + (index + 1)"></h4>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" @click="moveFigure(index, -1)" :disabled="index === 0" aria-label="Move figure earlier" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold disabled:opacity-40 dark:border-slate-700 dark:text-white">Move up</button>
                            <button type="button" @click="moveFigure(index, 1)" :disabled="index === figureRows.length - 1" aria-label="Move figure later" class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-semibold disabled:opacity-40 dark:border-slate-700 dark:text-white">Move down</button>
                            <button type="button" @click="removeFigure(index)" class="secondary-action">Remove</button>
                        </div>
                    </div>
                    <img x-show="figure.previewUrl" :src="figure.previewUrl" :alt="figure.caption || 'Selected figure preview'" class="max-h-64 max-w-full rounded-lg object-contain">
                    <div class="grid gap-4 md:grid-cols-2">
                        <label class="min-w-0 text-sm font-semibold text-gray-700 dark:text-slate-200">Figure image
                            <input type="file" :name="'figures[' + index + '][image]'" accept=".jpg,.jpeg,.png" @change="selectFigureFile(figure, $event)" class="mt-2 block w-full rounded-xl border border-gray-200 p-3 text-sm dark:border-slate-700">
                            <span class="mt-2 block text-sm font-normal text-gray-600 [overflow-wrap:anywhere] dark:text-slate-300" role="status" x-text="figure.image_id ? 'Saved with draft: ' + figure.imageName : (figure.previewUrl ? 'Image waiting to save…' : '')"></span>
                        </label>
                        <label class="text-sm font-semibold text-gray-700 dark:text-slate-200">Caption
                            <input type="text" :name="'figures[' + index + '][caption]'" x-model="figure.caption" :required="!!figure.previewUrl" maxlength="1000" class="mt-2 block w-full rounded-xl border-gray-200 text-base dark:border-slate-700 dark:bg-slate-950 dark:text-white" placeholder="Describe what this figure demonstrates">
                        </label>
                        <label class="text-sm font-semibold text-gray-700 dark:text-slate-200">Place in section
                            <select :name="'figures[' + index + '][section]'" x-model="figure.section" class="mt-2 block w-full rounded-xl border-gray-200 text-base dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                                <option value="methodology">Methodology</option>
                                <option value="results_discussion">Results and Discussion</option>
                            </select>
                        </label>
                        <label class="text-sm font-semibold text-gray-700 dark:text-slate-200">Insert after paragraph
                            <input type="number" :name="'figures[' + index + '][after_paragraph]'" x-model="figure.after_paragraph" min="0" max="100000" class="mt-2 block w-full rounded-xl border-gray-200 text-base dark:border-slate-700 dark:bg-slate-950 dark:text-white">
                            <span class="mt-2 block text-sm font-normal text-gray-600 dark:text-slate-300">Use 0 for the end of the section. Separate paragraphs with a blank line. Figures are numbered in document order.</span>
                        </label>
                    </div>
                </div>
            </template>
            <button type="button" @click="addFigure" class="inline-flex min-h-11 items-center rounded-lg bg-brand px-5 py-2.5 text-base font-semibold text-white hover:bg-brand-soft focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-2">Add figure</button>
        </section>

        <div class="rounded-xl bg-gray-50 p-4">
            <div>
                <label for="progress_prepared_by_date_signed" class="text-sm font-semibold text-gray-600">Prepared-by date signed <span class="font-normal text-gray-400">(optional)</span></label>
                <x-date-picker id="progress_prepared_by_date_signed" name="prepared_by_date_signed" :value="$old('prepared_by_date_signed', $defaultPreparedByDate)" :restore-old-input="false" :max="now()->toDateString()" class="mt-1" />
            </div>
        </div>

    </form>
    </div>
    <x-proposal-paper-preview panel-id="progress-preview-{{ $topic->id }}" preview-label="Progress Report preview" frame-title="Progress report document preview" />
    </div>
</section>
@endif
@endif
