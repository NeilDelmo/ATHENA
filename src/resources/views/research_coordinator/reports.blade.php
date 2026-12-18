@php
    $submitted = $report?->submitted_at !== null;
    $latestSubmission = $report?->submissions->first();
    $returned = ! $submitted && $latestSubmission?->returned_at !== null;
    $activities = collect(['presentations', 'publications', 'seminars', 'manual_research', 'ip_assets'])->mapWithKeys(fn (string $section): array => [
        $section => collect(old($section, $report?->{$section} ?? []))->filter(fn (mixed $row): bool => is_array($row))->map(fn (array $row): array => [
            'id' => (string) Illuminate\Support\Str::uuid(), ...($section === 'ip_assets' ? ['title' => '', 'type' => '', 'inventors' => '', 'date' => '', 'remarks' => '', 'evidence_url' => ''] : ['research_title' => '', 'project_id' => '']), ...$row,
        ])->values()->all(),
    ])->all();
    $rowProofs = collect($report?->evidence ?? [])->map(fn (array $image, int $index): array => [
        'section' => $image['section'] ?? null, 'row_id' => $image['row_id'] ?? null,
        'token' => hash('sha256', $image['path']), 'filename' => $image['original_filename'] ?? basename($image['path']),
        'caption' => old('saved_evidence_captions.'.hash('sha256', $image['path']), $image['caption'] ?? ''),
        'url' => route('research_coordinator.reports.evidence', ['report' => $report, 'index' => $index]),
        'preview_url' => route('research_coordinator.reports.evidence', ['report' => $report, 'index' => $index, 'preview' => 1]),
    ])->values()->all();
    $inputClass = 'w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-brand focus:ring-brand dark:border-slate-700 dark:bg-slate-950 dark:text-white';
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header variant="hero" eyebrow="Research Coordinator" title="Quarterly Accomplishment Reports"
            :subtitle="($coordinator->college ?: 'Your college').' · One general report each calendar quarter.'">
            <x-slot name="actions">
                <a href="{{ route('research_coordinator.reports.index', ['year' => $year, 'quarter' => $quarter, 'preview' => 1]) }}" class="dashboard-action">Preview saved report</a>
                <a href="{{ route('research_coordinator.reports.template') }}" class="dashboard-action">Download blank template</a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div data-quarterly-reports data-proposal-paper-workspace x-data="reportPaperPreview(@js([
        'previewUrl' => $submitted ? route('research_coordinator.reports.print', ['year' => $year, 'quarter' => $quarter, 'embedded' => 1]) : route('research_coordinator.reports.preview'),
        'title' => 'Quarterly accomplishment report', 'readOnly' => $submitted, 'openOnLoad' => request()->boolean('preview'),
    ]))" @input="markProposalPreviewStale()" @change="markProposalPreviewStale()" @resize.window.debounce.150ms="resizeProposalPaperPreview()">
        <div class="proposal-preview-workspace proposal-writing-columns" :class="{ 'proposal-writing-preview-hidden': !previewPaneOpen }">
        <div class="proposal-edit-pane space-y-6" :inert="previewFullscreen">
        @if (session('status'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</p>
        @endif
        @if (session('report_download_url'))
            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-600 dark:text-slate-300"><p>Your download should start automatically.</p><a href="{{ session('report_download_url') }}" x-init="window.location.assign($el.href)" class="dashboard-action">Download Word again</a></div>
        @endif

        @if ($returned)
            <section role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
                <h2 class="font-semibold">Returned for correction</h2>
                <p class="mt-1 whitespace-pre-line">{{ $latestSubmission->return_reason }}</p>
                <p class="mt-2">Update this draft and resubmit it. The previous submission remains available in the history.</p>
            </section>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-600 bg-gray-50 p-4 text-sm text-red-800 dark:border-red-500 dark:bg-slate-800 dark:text-red-200">
                <p class="font-semibold">Check the report before saving.</p>
                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <section aria-label="Reporting quarters" class="quarter-picker dashboard-panel">
            <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-3 sm:px-5">
                <form method="GET" action="{{ route('research_coordinator.reports.index') }}" class="flex flex-wrap items-center gap-3">
                    <label for="report-year" class="flex items-center gap-2 font-semibold text-slate-900 dark:text-white">
                        <x-report-library-icon name="calendar" class="!h-5 !w-5 text-slate-500 dark:text-slate-400" />
                        <span class="sr-only sm:not-sr-only">Reporting year</span>
                    </label>
                    <select id="report-year" name="year" class="workspace-input h-[46px] w-24 cursor-pointer font-semibold tabular-nums" onchange="this.form.requestSubmit()">
                        @foreach (range(2000, 2100) as $reportYear)
                            <option value="{{ $reportYear }}" @selected($reportYear === $year)>{{ $reportYear }}</option>
                        @endforeach
                    </select>
                    <input type="hidden" name="quarter" value="{{ $quarter }}">
                    <noscript><button type="submit" class="workspace-secondary">Go</button></noscript>
                </form>
                <div class="flex divide-x divide-slate-200 rounded-lg border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                    @foreach (['previous' => $period['start']->subDay(), 'next' => $period['end']->addDay()] as $direction => $adjacent)
                        @if ($adjacent->year >= 2000 && $adjacent->year <= 2100)
                            <a wire:navigate href="{{ route('research_coordinator.reports.index', ['year' => $adjacent->year, 'quarter' => $adjacent->quarter]) }}"
                                class="workspace-icon first:rounded-r-none last:rounded-l-none only:rounded-lg focus-visible:z-10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand dark:focus-visible:outline-white"
                                title="Open {{ $direction }} quarter (Q{{ $adjacent->quarter }} {{ $adjacent->year }})">
                                <x-report-library-icon name="open" class="!h-5 !w-5 {{ $direction === 'previous' ? 'rotate-180' : '' }}" />
                                <span class="sr-only">Open {{ $direction }} quarter (Q{{ $adjacent->quarter }} {{ $adjacent->year }})</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
            <div class="quarter-picker-options grid gap-px border-t border-slate-200 bg-slate-200 dark:border-slate-700 dark:bg-slate-700">
                @foreach ($quarters as $quarterRow)
                    @php
                        $active = $quarterRow['quarter'] === $quarter;
                        $status = $quarterRow['status'];
                    @endphp
                    <a wire:navigate data-quarter="{{ $quarterRow['quarter'] }}" href="{{ route('research_coordinator.reports.index', ['year' => $year, 'quarter' => $quarterRow['quarter']]) }}"
                        @if ($active) aria-current="page" @endif
                        @class([
                            'quarter-picker-link grid items-center gap-x-2.5 px-3 py-3.5 text-slate-900 transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-brand dark:text-white dark:focus-visible:outline-white',
                            'bg-slate-100 dark:bg-slate-800' => $active,
                            'bg-white hover:bg-slate-50 dark:bg-slate-900 dark:hover:bg-slate-800' => ! $active,
                        ])>
                        <span @class([
                            'quarter-picker-number grid h-9 w-9 place-items-center rounded-lg text-sm font-bold',
                            'bg-brand text-white' => $active,
                            'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $active,
                        ])>{{ $quarterRow['label'] }}</span>
                        <span class="font-semibold">{{ $quarterRow['start']->format('M') }} – {{ $quarterRow['end']->format('M') }}</span>
                        <span @class([
                            'flex items-center gap-1 text-sm',
                            'text-emerald-700 dark:text-emerald-300' => $status === 'Submitted',
                            'text-amber-800 dark:text-amber-300' => $status === 'Overdue',
                            'text-slate-600 dark:text-slate-300' => ! in_array($status, ['Submitted', 'Overdue']),
                        ])>
                            @if ($status === 'Draft')
                                <x-report-library-icon name="rename" class="!h-4 !w-4" />
                            @else
                                <svg aria-hidden="true" class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9" />
                                    @if ($status === 'Submitted')
                                        <path d="m8 12 3 3 5-6" />
                                    @elseif ($status === 'Upcoming')
                                        <path d="M12 7v5l3 2" />
                                    @elseif ($status === 'Overdue')
                                        <path d="M12 7v6m0 4h.01" />
                                    @else
                                        <path d="M8 12h8" />
                                    @endif
                                </svg>
                            @endif
                            {{ $status }}
                        </span>
                    </a>
                @endforeach
            </div>
        </section>

        <section class="dashboard-panel flex flex-wrap items-start justify-between gap-4 p-5" aria-labelledby="quarter-report-title">
            <div>
                <h2 id="quarter-report-title" class="text-xl font-bold text-gray-950 dark:text-white">Accomplishment Report in Research</h2>
                <p class="mt-1 font-medium text-gray-700 dark:text-slate-300">{{ $period['start']->format('F') }} to {{ $period['end']->format('F Y') }} · Q{{ $quarter }}</p>
                <p class="mt-2 max-w-3xl text-sm text-slate-500 dark:text-slate-400">{{ $submitted ? 'Submitted '.$report->submitted_at->format('M j, Y').'. This report preserves the records included at submission.' : 'Section II fills from your college’s projects with an issued Notice to Proceed. Add unmonitored or externally funded research manually below. Enter participation activities manually and attach proof to every row in a, b, and c.' }}</p>
                @unless ($submitted)
                    <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Faculty research refreshes from project records whenever you open a draft. Your manual entries are saved for the selected quarter.</p>
                    <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Final submission opens {{ $period['end']->addDay()->startOfDay()->format('F j, Y') }}. Faculty project approvals continue through their existing workflow.</p>
                @endunless
            </div>
            @if ($submitted)
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="showProposalPreview(); expandProposalPaperPreview()" aria-controls="quarterly-report-preview-panel" class="dashboard-action">Preview submitted report</button>
                <a href="{{ route('research_coordinator.reports.download', ['year' => $year, 'quarter' => $quarter]) }}" class="dashboard-action">Download Word</a>
            </div>
            @endif
        </section>

        @if ($hasSourceChanges)
            <div role="status" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">
                <p class="font-semibold">Automatic records changed since this draft was saved.</p>
                <p class="mt-1">Section II includes the latest faculty research. Review the updates, then save your draft.</p>
            </div>
        @endif

        <form id="quarterly-report-form" data-report-preview-form method="POST" action="{{ route('research_coordinator.reports.store') }}" enctype="multipart/form-data" class="space-y-6"
            data-proposal-paper-workspace data-document-writing-workspace
            data-assistant-report-type="college-quarterly" data-assistant-report-key="{{ $report ? 'college-quarterly:'.$report->id : '' }}" data-assistant-report-save-mode="manual"
            x-data="quarterlyReportForm({{ Illuminate\Support\Js::from([...$activities, 'rowProofs' => $rowProofs, 'removedProofs' => old('remove_evidence', [])]) }})"
            @focusin="focusWritingField($event)" @formdata="serialize($event)">
            @csrf
            <input type="hidden" name="reporting_year" value="{{ $year }}">
            <input type="hidden" name="reporting_quarter" value="{{ $quarter }}">
            <input type="hidden" name="draft_token" value="{{ session()->hasOldInput() ? old('draft_token', '') : ($report ?? new \App\Models\CollegeQuarterlyReport)->draftToken() }}">

            <x-assistant-report-editor :context="['report_type' => 'college-quarterly', 'report_id' => $report?->id]" :editable="! $submitted" />

            @unless ($submitted)
                <x-quarterly-report-writing-toolbar :period="$period" :returned="$returned" />
            @endunless

            <h2 class="text-lg font-bold text-gray-950 dark:text-white">I. Participation in Research Activities</h2>
            @if ($submitted)
                <x-college-quarterly-report-table title="a. Presentation" :columns="['Event/Activity', 'Research Title', 'Date', 'Place', 'Personnel(s) involved']" :rows="$reportData['presentations'] ?? []" empty-message="No presentations reported for this quarter." />
                <x-college-quarterly-report-table title="b. Publication" :columns="['Journal Name/Conference', 'Research Title', 'Date', 'Personnel(s) involved']" :rows="$reportData['publications'] ?? []" empty-message="No publications reported for this quarter." />
                <x-college-quarterly-report-table title="c. Seminar/Training" :columns="['Event/Activity', 'Date', 'Place', 'Personnel(s) involved']" :rows="$report?->activityRows('seminars') ?? []" empty-message="No seminars or training reported for this quarter." />
            @else
                @foreach (['presentations' => 'a. Presentation', 'publications' => 'b. Publication', 'seminars' => 'c. Seminar/Training'] as $section => $title)
                    <x-college-quarterly-report-activities :section="$section" :title="$title" :period="$period" :projects="$evidenceProjects" />
                @endforeach
            @endif

            <div class="space-y-4">
                <x-college-quarterly-report-table title="II. Research of Faculty Members" :columns="['Title', 'Duration', 'Personnel(s) involved', 'Status']" :rows="$submitted ? $reportData['research'] : $automaticResearch" empty-message="No faculty research projects with an issued Notice to Proceed active during this quarter." />
                @unless ($submitted)
                    <x-college-quarterly-report-research-entries />
                @endunless
            </div>

            <section class="dashboard-panel space-y-4 p-5" aria-labelledby="other-accomplishments-heading">
                <h2 id="other-accomplishments-heading" class="text-lg font-bold text-gray-950 dark:text-white">III. Other Accomplishments</h2>
                @if ($submitted)
                    <div class="text-sm text-gray-700 dark:text-slate-300 [&_ol]:list-decimal [&_ul]:list-disc [&_ol]:pl-6 [&_ul]:pl-6 [&_p]:mb-3">{!! app(\App\Support\ProposalRichText::class)->sanitize($report->other_accomplishments ?: 'No other accomplishments reported.') !!}</div>
                @else
                    <label for="other-accomplishments" class="block text-sm text-slate-500 dark:text-slate-400">Describe other accomplishments from this quarter, if any.</label>
                    <textarea id="other-accomplishments" name="other_accomplishments" rows="6" maxlength="100000" data-semantic-editor data-semantic-editor-size="large" class="{{ $inputClass }}">{{ old('other_accomplishments', $report?->other_accomplishments) }}</textarea>
                @endif
            </section>

            @if ($submitted)
                @if (! empty($reportData['ip_assets']))
                    <x-college-quarterly-report-table title="Intellectual Property Assets" :columns="['Title', 'Type', 'Inventors / authors', 'Date Submitted', 'Remarks / evidence link']" :rows="$report->activityRows('ip_assets')" />
                @endif
            @else
                <x-college-quarterly-report-ip-assets :period="$period" />
            @endif

            <section class="dashboard-panel space-y-4 p-5" aria-labelledby="report-signatories-heading">
                <h2 id="report-signatories-heading" class="text-lg font-bold text-gray-950 dark:text-white">Report signatories</h2>
                <div class="grid gap-6 md:grid-cols-2">
                    <div class="space-y-2 text-sm">
                        <p class="font-semibold text-gray-700 dark:text-slate-300">Prepared and submitted by</p>
                        <p class="font-bold text-gray-950 dark:text-white">{{ $reportData['prepared_by_name'] ?? $report?->preparedBy?->name ?? $coordinator->name }}</p>
                        <p class="text-slate-500 dark:text-slate-400">Research Coordinator · {{ $coordinator->college }}</p>
                    </div>
                    <div class="space-y-3">
                        <p class="text-sm font-semibold text-gray-700 dark:text-slate-300">Checked and reviewed by</p>
                        @if ($submitted)
                            <p class="text-sm text-gray-700 dark:text-slate-300">{{ $report->reviewed_by ?: '________________________' }}<br>{{ $report->reviewed_by_title }}</p>
                        @else
                            <div><x-input-label for="reviewed-by" value="Reviewer name (optional)" /><input id="reviewed-by" name="reviewed_by" maxlength="255" value="{{ old('reviewed_by', $report?->reviewed_by) }}" class="{{ $inputClass }} mt-1"></div>
                            <div><x-input-label for="reviewed-by-title" value="Reviewer title (optional)" /><input id="reviewed-by-title" name="reviewed_by_title" maxlength="255" value="{{ old('reviewed_by_title', $report?->reviewed_by_title) }}" class="{{ $inputClass }} mt-1"></div>
                        @endif
                    </div>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400">Signatures and dates signed remain blank in the Word report for signing.</p>
            </section>

            <section class="dashboard-panel space-y-4 p-5" aria-labelledby="supporting-documentation-heading">
                <h2 id="supporting-documentation-heading" class="text-lg font-bold text-gray-950 dark:text-white">Supporting Documentation</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">Submitted faculty evidence for this quarter appears here and in the accomplishment report’s print preview and Word download. Faculty drafts remain private.</p>
                @foreach ($reportEvidence as $index => $evidence)
                    @continue(! $submitted && isset($evidence['section']))
                    @php
                        $evidenceUrl = $evidence['url'] ?? route('research_coordinator.reports.evidence', ['report' => $report, 'index' => $index]);
                        $evidenceLabel = $report?->evidenceLabel($evidence) ?: ($evidence['caption'] ?? 'Supporting documentation '.($index + 1));
                        $isImage = in_array($evidence['mime_type'] ?? 'image/png', ['image/jpeg', 'image/png'], true);
                        $previewUrl = $evidenceUrl.(str_contains($evidenceUrl, '?') ? '&' : '?').'preview=1';
                    @endphp
                    <figure class="space-y-2">
                        @if ($isImage)
                            <a href="{{ $evidence['download_url'] ?? $evidenceUrl }}" target="_blank" rel="noopener" class="inline-block rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand"><img src="{{ $previewUrl }}" alt="{{ $evidenceLabel }}" class="max-h-64 rounded-lg object-contain" loading="lazy" decoding="async"></a>
                        @else
                            <a href="{{ $evidenceUrl }}" class="dashboard-action max-w-full !justify-start !text-left"><span class="min-w-0 [overflow-wrap:anywhere]">{{ $evidence['original_filename'] }}</span></a>
                        @endif
                        <figcaption class="text-sm text-gray-600 [overflow-wrap:anywhere] dark:text-slate-400">{{ $evidenceLabel }}</figcaption>
                        @if (filled($evidence['folder'] ?? null))
                            <p class="text-xs text-slate-500 dark:text-slate-400">Evidence folder: {{ $evidence['folder'] }} / {{ $year }} / Q{{ $quarter }}</p>
                        @endif
                        @if (! $submitted && ($evidence['source'] ?? null) !== 'faculty_report')
                            @php($evidenceCaptionToken = hash('sha256', $evidence['path']))
                            <div>
                                <label for="saved-evidence-caption-{{ $evidenceCaptionToken }}" class="block text-sm font-medium text-gray-700 dark:text-slate-300">Caption</label>
                                <textarea id="saved-evidence-caption-{{ $evidenceCaptionToken }}" name="saved_evidence_captions[{{ $evidenceCaptionToken }}]" rows="2" maxlength="1000" class="{{ $inputClass }} mt-1">{{ old('saved_evidence_captions.'.$evidenceCaptionToken, $evidence['caption'] ?? '') }}</textarea>
                                <x-input-error :messages="$errors->get('saved_evidence_captions.'.$evidenceCaptionToken)" class="mt-1" />
                            </div>
                            <label class="inline-flex items-center gap-2 text-sm text-red-700 dark:text-red-300"><input type="checkbox" name="remove_evidence[]" value="{{ $evidenceCaptionToken }}" @checked(in_array($evidenceCaptionToken, (array) old('remove_evidence', []), true)) class="rounded border-gray-300 text-brand focus:ring-brand"> Remove photo when saving</label>
                        @endif
                    </figure>
                @endforeach
                @unless ($submitted)
                    <p id="evidence-help" class="text-sm text-slate-500 dark:text-slate-400">Additional appendix photos are optional and do not replace row proof. JPEG or PNG, up to 5 MB each; up to 10 additional photos. Attach proof directly to each activity above.</p>
                    <label for="evidence-images" class="block text-sm font-medium text-gray-700 dark:text-slate-300">Add photos</label>
                    <input id="evidence-images" type="file" name="evidence_images[]" accept="image/jpeg,image/png" multiple aria-describedby="evidence-help" @change="attachments = Array.from($event.target.files)" class="block max-w-full text-sm text-gray-700 dark:text-slate-300">
                    <template x-for="(attachment, index) in attachments" :key="index">
                        <div>
                            <label :for="`evidence-caption-${index}`" class="block text-sm font-medium text-gray-700 [overflow-wrap:anywhere] dark:text-slate-300" x-text="`Caption for ${attachment.name}`"></label>
                            <input :id="`evidence-caption-${index}`" :name="`evidence_captions[${index}]`" maxlength="1000" class="{{ $inputClass }} mt-1">
                        </div>
                    </template>
                @elseif (empty($reportEvidence))
                    <p class="text-sm text-slate-500 dark:text-slate-400">No supporting evidence attached.</p>
                @endunless
            </section>

            @unless ($submitted)
                <p class="text-sm text-slate-500 dark:text-slate-400">Use the report toolbar to save, preview, download, or submit. Each row in a, b, and c needs proof before final submission, which preserves this quarter’s entries and faculty research records.</p>
            @endunless
            <input type="hidden" name="form_complete" value="1">
        </form>

        @if ($report?->submissions->isNotEmpty())
            <section class="dashboard-panel space-y-4 p-5" aria-labelledby="submission-history-heading">
                <h2 id="submission-history-heading" class="text-lg font-bold text-gray-950 dark:text-white">Submission history</h2>
                <ul class="space-y-3">
                    @foreach ($report->submissions as $submission)
                        <li class="flex flex-wrap items-center justify-between gap-3 text-sm">
                            <span class="text-gray-700 dark:text-slate-300">Version {{ $submission->version_number }} · {{ $submission->submitted_at->format('M j, Y g:i A') }}{{ $submission->returned_at ? ' · Correction requested' : '' }}</span>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('college-quarterly-submissions.print', $submission) }}" target="_blank" rel="noopener" class="dashboard-action">Preview version {{ $submission->version_number }}</a>
                                <a href="{{ route('college-quarterly-submissions.download', $submission) }}" class="dashboard-action">Download Word</a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        </div>
        <x-proposal-paper-preview panel-id="quarterly-report-preview-panel" preview-label="Quarterly accomplishment report preview" frame-title="Quarterly accomplishment report preview" />
        </div>
        <button type="button" x-show="!previewPaneOpen" x-cloak @click="showProposalPreview()" class="proposal-writing-preview-launcher" aria-controls="quarterly-report-preview-panel" :aria-expanded="previewPaneOpen">Preview paper</button>
    </div>
</x-app-layout>
