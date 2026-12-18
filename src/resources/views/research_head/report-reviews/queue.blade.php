<div class="rh-review-page space-y-5" data-report-review-queue>
    <section aria-label="Reports awaiting review" data-report-review-summary class="overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-700">
            <div><h2 class="text-xl font-bold">Reports awaiting review</h2><p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Submitted reports, ready for your decision.</p></div>
            <p class="text-3xl font-bold tabular-nums">{{ $pendingByType->sum() }}<span class="sr-only"> awaiting review</span></p>
        </div>
        <div class="grid divide-y divide-slate-200 bg-slate-50 dark:divide-slate-700 dark:bg-slate-800 sm:grid-cols-4 sm:divide-x sm:divide-y-0">
            @foreach (\App\Services\ResearchHeadReportQueue::TYPES as $key => $label)
                <a wire:navigate href="{{ route('research_head.report-reviews.index', ['type' => $key, 'status' => 'pending']) }}" class="flex min-h-16 items-center justify-between gap-3 px-4 py-3 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-4px] focus-visible:outline-brand dark:hover:bg-slate-700" aria-label="{{ $label }}: {{ $pendingByType[$key] ?? 0 }} awaiting review">
                    <span class="text-base font-semibold">{{ $label }}</span><span class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xl font-semibold tabular-nums dark:border-slate-600 dark:bg-slate-900">{{ $pendingByType[$key] ?? 0 }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <form method="GET" action="{{ route('research_head.report-reviews.index') }}" class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_240px_240px_auto]">
        <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">Project or faculty
            <input name="search" type="search" maxlength="200" value="{{ $search }}" placeholder="Search project or faculty name" class="mt-2 block h-11 w-full rounded-lg border-slate-300 text-base focus:border-brand focus:ring-brand dark:border-slate-700 dark:bg-slate-900 dark:text-white">
        </label>
        <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">Report type
            <select name="type" class="mt-2 block h-11 w-full rounded-lg border-slate-300 text-base focus:border-brand focus:ring-brand dark:border-slate-700 dark:bg-slate-900 dark:text-white"><option value="">All report types</option>@foreach (\App\Services\ResearchHeadReportQueue::TYPES as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach</select>
        </label>
        <label class="block text-sm font-semibold text-slate-600 dark:text-slate-300">Review status
            <select name="status" class="mt-2 block h-11 w-full rounded-lg border-slate-300 text-base focus:border-brand focus:ring-brand dark:border-slate-700 dark:bg-slate-900 dark:text-white"><option value="all" @selected($status === 'all')>All review statuses</option>@foreach (\App\Services\ResearchHeadReportQueue::STATUSES as $key => $label)<option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>@endforeach</select>
        </label>
        <div class="flex gap-2"><button type="submit" class="inline-flex h-11 items-center justify-center rounded-lg bg-red-600 px-5 text-base font-semibold text-white hover:bg-red-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600">Filter</button><a href="{{ route('research_head.report-reviews.index') }}" class="inline-flex h-11 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-base font-semibold text-slate-700 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Reset</a></div>
    </form>
    <section aria-labelledby="report-results-heading" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-slate-800"><div><h2 id="report-results-heading" class="text-xl font-black text-slate-900 dark:text-white">{{ \App\Services\ResearchHeadReportQueue::STATUSES[$status] ?? 'All submitted reports' }}</h2><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $status === 'pending' ? 'Oldest submissions first. Open a report to review it in the project record.' : 'Latest submissions first. Open a report to view its review record.' }}</p></div><span class="shrink-0 text-sm tabular-nums text-slate-500 dark:text-slate-400">{{ $reports->total() }} {{ \Illuminate\Support\Str::plural('report', $reports->total()) }}</span></div>
        <div class="overflow-hidden rounded-b-xl border-x border-b border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
            <div aria-hidden="true" class="hidden grid-cols-[minmax(0,1fr)_180px_150px_180px_196px] gap-4 border-b border-slate-200 bg-slate-50 px-4 py-3 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 xl:grid"><span>Project and faculty</span><span>Report type</span><span>Received</span><span>Review status</span><span class="text-right">Action</span></div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($reports as $report)
                    @php
                        $reportUrl = route('topics.show', $report->topic_id).'#'.match ($report->report_type) {
                            'final' => 'final-deliverables',
                            'quarterly' => 'monitoring-tool-'.$report->id,
                            default => 'narrative-report-'.$report->id,
                        };
                    @endphp
                    <article class="grid min-w-0 gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_180px_150px_180px_196px] xl:items-center xl:gap-4" data-report-kind="{{ $report->report_type }}">
                        <div class="min-w-0 sm:col-span-2 xl:col-span-1"><h3 class="break-words text-base font-semibold leading-6 text-slate-900 dark:text-white">{{ $report->title }}</h3><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $report->faculty_name }}</p></div>
                        <div><p class="text-base text-slate-700 dark:text-slate-200">{{ \App\Models\ProjectDocument::FINAL_DELIVERABLE_TYPES[$report->deliverable_type] ?? \App\Services\ResearchHeadReportQueue::TYPES[$report->report_type] }}</p><p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Report date: {{ $report->report_date ? \Illuminate\Support\Carbon::parse($report->report_date)->format('M j, Y') : 'Not recorded' }}</p></div>
                        <div class="text-base text-slate-700 dark:text-slate-200">{{ \Illuminate\Support\Carbon::parse($report->received_at)->format('M j, Y') }}<p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ \Illuminate\Support\Carbon::parse($report->received_at)->diffForHumans() }}</p></div>
                        <span class="w-fit max-w-full rounded-md px-2.5 py-1.5 text-sm font-semibold border border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ \App\Services\ResearchHeadReportQueue::STATUSES[$report->review_status] ?? ucfirst($report->review_status) }}</span>
                        <a wire:navigate href="{{ $reportUrl }}" class="monitoring-secondary-action justify-self-start sm:justify-self-end"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.75" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M6.75 3.75h10.5A2.25 2.25 0 0 1 19.5 6v12a2.25 2.25 0 0 1-2.25 2.25H6.75A2.25 2.25 0 0 1 4.5 18V6a2.25 2.25 0 0 1 2.25-2.25Z" /></svg>{{ $report->review_status === 'pending' ? 'Review report' : 'View report' }}</a>
                    </article>
                @empty
                    <div class="px-5 py-12 text-center"><h3 class="text-xl font-bold text-slate-900 dark:text-white">{{ $status === 'pending' && $type === '' && $search === '' ? 'No reports awaiting review' : 'No matching reports' }}</h3><p class="mx-auto mt-2 max-w-md text-base leading-6 text-slate-500 dark:text-slate-400">{{ $status === 'pending' && $type === '' && $search === '' ? 'Submitted project reports will appear here when they are ready for review.' : 'Try another report type, review status, or search term.' }}</p></div>
                @endforelse
            </div>
        </div>
        @if ($reports->hasPages())<div class="border-t border-gray-100 px-5 py-4 dark:border-slate-800">{{ $reports->links() }}</div>@endif
    </section>
</div>
