@php
    $sections = ['presentations' => 'Paper presentations', 'publications' => 'Publications', 'ip_assets' => 'IP assets'];
    $rows = collect($sections)->keys()->flatMap(fn (string $section) => $reportData[$section]);
    $missingCount = $rows->sum(fn (array $row): int => count($row['missing']));
    $restoreRows = old('source_token') === $reportData['source_token'];
    $rowsJson = old('row_details_json');
    $restoredRows = is_string($rowsJson) && strlen($rowsJson) <= 5 * 1024 * 1024 ? json_decode($rowsJson, true, 32) : old('row_details', []);
    $restoredRows = is_array($restoredRows) ? $restoredRows : [];
    $inputClass = 'block min-h-11 w-full rounded-lg border-gray-300 text-base focus:border-brand focus:ring-brand dark:border-slate-700 dark:bg-slate-950 dark:text-white';
    $iconAction = 'workspace-icon focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $actionClass = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
    $errorSection = collect(['presentation' => 'presentations', 'publication' => 'publications', 'ip' => 'ip_assets'])
        ->first(fn (string $section, string $prefix): bool => $errors->has('row_details.'.$prefix.'-*.*'));
@endphp

<x-app-layout>
    <x-slot name="header">
        <x-page-header :title="'RMS quarterly report · Q'.$quarter.' '.$year" subtitle="Review submitted college outputs, complete the report details, and generate the campus Excel workbook.">
            <x-slot name="actions">
                <a href="{{ route('research_head.quarterly-reports.index', ['year' => $year]) }}" class="{{ $actionClass }} border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"><x-report-library-icon name="college" class="h-5 w-5" />College reports</a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <x-back-link href="{{ route('research_head.rms-quarterly-reports.index') }}">All RMS reports</x-back-link>

    <div data-rms-quarterly-reports data-proposal-paper-workspace x-data="reportPaperPreview(@js([
        'previewUrl' => route('research_head.rms-quarterly-reports.preview-draft'), 'title' => 'RMS quarterly report', 'openOnLoad' => request()->boolean('preview'),
    ]))" @input="markProposalPreviewStale()" @change="markProposalPreviewStale()" @resize.window.debounce.150ms="resizeProposalPaperPreview()">
        <div class="proposal-preview-workspace proposal-writing-columns" :class="{ 'proposal-writing-preview-hidden': !previewPaneOpen }">
        <div class="proposal-edit-pane space-y-5" :inert="previewFullscreen">
        @if (session('status'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-base text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</p>
        @endif
        @if (session('report_download_url'))
            <div class="flex flex-wrap items-center gap-3 text-sm text-slate-600 dark:text-slate-300"><p>Your download should start automatically.</p><a href="{{ session('report_download_url') }}" x-init="window.location.assign($el.href)" class="dashboard-action">Download Excel again</a></div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-red-600 bg-gray-50 p-4 text-base text-red-800 dark:border-red-500 dark:bg-slate-800 dark:text-red-200">
                <p class="font-semibold">Check the report before saving.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div data-rms-summary class="space-y-3">
            <section aria-labelledby="rms-workbook-heading" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="rms-summary-icon rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <x-report-library-icon name="calendar" class="!h-5 !w-5" />
                        </span>
                        <div>
                            <h2 id="rms-workbook-heading" class="text-lg font-bold leading-6 text-slate-950 dark:text-white">{{ $period['start']->format('F') }}–{{ $period['end']->format('F Y') }}</h2>
                            <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">{{ $report ? 'Draft saved '.$report->updated_at->format('M j, Y · g:i A') : 'Draft not yet saved' }}</p>
                        </div>
                    </div>
                    <div role="group" aria-label="Draft actions" class="rms-draft-actions grid grid-cols-2 divide-x divide-slate-200 rounded-lg border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                        <button type="submit" form="rms-report-form" name="intent" value="save" title="Save draft" class="{{ $iconAction }} !w-full !rounded-r-none">
                            <x-report-library-icon name="save" class="!h-5 !w-5" /><span class="sr-only">Save draft</span>
                        </button>
                        <button type="submit" form="rms-report-form" name="intent" value="preview" title="Save and preview" class="{{ $iconAction }} !w-full !rounded-l-none">
                            <x-report-library-icon name="preview" class="!h-5 !w-5" /><span class="sr-only">Save and preview</span>
                        </button>
                    </div>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3" aria-label="Workbook totals">
                    @foreach (['Output records' => $rows->count(), 'Fields to complete' => $missingCount] as $label => $count)
                        <div class="rms-workbook-total flex flex-col-reverse justify-end gap-1 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800">
                            <dt class="text-sm text-slate-600 dark:text-slate-300">{{ $label }}</dt>
                            <dd class="text-xl font-bold tabular-nums leading-6 text-slate-950 dark:text-white">{{ $count }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section data-rms-readiness="{{ $reportStatus['ready'] ? 'ready' : 'waiting' }}" aria-labelledby="rms-export-heading" class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div id="rms-export-readiness" class="flex min-w-0 items-center gap-3">
                        <span @class([
                            'rms-summary-icon rounded-lg',
                            'bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300' => $reportStatus['ready'],
                            'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-300' => ! $reportStatus['ready'],
                        ])>
                            <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="9" />
                                <path d="{{ $reportStatus['ready'] ? 'm8 12 3 3 5-6' : 'M12 7v5l3 2' }}" />
                            </svg>
                        </span>
                        <div>
                            <h3 id="rms-export-heading" class="font-semibold text-slate-950 dark:text-white">{{ $reportStatus['ready'] ? 'Excel download available' : 'Waiting for all colleges to submit' }}</h3>
                            <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">{{ $reportStatus['submitted_count'] }} of {{ $reportStatus['total_count'] }} college reports received</p>
                        </div>
                    </div>
                    <button type="submit" form="rms-report-form" name="intent" value="download" @disabled(! $reportStatus['ready']) aria-describedby="rms-export-readiness"
                        class="rms-export-action {{ $actionClass }} bg-brand text-white hover:bg-brand-soft disabled:cursor-not-allowed disabled:opacity-50">
                        <x-report-library-icon name="export" class="!h-5 !w-5" />Save &amp; download Excel
                    </button>
                </div>
                @if ($reportStatus['ready'] && $missingCount > 0)
                    <p class="mt-3 text-sm text-slate-600 dark:text-slate-300">Unfilled fields will be blank in Excel.</p>
                @endif
                @if ($reportStatus['downloaded_at'])
                    <div class="mt-3 flex flex-wrap justify-between gap-2 border-t border-slate-200 pt-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-400">
                        <p>Last downloaded <time datetime="{{ $reportStatus['downloaded_at']->toISOString() }}">{{ $reportStatus['downloaded_at']->format('M j, Y · g:i A') }}</time></p>
                        @if ($reportStatus['outdated'])
                            <p class="font-semibold text-amber-800 dark:text-amber-300">Updated since last download</p>
                        @endif
                    </div>
                @endif
            </section>

            <details class="group overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" @if (! $reportStatus['ready']) open @endif>
                <summary class="flex min-h-14 cursor-pointer items-center gap-3 px-4 py-3 text-slate-900 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand dark:text-white dark:hover:bg-slate-800 dark:focus-visible:outline-white">
                    <span class="rms-summary-icon rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <x-report-library-icon name="college" class="!h-5 !w-5" />
                    </span>
                    <span class="flex flex-1 flex-wrap items-center justify-between gap-x-3">
                        <span class="font-semibold">College reports</span>
                        <span class="text-sm text-slate-600 dark:text-slate-300">{{ count($reportStatus['missing_colleges']) }} pending</span>
                    </span>
                    <x-report-library-icon name="open" class="!h-4 !w-4 rotate-90 group-open:-rotate-90" />
                </summary>
                @php
                    $sources = collect($reportData['sources'])->keyBy('college');
                    $collegeStatuses = $reportStatus['colleges'] + array_fill_keys($sources->keys()->all(), 'submitted');
                @endphp
                <ul class="divide-y divide-slate-100 border-t border-slate-200 dark:divide-slate-800 dark:border-slate-700" aria-label="College submission status">
                    @foreach ($collegeStatuses as $college => $collegeStatus)
                        @php
                            $source = $sources->get($college);
                        @endphp
                        <li class="rms-college-row grid items-center gap-x-3 gap-y-1 px-4 py-3 text-sm">
                            <div class="min-w-0 text-slate-800 dark:text-slate-200">
                                <p>{{ $college }}</p>
                                @if ($source)
                                    <p class="text-xs text-slate-500 dark:text-slate-400">Version {{ $source['version'] }}</p>
                                @endif
                            </div>
                            <span @class(['font-medium', match ($collegeStatus) {
                                'submitted' => 'text-emerald-700 dark:text-emerald-300',
                                'returned' => 'text-amber-800 dark:text-amber-300',
                                default => 'text-slate-600 dark:text-slate-300',
                            }])>{{ match ($collegeStatus) { 'submitted' => 'Received', 'returned' => 'Returned', default => 'Pending' } }}</span>
                            @if ($source && $source['submission_id'])
                                <a href="{{ route('research_head.quarterly-reports.index', ['year' => $year, 'college' => $college, 'quarter' => $quarter]) }}" class="{{ $iconAction }}" aria-label="Open submitted report for {{ $college }}" title="Open submitted college report">
                                    <x-report-library-icon name="open" class="!h-5 !w-5" />
                                </a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if (in_array('returned', $reportStatus['colleges'], true))
                    <p class="border-t border-slate-200 px-4 py-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300">Returned reports count as pending until the coordinator resubmits them.</p>
                @endif
            </details>
        </div>

        {{-- Server validation reopens the section containing an invalid field. --}}
        <form data-report-preview-form method="POST" action="{{ route('research_head.rms-quarterly-reports.store') }}" novalidate class="space-y-5" id="rms-report-form" x-data="rmsQuarterlyReportForm" x-init="openSection(@js($errorSection ?? 'presentations'))" @formdata="serialize($event)"
            data-assistant-report-type="rms-quarterly" data-assistant-report-key="{{ $report ? 'rms-quarterly:'.$report->id : '' }}" data-assistant-report-save-mode="manual">
            @csrf
            <input type="hidden" name="reporting_year" value="{{ $year }}">
            <input type="hidden" name="reporting_quarter" value="{{ $quarter }}">
            <input type="hidden" name="source_token" value="{{ $reportData['source_token'] }}">
            <input type="hidden" name="draft_token" value="{{ session()->hasOldInput() ? old('draft_token', '') : ($report ?? new \App\Models\RmsQuarterlyReport)->draftToken() }}">

            <nav data-rms-section-navigation aria-label="Report sections" class="flex flex-wrap gap-2">
                @foreach ($sections as $section => $label)
                    <button type="button" @click="openSection('{{ $section }}')" aria-controls="rms-{{ $section }}" :aria-pressed="section === '{{ $section }}'" :class="section === '{{ $section }}' ? 'border-brand bg-brand-wash text-brand dark:border-rose-800 dark:bg-slate-800 dark:text-rose-200' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300 dark:hover:bg-slate-800'" class="{{ $actionClass }} border">
                        <x-report-library-icon :name="match ($section) { 'presentations' => 'presentation', 'publications' => 'publication', default => 'ip' }" class="h-5 w-5" />
                        {{ $label }}<span class="tabular-nums">({{ count($reportData[$section]) }})</span>
                    </button>
                @endforeach
            </nav>

            <x-assistant-report-editor :context="['report_type' => 'rms-quarterly', 'report_id' => $report?->id]" />

            <details class="dashboard-panel p-5" @if ($errors->has('campus') || $errors->has('signatories.*')) open @endif>
                <summary class="disclosure-summary secondary-action w-full justify-start text-left">Report details and signatories</summary>
                <div class="mt-4 space-y-5">
                    <div class="max-w-lg">
                        <x-input-label class="!text-base" for="rms-campus" value="Campus" />
                        <input id="rms-campus" name="campus" value="{{ old('campus', $report?->campus ?? 'ARASOF-Nasugbu') }}" required maxlength="255" class="{{ $inputClass }} mt-1">
                        <x-input-error :messages="$errors->get('campus')" class="mt-1 !text-base" />
                    </div>
                    @foreach (['prepared' => 'Prepared by', 'reviewed' => 'Reviewed by', 'approved' => 'Approved by'] as $role => $label)
                        <fieldset class="grid gap-3 sm:grid-cols-3">
                            <legend class="mb-2 text-base font-semibold text-gray-800 dark:text-slate-200">{{ $label }}</legend>
                            @foreach (['name' => 'Name', 'position' => 'Position', 'office' => 'Office'] as $field => $fieldLabel)
                                <div>
                                    <label for="rms-{{ $role }}-{{ $field }}" class="block text-base text-slate-600 dark:text-slate-400">{{ $fieldLabel }}</label>
                                    <input id="rms-{{ $role }}-{{ $field }}" name="signatories[{{ $role }}][{{ $field }}]" value="{{ old('signatories.'.$role.'.'.$field, $report?->signatories[$role][$field] ?? '') }}" maxlength="255" class="{{ $inputClass }} mt-1">
                                </div>
                            @endforeach
                        </fieldset>
                    @endforeach
                </div>
            </details>



            @foreach ($sections as $section => $label)
                <section id="rms-{{ $section }}" x-cloak x-show="section === '{{ $section }}'" class="dashboard-panel scroll-mt-6 overflow-hidden" aria-labelledby="rms-{{ $section }}-heading">
                    <div class="border-b border-gray-200 px-5 py-4 dark:border-slate-800"><h2 id="rms-{{ $section }}-heading" class="text-lg font-bold text-gray-950 dark:text-white">{{ $label }} <span class="font-normal text-slate-500 dark:text-slate-400">({{ count($reportData[$section]) }})</span></h2></div>
                    <div class="divide-y divide-slate-200 px-5 dark:divide-slate-800">
                        @forelse ($reportData[$section] as $row)
                            @php
                                $key = $row['key'];
                                $title = $row['values'][match ($section) {'presentations' => 'presentation_title', 'publications' => 'article_title', default => 'title'}] ?: 'Untitled record';
                            @endphp
                            <details class="py-4" @if ($errors->has('row_details.'.$key.'.*') || $errors->has('row_details.'.$key)) open @endif>
                                <summary class="disclosure-summary secondary-action w-full justify-start text-left">
                                    <span class="min-w-0 align-top">
                                        <span class="font-semibold text-gray-900 dark:text-white">{{ $loop->iteration }}. {{ $title }}</span>
                                        <span class="mt-1 block text-base text-slate-500 dark:text-slate-400">{{ $row['college'] }} · {{ count($row['missing']) }} fields to complete</span>
                                    </span>
                                </summary>
                                <div class="mt-5 space-y-4">
                                    @if ($row['missing'] !== [])<p class="text-base leading-6 text-amber-800 dark:text-amber-300">To complete: {{ implode(', ', $row['missing']) }}.</p>@endif
                                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                        @foreach (\App\Services\RmsQuarterlyReportData::FIELDS[$section] as $field => $definition)
                                            @php
                                                $path = 'row_details.'.$key.'.'.$field;
                                                $value = $restoreRows ? data_get($restoredRows, $key.'.'.$field, $row['values'][$field]) : $row['values'][$field];
                                                $id = $key.'-'.$field;
                                            @endphp
                                            <div class="min-w-0">
                                                <label for="{{ $id }}" class="mb-1 block text-base font-medium text-gray-700 dark:text-slate-300">{{ $definition['label'] }}</label>
                                                @if ($field === 'college')
                                                    <input id="{{ $id }}" value="{{ $row['college'] }}" readonly class="{{ $inputClass }} bg-gray-50 text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                                                @elseif ($definition['type'] === 'select')
                                                    <select id="{{ $id }}" name="row_details[{{ $key }}][{{ $field }}]" class="{{ $inputClass }}" @if ($errors->has($path)) aria-invalid="true" @endif>
                                                        <option value="">Select when known</option>
                                                        @foreach ($definition['options'] as $option)<option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>@endforeach
                                                    </select>
                                                @elseif (in_array($field, ['presentation_title', 'article_title', 'project_title', 'authors', 'presenter', 'inventors', 'remarks'], true))
                                                    <textarea id="{{ $id }}" name="row_details[{{ $key }}][{{ $field }}]" rows="2" maxlength="2000" class="{{ $inputClass }}" @if ($errors->has($path)) aria-invalid="true" @endif>{{ $value }}</textarea>
                                                @else
                                                    <input id="{{ $id }}" type="{{ in_array($definition['type'], ['date', 'url'], true) ? $definition['type'] : 'text' }}" name="row_details[{{ $key }}][{{ $field }}]" value="{{ $value }}" maxlength="{{ $definition['type'] === 'url' ? 2048 : ($field === 'sdgs' ? 255 : 2000) }}" class="{{ $inputClass }}" @if ($definition['type'] === 'date') min="{{ $period['start']->toDateString() }}" max="{{ $period['end']->toDateString() }}" @endif @if ($field === 'sdgs') placeholder="e.g. 3, 4, 9" aria-describedby="{{ $id }}-help" @endif @if ($errors->has($path)) aria-invalid="true" @endif>
                                                @endif
                                                @if ($field === 'sdgs')<p id="{{ $id }}-help" class="mt-1 text-base text-slate-500 dark:text-slate-400">SDG numbers 1–17, separated by commas.</p>
                                                @elseif ($field === 'project_status')<p class="mt-1 text-base text-slate-500 dark:text-slate-400">Leave blank for non-funded research.</p>@endif
                                                <x-input-error :messages="$errors->get($path)" class="mt-1 !text-base" />
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </details>
                        @empty
                            <div class="flex flex-col items-start gap-3 py-8">
                                <p class="text-base text-slate-500 dark:text-slate-400">No {{ strtolower($label) }} in the submitted college reports for this quarter.</p>
                                <a href="{{ route('research_head.quarterly-reports.index', ['year' => $year]) }}" class="{{ $actionClass }} border border-slate-200 text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">Review college submissions<x-report-library-icon name="open" class="h-4 w-4" /></a>
                            </div>
                        @endforelse
                    </div>
                </section>
            @endforeach

            <input type="hidden" name="form_complete" value="1">
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 py-4 dark:border-slate-800">
                <p class="text-base text-slate-500 dark:text-slate-400">{{ $missingCount }} fields to complete. You can save a draft at any time. Excel download requires all college reports.</p>
                <p class="text-base text-slate-500 dark:text-slate-400">Review each section before sending the report.</p>
            </div>
        </form>
        </div>
        <x-proposal-paper-preview panel-id="rms-report-preview-panel" preview-label="RMS quarterly report preview" frame-title="RMS quarterly report preview" />
        </div>
        <button type="button" x-show="!previewPaneOpen" x-cloak @click="showProposalPreview()" class="proposal-writing-preview-launcher" aria-controls="rms-report-preview-panel" :aria-expanded="previewPaneOpen">Preview paper</button>
    </div>
</x-app-layout>
