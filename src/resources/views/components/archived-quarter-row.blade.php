@props(['row', 'progressRow', 'canViewProgress', 'topic'])

@php
    $tool = $row['report'];
    $progress = $canViewProgress ? ($progressRow['report'] ?? null) : null;
    $documents = [
        ['name' => 'Monitoring tool', 'record' => $tool, 'id' => 'monitoring-tool-'.$tool?->id, 'status' => $row['status']],
        ['name' => 'Progress report', 'record' => $progress, 'id' => 'narrative-report-'.$progress?->id, 'status' => $progressRow['status'] ?? null],
    ];
@endphp

<section data-reporting-quarter="{{ $row['quarter'] }}" aria-labelledby="archive-quarter-{{ $row['quarter'] }}" class="min-w-0 overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
    <header data-reporting-period class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 bg-slate-50 px-4 py-2.5 dark:bg-slate-800">
        <h5 id="archive-quarter-{{ $row['quarter'] }}" class="font-semibold text-slate-950 dark:text-white">Quarter {{ $row['quarter'] }}</h5>
        <span class="text-sm text-slate-600 dark:text-slate-300">{{ $row['start']->format($row['start']->year === $row['end']->year ? 'M j' : 'M j, Y') }} – {{ $row['end']->format('M j, Y') }}</span>
        @if ($row['has_overdue_targets'] ?? false)
            <span class="w-full text-sm text-amber-800 dark:text-amber-300">Incomplete targets</span>
        @endif
    </header>
    @if ((! $tool || $tool->isPrepared()) && (! $progress || $progress->isPrepared()))
        <p class="px-4 py-3 text-sm text-slate-500 dark:text-slate-400">No reports on file</p>
    @else
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach ($documents as $document)
                <li @if ($loop->first) data-monitoring-quarter="{{ $row['quarter'] }}" @else data-progress-quarter="{{ $row['quarter'] }}" @endif>
                    @if ($document['record'] && ! $document['record']->isPrepared())
                        <button type="button" class="archive-document" aria-controls="{{ $document['id'] }}"
                            aria-label="View {{ strtolower($document['name']) }} for {{ $row['label'] }}"
                            x-bind:aria-expanded="openReportId === '{{ $document['id'] }}'" x-on:click="toggleReport('{{ $document['id'] }}')">
                            <svg aria-hidden="true" class="h-5 w-5 shrink-0 text-slate-500 dark:text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round"><path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8l-5-5Z"/><path d="M14 3v5h5M8 12h8m-8 4h6"/></svg>
                            <span class="min-w-0 flex-1">
                                {{ $document['name'] }}
                                @if ($document['record']->review_status !== 'reviewed')
                                    <span class="block text-sm font-normal text-slate-600 dark:text-slate-300">{{ $document['status'] }}</span>
                                @endif
                            </span>
                            <span aria-hidden="true" class="archive-document-action" x-text="openReportId === '{{ $document['id'] }}' ? 'Close' : 'Open'">Open</span>
                        </button>
                    @else
                        <p class="px-4 py-3 text-sm text-slate-500 dark:text-slate-400">{{ $document['name'] }} unavailable</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

@if ($tool && ! $tool->isPrepared())
    <div id="monitoring-tool-{{ $tool->id }}" x-cloak x-show="openReportId === 'monitoring-tool-{{ $tool->id }}'" class="col-span-full min-w-0 md:order-last">
        <x-monitoring-tool-report-details :topic="$topic" :report="$tool" :closable="true" />
    </div>
@endif
@if ($progress && ! $progress->isPrepared())
    <div id="narrative-report-{{ $progress->id }}" data-narrative-history-entry="{{ $progress->id }}" x-cloak x-show="openReportId === 'narrative-report-{{ $progress->id }}'" class="col-span-full min-w-0 md:order-last">
        <x-progress-report-details :topic="$topic" :report="$progress" :quarter="$row['quarter']" :progress-percentage="$tool?->isSubmitted() ? $tool->progress_percentage : null" :closable="true" />
    </div>
@endif
