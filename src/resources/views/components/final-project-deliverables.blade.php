@props(['topic', 'rows'])

@php
    $office = auth()->user()->isUsingWorkspace(\App\Models\User::WORKSPACE_RESEARCH_SECRETARY);
    $canUpload = auth()->user()->can('submitFinalDeliverables', $topic);
    $canReview = auth()->user()->can('reviewFinalDeliverables', $topic);
    $submissionErrors = $errors->getBag('finalDeliverables');
    $initial = $submissionErrors->any() ? old('deliverable_type') : null;
    $hasActions = collect($rows)->contains(fn (array $row): bool => ($canUpload && ($row['can_upload'] ?? false)) || ($canReview && ($row['review_url'] ?? null)));
    $icon = 'workspace-icon focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand dark:focus-visible:outline-white';
@endphp

<section id="final-deliverables" data-final-deliverables aria-labelledby="final-deliverables-heading"
    x-data="finalDeliverables(@js($initial))"
    class="min-w-0 scroll-mt-36 rounded-xl border border-slate-200 bg-slate-50 p-3 text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 sm:p-5">
    <header class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h3 id="final-deliverables-heading" class="text-xl font-bold tracking-tight">Final deliverables</h3>
        @if ($canUpload)
            <span class="text-sm text-slate-500 dark:text-slate-400">PDF · 25 MB max</span>
        @endif
    </header>
    @if (session('deliverable_warning'))
        <p role="alert" class="bg-amber-50 px-5 py-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100 sm:px-6">{{ session('deliverable_warning') }}</p>
    @endif
    @if ($submissionErrors->any())
        <div role="alert" class="bg-red-50 px-5 py-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200 sm:px-6">
            @foreach ($submissionErrors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    <table aria-labelledby="final-deliverables-heading" class="grid w-full min-w-0 grid-cols-1 gap-3 text-left text-sm">
        <thead class="sr-only">
            <tr><th scope="col">Document</th><th scope="col">Status</th><th scope="col">Actions</th></tr>
        </thead>
        @foreach ($rows as $row)
            @php
                $type = $row['type'];
                $file = $row['document'];
                $retry = $initial === $type;
                $upload = $canUpload && ($row['can_upload'] ?? false);
                $review = $canReview && ($row['review_url'] ?? null);
                $correcting = $retry && old('review_status') === \App\Models\ProjectDocument::REVIEW_CORRECTIONS;
                $action = $upload ? ($file ? 'Upload corrected PDF' : 'Upload PDF') : 'Review';
                $actionLabel = $action.' for '.$row['label'];
                $preview = $file ? [
                    'filename' => $file['filename'],
                    'url' => $file['view_url'] ?? $file['download_url'],
                    'download' => $file['download_url'],
                ] : null;
                $status = match ($row['status']) {
                    'Signed', 'Accepted' => 'reviewed',
                    'Awaiting secretary review', 'Awaiting Research Head review', 'Awaiting office review', 'Awaiting signed copy' => 'pending',
                    'Corrections requested', 'File unavailable' => 'revision_requested',
                    default => 'unsubmitted',
                };
            @endphp
            <tbody data-deliverable-card="{{ $type }}" class="block min-w-0 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <tr data-final-deliverable="{{ $type }}">
                    <th scope="row" id="final-name-{{ $type }}" class="min-w-0">
                        <x-final-deliverable-file :file="$file" :label="$row['label']" :score="$row['similarity_percentage'] ?? null" />
                    </th>
                    <td data-deliverable-status class="flex min-w-0 items-center">
                        <x-report-review-status :status="$status" :label="$row['status']" :action-label="match ($row['status']) {
                            'Awaiting secretary review' => 'With secretary',
                            'Awaiting Research Head review' => 'With Research Head',
                            default => null,
                        }" class="!border-0 !bg-transparent !px-0 !py-0" />
                    </td>
                    <td data-deliverable-actions class="flex items-center justify-end gap-2.5">
                        @if ($file)
                            <div class="flex items-center divide-x divide-slate-200 rounded-lg border border-slate-200 dark:divide-slate-600 dark:border-slate-600">
                                <button type="button" class="{{ $icon }} !h-[42px] !rounded-r-none" aria-label="Preview {{ $file['filename'] }}" title="Preview"
                                    aria-haspopup="dialog" @click="preview(@js($preview))">
                                    <x-report-library-icon name="preview" class="!h-5 !w-5" />
                                </button>
                                <a class="{{ $icon }} !h-[42px] !rounded-l-none" href="{{ $file['download_url'] }}" aria-label="Download {{ $file['filename'] }}" title="Download">
                                    <x-report-library-icon name="download" class="!h-5 !w-5" />
                                </a>
                            </div>
                        @elseif ($type === 'terminal')
                            <a class="{{ $icon }} border border-slate-200 dark:border-slate-600" href="{{ $row['report_url'] }}" aria-label="Open terminal report" title="Open terminal report">
                                <x-report-library-icon name="folder-open" class="!h-5 !w-5" />
                            </a>
                        @endif
                        @if ($upload || $review)
                            <button type="button" id="final-toggle-{{ $type }}"
                                aria-expanded="{{ $retry ? 'true' : 'false' }}" aria-controls="final-form-{{ $type }}"
                                :aria-expanded="openForm === @js($type)" aria-describedby="final-name-{{ $type }}"
                                aria-label="{{ $actionLabel }}" title="{{ $action }}"
                                :aria-label="openForm === @js($type) ? 'Close' : @js($actionLabel)"
                                :title="openForm === @js($type) ? 'Close' : @js($action)"
                                @click="toggleForm(@js($type))"
                                class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:focus-visible:outline-white"
                                :class="openForm === @js($type) ? 'border-slate-300 bg-white text-slate-700 dark:border-slate-600 dark:bg-slate-700 dark:text-white' : 'border-brand bg-brand text-white hover:bg-brand-soft dark:border-red-700 dark:bg-red-700 dark:hover:bg-red-800'">
                                <span x-show="openForm !== @js($type)">
                                    @if ($upload)
                                        <x-report-library-icon name="upload" class="!h-5 !w-5" />
                                    @else
                                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                                            <path d="M8 5H5v16h14V5h-3M8 3h8v4H8zM8 14l3 3 5-6"/>
                                        </svg>
                                    @endif
                                </span>
                                <svg x-cloak x-show="openForm === @js($type)" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
                            </button>
                        @elseif ($file && $hasActions)
                            <span class="w-11 shrink-0" aria-hidden="true"></span>
                        @endif
                    </td>
                </tr>
                @if (($row['secretary_remarks'] ?? null) || ($row['remarks'] ?? null))
                    <tr class="block">
                        <td colspan="3" class="block px-3 pb-4 text-slate-700 sm:px-5 dark:text-slate-300">
                            @foreach (['secretary_remarks' => 'Research Office Secretary', 'remarks' => 'Research Head'] as $key => $author)
                                @if ($row[$key] ?? null)
                                    <p class="whitespace-pre-line [overflow-wrap:anywhere]"><strong class="font-semibold">{{ $author }}</strong> &mdash; {{ $row[$key] }}</p>
                                @endif
                            @endforeach
                        </td>
                    </tr>
                @endif
                @if ($upload || $review)
                    <tr id="final-form-{{ $type }}" x-cloak x-show="openForm === @js($type)" class="block"
                        @keydown.escape.stop.prevent="closeForm()">
                        <td colspan="3" class="block rounded-b-xl border-t border-slate-200 p-3 dark:border-slate-700 sm:px-5 sm:py-4">
                            @if ($upload)
                                <form x-data="deliverableUpload" aria-labelledby="final-name-{{ $type }}"
                                    class="final-deliverable-upload"
                                    method="POST" action="{{ route('topics.final-deliverables.store', $topic) }}" enctype="multipart/form-data">
                                    @csrf
                                    <input type="hidden" name="deliverable_type" value="{{ $type }}">
                                    <div class="grid min-w-0 grid-cols-1">
                                        <label x-show="!selected" class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed border-slate-400 bg-slate-50 font-medium hover:border-brand focus-within:ring-2 focus-within:ring-brand dark:bg-slate-800 dark:focus-within:ring-white">
                                            <input class="sr-only" type="file" name="document" x-ref="documentInput" aria-label="Choose PDF for {{ $row['label'] }}"
                                                accept=".pdf,application/pdf" required @change="select($el)">
                                            <x-report-library-icon name="upload" class="!h-5 !w-5" />
                                            Choose PDF
                                        </label>
                                        <template x-for="selection in selected ? [selected] : []" :key="selection.url">
                                            <div class="flex min-w-0 items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 py-2 pl-3 pr-1 dark:border-slate-600 dark:bg-slate-800">
                                                <x-final-deliverable-file selected />
                                                <div class="flex shrink-0">
                                                    <button type="button" aria-label="Preview selected PDF" title="Preview" class="{{ $icon }}" aria-haspopup="dialog" @click="preview(selection)">
                                                        <x-report-library-icon name="preview" class="!h-5 !w-5" />
                                                    </button>
                                                    <button type="button" aria-label="Remove selected PDF" title="Remove" class="{{ $icon }}" @click="clearSelection()">
                                                        <x-report-library-icon name="remove" class="!h-5 !w-5" />
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                    @if ($type === \App\Models\ProjectDocument::DELIVERABLE_TURNITIN)
                                        <p class="text-sm text-slate-600 dark:text-slate-300">The score is read automatically on submission.</p>
                                    @endif
                                    <p role="alert" x-cloak x-show="error" x-text="error" class="text-sm text-red-700 dark:text-red-300"></p>
                                    <button type="submit" :disabled="!selected" class="workspace-primary shrink-0 !text-sm">
                                        <x-report-library-icon name="submit" class="!h-4 !w-4" /> Send to secretary
                                    </button>
                                </form>
                            @else
                                <form x-data="{ correcting: @js($correcting) }" class="grid gap-3" method="POST" action="{{ $row['review_url'] }}" aria-labelledby="final-name-{{ $type }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="deliverable_type" value="{{ $type }}">
                                    <div x-show="!correcting" class="final-deliverable-decisions">
                                        <button type="button" x-ref="requestButton" class="monitoring-secondary-action !text-sm" aria-controls="correction-{{ $type }}"
                                            @click="correcting = true; $nextTick(() => $refs.remarks.focus())">Request corrections</button>
                                        <button type="submit" :disabled="correcting" name="review_status" value="{{ $office ? 'forward' : 'accepted' }}" class="workspace-primary whitespace-normal !text-sm">{{ $office ? 'Forward to Research Head' : 'Accept' }}</button>
                                    </div>
                                    <div id="correction-{{ $type }}" x-cloak x-show="correcting" class="grid gap-3">
                                        <label class="grid min-w-0 gap-1.5 font-semibold">
                                            What needs to change?
                                            <textarea x-ref="remarks" class="workspace-input w-full font-normal" name="review_remarks" :disabled="!correcting" :required="correcting" rows="3" maxlength="2000">{{ $correcting ? old('review_remarks') : '' }}</textarea>
                                        </label>
                                        <div class="final-deliverable-decisions">
                                            <button type="button" class="monitoring-secondary-action !text-sm" @click="correcting = false; $nextTick(() => $refs.requestButton.focus())">Back</button>
                                            <button type="submit" name="review_status" value="corrections_requested" :disabled="!correcting" class="workspace-primary !text-sm">Send correction request</button>
                                        </div>
                                    </div>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endif
            </tbody>
        @endforeach
    </table>

    <x-modal name="final-pdf-preview" maxWidth="4xl" focusable class="!z-[140] sm:!py-[5vh]" data-submitted-report-preview-modal>
        <template x-if="show && previewFile">
            <x-submitted-report-document name="final-pdf" title="PDF preview" title-expression="previewFile.filename"
                preview-url="" download-url="" preview-url-expression="previewFile.url" download-url-expression="previewFile.download"
                viewer-label="Deliverable PDF" loading-label="Loading PDF…" expanded>
                <x-slot:fileActions>
                    <div class="flex shrink-0 items-center gap-1">
                        <a :href="previewFile.download" :download="previewFile.filename" class="{{ $icon }}" aria-label="Download PDF" title="Download">
                            <x-report-library-icon name="download" class="!h-5 !w-5" />
                        </a>
                        <button type="button" class="{{ $icon }}" @click="$dispatch('close')" aria-label="Close PDF preview" title="Close">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
                        </button>
                    </div>
                </x-slot:fileActions>
            </x-submitted-report-document>
        </template>
    </x-modal>
</section>
