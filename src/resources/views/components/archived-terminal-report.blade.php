@props(['report', 'withOffice'])

<section id="terminal-reports" aria-labelledby="terminal-reports-heading" class="border-b border-slate-200 px-5 py-5 dark:border-slate-700 sm:px-6">
    <div @if ($report) id="narrative-report-{{ $report->id }}" data-narrative-report-summary data-narrative-history-entry="{{ $report->id }}" @endif class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
        <div class="min-w-0">
            <h4 id="terminal-reports-heading" class="text-xl font-semibold text-slate-950 dark:text-white">Terminal report</h4>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
                @if ($report)
                    {{ $report->submission_date->format('M j, Y') }} · {{ $report->submitter->name }}
                    @if ($report->review_status !== 'reviewed') · {{ $report->review_status_label }} @endif
                @else
                    {{ $withOffice ? 'Awaiting Research Office Secretary review.' : 'No terminal report on file.' }}
                @endif
            </p>
        </div>
        @if ($report)
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('project-narrative-reports.show', $report) }}" class="inline-flex min-h-11 items-center rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white hover:bg-brand-soft focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">View terminal report</a>
                @if ($report->hasSignedCopy())
                    <a class="monitoring-secondary-action no-underline" href="{{ route('project-narrative-reports.signed-copy.download', $report) }}">Download signed PDF</a>
                @endif
            </div>
        @endif
    </div>
</section>
