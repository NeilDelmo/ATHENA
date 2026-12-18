@props(['quarterRows', 'progressQuarterRows', 'topic', 'canReport' => false])

@php
    $archived = $topic->isCompletedProject();
    $showTargets = $quarterRows->first()['has_approved_work_plan'] ?? false;
    $columnCount = $showTargets ? 5 : 4;
    $canViewProgressReport = Auth::user()->isUsingWorkspace('research_head')
        || $topic->canReviewImplementationReports(Auth::user())
        || $topic->isAccessibleTo(Auth::user());
@endphp

<section id="progress-reports" @class(['overflow-hidden', 'quarterly-reports border-t border-slate-200 dark:border-slate-700' => ! $archived]) aria-labelledby="quarterly-reporting-schedule-heading">
    @if ($archived)
        <header id="quarterly-reports" class="px-5 pb-2 pt-5 sm:px-6">
            <h4 id="quarterly-reporting-schedule-heading" class="text-xl font-semibold text-slate-950 dark:text-white">Quarterly reports</h4>
        </header>
    @else
        <header id="quarterly-reports" class="bg-brand px-4 py-4 text-white sm:px-6">
            <h4 id="quarterly-reporting-schedule-heading" class="flex items-center gap-2.5 text-xl font-bold tracking-tight">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 3v4m8-4v4M4 10h16M5 5h14a1 1 0 0 1 1 1v14H4V6a1 1 0 0 1 1-1Zm3 9 3 3 5-5"/></svg>
                Quarterly reports
            </h4>
            @if ($canReport)
                <p class="mt-1.5 text-base leading-6">Each quarter, the project leader submits both documents to the Research Office Secretary for review.</p>
            @endif
        </header>
    @endif

    <div data-monitoring-schedule-table data-progress-schedule-table
        x-data="{
            openReportId: /^#(monitoring-tool|narrative-report)-\d+$/.test(window.location.hash) ? window.location.hash.slice(1) : null,
            closeReport() {
                const trigger = $el.querySelector('button[aria-controls=&quot;' + this.openReportId + '&quot;]');
                if (window.location.hash === '#' + this.openReportId) {
                    history.replaceState(history.state, '', '#project-monitoring');
                }
                this.openReportId = null;
                $nextTick(() => trigger?.focus());
            },
            toggleReport(id) {
                if (this.openReportId === id) { this.closeReport(); }
                else { this.openReportId = id; }
            }
        }"
        x-on:close-quarter-report.stop="closeReport()"
        x-on:keydown.escape="if (openReportId && ! $event.target.closest('[data-quarter-pdf-preview-modal]')) { $event.stopPropagation(); closeReport(); }"
        x-on:hashchange.window="if (/^#(monitoring-tool|narrative-report)-\d+$/.test(window.location.hash)) { openReportId = window.location.hash.slice(1) }"
    >
        @if ($archived)
            <div class="space-y-3 px-5 pb-5 pt-2 sm:px-6">
                @forelse ($quarterRows->chunk(2) as $pair)
                    <div class="grid items-start gap-3 md:grid-cols-2">
                        @foreach ($pair as $row)
                            <x-archived-quarter-row :row="$row" :progress-row="$progressQuarterRows->firstWhere('quarter', $row['quarter'])" :can-view-progress="$canViewProgressReport" :topic="$topic" />
                        @endforeach
                    </div>
                @empty
                    <p class="col-span-full text-sm text-slate-600 dark:text-slate-400">No reporting periods on file.</p>
                @endforelse
            </div>
        @else
        <table class="w-full table-fixed text-left tabular-nums">
            <caption class="sr-only">Quarterly Monitoring Tool and Progress Report periods and available actions</caption>
            <thead class="border-b border-slate-200 bg-slate-100 text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-white">
                <tr>
                    <th scope="col" class="w-[29%] px-2 py-3 text-base font-semibold">Reporting period</th>
                    <th scope="col" class="w-[16%] px-2 py-3 text-base font-semibold">Deadline</th>
                    @if ($showTargets)
                        <th scope="col" class="w-[13%] px-2 py-3 text-base font-semibold">Targets</th>
                    @endif
                    <th scope="col" class="w-[21%] px-2 py-3 text-base font-semibold"><span class="quarterly-report-rail">Monitoring Tool<span class="sr-only">Activities &amp; budget</span></span></th>
                    <th scope="col" class="w-[21%] px-2 py-3 text-base font-semibold"><span class="quarterly-report-rail">Progress Report<span class="sr-only">Findings &amp; evidence</span></span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($quarterRows as $row)
                    @php
                        $report = ($canReport ? $topic->preparedProgressReports->first(fn ($preparedReport) => $preparedReport->reporting_date->betweenIncluded($row['start'], $row['end'])) : null) ?? $row['report'];
                        $progressRow = $progressQuarterRows->firstWhere('quarter', $row['quarter']);
                        $progressReport = $progressRow['report'] ?? null;
                        $overallProgress = $row['report']?->isSubmitted() ? $row['report']->progress_percentage : null;
                        $canSubmit = $canReport && $row['reporting_date'];
                        $canOpenPreparedTool = $canSubmit && $report?->isPrepared() && in_array(auth()->id(), [$report->submitted_by, $topic->user_id], true);
                        $canDraft = $canReport && ($row['drafting_date'] ?? null);
                        $toolStatus = $report?->isPrepared() ? 'PDF prepared'.($report->supersedes_report_id === null && $row['end']->isPast() ? ' · Overdue' : '') : $row['status'];
                        $progressStatus = $progressRow['status'] ?? 'No report on file';
                        $quarterOverdue = str_contains($toolStatus, 'Overdue') || str_contains($progressStatus, 'Overdue');
                    @endphp
                    <tr data-reporting-quarter="{{ $row['quarter'] }}" class="border-t border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                        <th scope="row" class="px-2 py-2 align-middle font-normal">
                            <p data-reporting-period class="flex min-h-8 items-center gap-2 text-base leading-6 text-slate-900 dark:text-white"><span class="quarterly-report-quarter">{{ $row['label'] }}</span><span>{{ $row['start']->format($row['start']->year === $row['end']->year ? 'M j' : 'M j, Y') }} – {{ $row['end']->format('M j, Y') }}</span></p>
                            <span class="sr-only">{{ $row['reporting_date'] ? 'Open for submission' : 'Submission opens '.$row['opens_at']->format('M j, Y') }}</span>
                        </th>
                        <td data-quarter-deadline @class(['px-2 py-2 align-middle', 'col-span-2' => ! $showTargets])>
                            <div @class(['flex items-start', 'flex-col' => $showTargets, 'flex-wrap gap-x-3 max-xl:items-baseline xl:flex-col' => ! $showTargets])>
                                <p data-reporting-deadline class="whitespace-nowrap text-base font-semibold leading-6 text-slate-900 dark:text-white"><span @class(['text-sm font-medium text-slate-600 xl:sr-only dark:text-slate-300', 'mb-1 block' => $showTargets])>Deadline </span>{{ $row['end']->format('M j, Y') }}</p>
                                @if ($quarterOverdue)
                                    <span data-quarter-overdue class="text-sm font-semibold leading-5 text-red-700 dark:text-red-300">Overdue</span>
                                @elseif (! $row['reporting_date'] && $canReport)
                                    <span class="text-sm leading-5 text-slate-600 dark:text-slate-300">Opens {{ $row['opens_at']->format('M j') }}</span>
                                @endif
                            </div>
                        </td>
                        @if ($showTargets)
                            <td data-quarter-targets class="px-2 py-2 align-middle">
                                <span class="quarterly-report-mobile-label">Targets</span>
                                @if ($row['end']->isPast() && ($row['quarter_completion'] ?? null) !== null)
                                    <x-report-review-status :compact="true" :status="($row['has_overdue_targets'] ?? false) ? 'revision_requested' : 'reviewed'" :label="($row['has_overdue_targets'] ?? false) ? 'Targets still incomplete' : 'Targets completed'" />
                                @elseif ($row['end']->isPast() && $overallProgress !== null)
                                    <span class="text-base text-slate-500 dark:text-slate-400">None due</span>
                                @else
                                    <span class="text-base text-slate-500 dark:text-slate-400" aria-label="No target assessment recorded">—</span>
                                @endif
                            </td>
                        @endif
                        <td data-monitoring-quarter="{{ $row['quarter'] }}" data-live-quarter-kind="monitoring" data-live-quarter="{{ $row['quarter'] }}" data-live-report-key="{{ $report ? \App\Services\TopicLiveStatus::reportKey($report) : '' }}" data-live-report-scope="{{ $report ? \App\Services\TopicLiveStatus::reportScope($topic, $report) : '' }}" class="px-2 py-2 align-middle">
                            <div class="quarterly-report-rail"><span class="quarterly-report-mobile-label">Monitoring Tool</span>
                            <div data-report-controls class="flex flex-wrap items-center justify-start gap-1">
                                @if ($report)
                                    @if (! $report->isPrepared())
                                    <button type="button" x-on:click="toggleReport('monitoring-tool-{{ $report->id }}')" data-monitoring-action aria-controls="monitoring-tool-{{ $report->id }}" x-bind:aria-expanded="openReportId === 'monitoring-tool-{{ $report->id }}'" aria-label="View {{ $row['label'] }} monitoring tool: {{ $toolStatus }}" title="{{ $row['label'] }} Monitoring Tool · {{ $toolStatus }}" class="monitoring-report-control quarterly-report-primary">
                                        <span>View</span>
                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                        <x-report-review-status data-monitoring-report-status :compact="true" :status="$report?->review_status ?? 'unsubmitted'" :label="$toolStatus" />
                                    </button>
                                    @endif
                                    @if ($canOpenPreparedTool)
                                        <a data-monitoring-action href="{{ route('project-progress.create', ['topic' => $topic, 'reporting_date' => $report->reporting_date->toDateString(), 'revise_monitoring_report' => $report->supersedes_report_id]) }}" title="Review and submit {{ $row['label'] }} monitoring tool" aria-label="Review and submit {{ $row['label'] }} monitoring tool" class="monitoring-report-control quarterly-report-primary"><span>Submit</span><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m-4 4 4-4 4 4M5 14v6h14v-6" /></svg><x-report-review-status data-monitoring-report-status :compact="true" :status="$report?->review_status ?? 'unsubmitted'" :label="$toolStatus" /></a>
                                    @elseif ($canSubmit && $report->review_status === 'revision_requested' && ! $report->nextVersion)
                                        <a data-monitoring-action href="{{ route('project-progress.create', ['topic' => $topic, 'revise_monitoring_report' => $report->id]) }}" title="Revise {{ $row['label'] }} monitoring tool" aria-label="Revise {{ $row['label'] }} monitoring tool" class="monitoring-report-control quarterly-report-secondary"><span>Revise tool</span><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16 4 4 4M4 20l5-1L20 8a3 3 0 0 0-4-4L5 15l-1 5Z" /></svg></a>
                                    @endif
                                    @if ($canReport && $report->isPrepared())
                                        <a href="{{ route('project-budget.edit', [$topic, $report]) }}" title="{{ $report->hasPreparedBudget() ? 'Review budget' : 'Complete budget' }}" aria-label="{{ $report->hasPreparedBudget() ? 'Review budget' : 'Complete budget' }}" class="monitoring-report-control {{ $canOpenPreparedTool ? 'quarterly-report-secondary' : 'quarterly-report-primary' }}"><span>Budget</span><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m3-10h-4a2 2 0 0 0 0 4h2a2 2 0 0 1 0 4H9" /></svg>@if (! $canOpenPreparedTool)<x-report-review-status data-monitoring-report-status :compact="true" :status="$report?->review_status ?? 'unsubmitted'" :label="$toolStatus" />@endif</a>
                                    @endif
                                    @if ($report->isPrepared() && ! $canReport)
                                        <span class="monitoring-report-control quarterly-report-primary" aria-disabled="true" role="img" aria-label="{{ $row['label'] }} monitoring tool unavailable" title="{{ $toolStatus }}"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 17v-3m4 3v-5m4 5v-2" /></svg><x-report-review-status data-monitoring-report-status :compact="true" :status="$report?->review_status ?? 'unsubmitted'" :label="$toolStatus" /></span>
                                    @endif
                                @elseif ($canDraft)
                                    <a data-monitoring-action href="{{ route('project-progress.create', ['topic' => $topic, 'reporting_date' => $row['drafting_date']]) }}" title="{{ $canSubmit ? 'Start tool' : 'Fill draft' }} · {{ $row['label'] }} Monitoring Tool" aria-label="{{ $canSubmit ? 'Start' : 'Draft' }} {{ $row['label'] }} monitoring tool" @class(['monitoring-report-control quarterly-report-primary', 'quarterly-report-due' => $canSubmit])><span>{{ $canSubmit ? 'Start' : 'Draft' }}</span><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 15h8m-4-4v8" /></svg><x-report-review-status data-monitoring-report-status :compact="true" :status="$report?->review_status ?? 'unsubmitted'" :label="$toolStatus" :action-label="$canSubmit ? 'Start tool' : 'Draft tool'" /></a>
                                @else
                                    <span class="monitoring-report-control quarterly-report-primary" aria-disabled="true" role="img" aria-label="{{ $row['label'] }} monitoring tool unavailable" title="{{ $toolStatus }}"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 17v-3m4 3v-5m4 5v-2" /></svg><x-report-review-status data-monitoring-report-status :compact="true" :status="$report?->review_status ?? 'unsubmitted'" :label="$toolStatus" /></span>
                                @endif
                            </div></div>
                        </td>
                        <td data-progress-quarter="{{ $row['quarter'] }}" data-live-quarter-kind="progress" data-live-quarter="{{ $row['quarter'] }}" data-live-report-key="{{ $progressReport ? \App\Services\TopicLiveStatus::reportKey($progressReport) : '' }}" data-live-report-scope="{{ $progressReport ? \App\Services\TopicLiveStatus::reportScope($topic, $progressReport) : '' }}" class="px-2 py-2 align-middle">
                            <div class="quarterly-report-rail"><span class="quarterly-report-mobile-label">Progress Report</span>
                            <div data-report-controls class="flex flex-wrap items-center justify-start gap-1">
                                @if ($progressReport && ! $progressReport->isPrepared() && $canViewProgressReport)
                                    <button type="button" x-on:click="toggleReport('narrative-report-{{ $progressReport->id }}')" data-progress-action aria-controls="narrative-report-{{ $progressReport->id }}" x-bind:aria-expanded="openReportId === 'narrative-report-{{ $progressReport->id }}'" aria-label="View {{ $row['label'] }} progress report: {{ $progressStatus }}" title="{{ $row['label'] }} Progress Report · {{ $progressStatus }}" class="monitoring-report-control quarterly-report-primary"><span>View</span><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg><x-report-review-status data-narrative-report-status :compact="true" :status="$progressReport?->review_status ?? 'unsubmitted'" :label="$progressStatus" :description="$progressReport?->review_status_label" /></button>
                                @endif
                                @if ($canReport && ($progressRow['drafting_date'] ?? null))
                                    <a href="{{ route('project-narrative-reports.create', ['topic' => $topic, 'report_type' => 'progress', 'reporting_date' => $progressRow['drafting_date']]) }}" aria-label="{{ $progressReport?->isPrepared() ? 'Review' : ($progressReport ? 'Revise' : ($progressRow['submission_open'] ? 'Start' : 'Draft')) }} {{ $row['label'] }} progress report" title="{{ $progressReport?->isPrepared() ? 'Review and submit' : ($progressReport ? 'Revise report' : ($progressRow['submission_open'] ? 'Start report' : 'Fill draft')) }} · {{ $row['label'] }} Progress Report" @class(['monitoring-report-control', $progressReport && ! $progressReport->isPrepared() && $canViewProgressReport ? 'quarterly-report-secondary' : 'quarterly-report-primary', 'quarterly-report-due' => ! $progressReport && $progressRow['submission_open']])><span>{{ $progressReport?->isPrepared() ? 'Submit' : ($progressReport ? 'Revise report' : ($progressRow['submission_open'] ? 'Start' : 'Draft')) }}</span><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m16 4 4 4M4 20l5-1L20 8a3 3 0 0 0-4-4L5 15l-1 5Z" /></svg>@if (! $progressReport || $progressReport->isPrepared() || ! $canViewProgressReport)<x-report-review-status data-narrative-report-status :compact="true" :status="$progressReport?->review_status ?? 'unsubmitted'" :label="$progressStatus" :action-label="$progressReport ? null : ($progressRow['submission_open'] ? 'Start report' : 'Draft report')" :description="$progressReport?->review_status_label" />@endif</a>
                                @elseif (! $progressReport || ! $canViewProgressReport)
                                    <span class="monitoring-report-control quarterly-report-primary" aria-disabled="true" role="img" aria-label="{{ $row['label'] }} progress report unavailable" title="{{ $progressStatus }}"><svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6Zm0 0v6h6M8 13h8m-8 4h5" /></svg><x-report-review-status data-narrative-report-status :compact="true" :status="$progressReport?->review_status ?? 'unsubmitted'" :label="$progressStatus" :description="$progressReport?->review_status_label" /></span>
                                @endif
                            </div></div>
                        </td>
                    </tr>
                    @if ($report && ! $report->isPrepared())
                        <tr id="monitoring-tool-{{ $report->id }}" x-cloak x-show="openReportId === 'monitoring-tool-{{ $report->id }}'" class="bg-slate-100 dark:bg-slate-950/40">
                            <td colspan="{{ $columnCount }}" class="border-t border-slate-200 p-3 dark:border-slate-700 sm:p-4">
                                <x-monitoring-tool-report-details :topic="$topic" :report="$report" :closable="true" />
                            </td>
                        </tr>
                    @endif
                    @if ($progressReport && ! $progressReport->isPrepared() && $canViewProgressReport)
                        <tr id="narrative-report-{{ $progressReport->id }}" data-narrative-history-entry="{{ $progressReport->id }}" x-cloak x-show="openReportId === 'narrative-report-{{ $progressReport->id }}'" class="bg-slate-100 dark:bg-slate-950/40">
                            <td colspan="{{ $columnCount }}" class="border-t border-slate-200 p-3 dark:border-slate-700 sm:p-4">
                                <x-progress-report-details :topic="$topic" :report="$progressReport" :quarter="$row['quarter']" :progress-percentage="$overallProgress" :closable="true" />
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="{{ $columnCount }}" class="px-6 py-8 text-sm text-slate-500 dark:text-slate-400">No reporting periods are scheduled. Check the approved project dates.</td></tr>
                @endforelse
            </tbody>
        </table>
        @endif
    </div>
</section>
