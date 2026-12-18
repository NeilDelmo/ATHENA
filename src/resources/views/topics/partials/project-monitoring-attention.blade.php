@if ($attentionCount > 0)
    <section data-monitoring-attention @class(['overflow-hidden', 'mt-6 rounded-xl border border-slate-200 dark:border-slate-700' => ! $archived]) @unless ($archived) aria-labelledby="monitoring-attention-heading" @endunless>
        @unless ($archived)
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
                <h4 id="monitoring-attention-heading" class="text-base font-semibold text-slate-900 dark:text-white">Needs attention</h4>
                <span class="text-sm tabular-nums text-slate-600 dark:text-slate-400">{{ $attentionCount }} {{ Str::plural('item', $attentionCount) }}</span>
            </div>
        @endunless
        <div class="monitoring-attention-items divide-y divide-slate-200 dark:divide-slate-700">
            @foreach ($reviewGroups->prepend($otherIssues, '') as $label => $issues)
                @if ($issues->isNotEmpty())
                    <div @if ($label !== '') data-monitoring-review-group="{{ $label }}" @endif>
                        @if ($label !== '')
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 bg-slate-50 px-4 py-2 dark:border-slate-800 dark:bg-slate-800">
                                <h5 class="text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $label }}</h5>
                                <span class="text-sm tabular-nums text-slate-600 dark:text-slate-400">{{ $issues->count() }} {{ str('report')->plural($issues->count()) }}</span>
                            </div>
                        @endif
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($issues as $issue)
                                @php
                                    $type = $issue['type'];
                                    $reportWithOffice = $label !== '' && Auth::user()->isUsingWorkspace('research_head') && $issue['review_stage'] === 'secretary';
                                    $taskUrl = match (true) {
                                        $reportWithOffice => $type === 'terminal_review' ? '#terminal-reports' : '#progress-reports',
                                        in_array($type, ['quarterly', 'progress_quarterly', 'delayed']) => '#progress-reports',
                                        in_array($type, ['terminal', 'completion']) => '#terminal-reports',
                                        $type === 'budget' => '#monitoring-tool-'.$projectHealth['report_id'],
                                        default => $issue['url'],
                                    };
                                    $taskLabel = match (true) {
                                        $reportWithOffice => 'View reporting status',
                                        $label !== '' => 'View report',
                                        in_array($type, ['quarterly', 'progress_quarterly', 'delayed']) => 'View quarterly reports',
                                        $type === 'terminal' => 'Go to Terminal Report',
                                        $type === 'completion' => 'View closeout',
                                        $type === 'budget' => 'View reported budget',
                                        default => 'View details',
                                    };
                                    $issueLabel = match (true) {
                                        $type === 'budget' => 'Latest report shows at least half of the budget remains',
                                        $label !== '' => str($issue['issue'])->before(' · '),
                                        default => $issue['issue'],
                                    };
                                @endphp
                                <li class="monitoring-action-row">
                                    <div class="monitoring-action-copy">
                                        <p class="break-words font-semibold text-slate-900 dark:text-slate-100">{{ $issueLabel }}</p>
                                        <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ in_array($type, ['quarterly', 'progress_quarterly']) ? 'Oldest missing report · ' : '' }}{{ $issue['days'] !== null ? $issue['days'].' '.str('day')->plural($issue['days']).' '.$issue['basis'] : $issue['basis'] }}</p>
                                    </div>
                                    <a data-monitoring-task-link href="{{ $taskUrl }}" aria-label="{{ $taskLabel }} ({{ $issueLabel }})" class="monitoring-secondary-action">{{ $taskLabel }} @unless ($archived)<span aria-hidden="true">→</span>@endunless</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @endforeach
            <x-monitoring-work-plan-alert :activities="$overdueWorkPlanActivities ?? []" />
        </div>
    </section>
@endif
