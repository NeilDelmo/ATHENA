@props(['topic', 'rows'])

@php
    $office = auth()->user()->isUsingWorkspace(\App\Models\User::WORKSPACE_RESEARCH_SECRETARY);
    $canUpload = auth()->user()->can('submitFinalDeliverables', $topic);
    $canReview = auth()->user()->can('reviewFinalDeliverables', $topic);
    $submissionErrors = $errors->getBag('finalDeliverables');
@endphp

<section id="final-deliverables" data-final-deliverables aria-labelledby="final-deliverables-heading"
    class="scroll-mt-36 overflow-hidden rounded-xl border border-slate-200 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
    <header class="border-b-2 border-[#b78d51] bg-brand px-5 py-5 text-white sm:px-6">
        <h3 id="final-deliverables-heading" class="text-2xl font-bold tracking-tight">Final deliverables</h3>
        <p class="mt-1 text-sm leading-6 text-rose-100">The Research Office Secretary checks each submission before forwarding it to the Research Head.</p>
    </header>
    @if (session('deliverable_warning'))
        <p role="alert" class="bg-amber-50 px-5 py-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100 sm:px-6">{{ session('deliverable_warning') }}</p>
    @endif
    @if ($submissionErrors->any())
        <div role="alert" class="bg-gray-50 px-5 py-3 text-sm text-red-800 dark:bg-slate-800 dark:text-red-200 sm:px-6">
            @foreach ($submissionErrors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif
    <table aria-labelledby="final-deliverables-heading" class="block w-full table-fixed text-left text-sm lg:table">
        <thead class="sr-only bg-gray-50 text-brand dark:bg-slate-800 dark:text-slate-300 lg:not-sr-only lg:table-header-group">
            <tr>
                <th scope="col" class="w-[32%] px-6 py-3">Document</th>
                <th scope="col" class="w-[28%] px-6 py-3">Status</th>
                <th scope="col" class="px-6 py-3">Actions</th>
            </tr>
        </thead>
        <tbody class="block divide-y divide-slate-200 rounded-b-xl dark:divide-slate-700 lg:table-row-group">
            @foreach ($rows as $row)
                @php
                    $type = $row['type'];
                    $file = $row['document'];
                    $retry = $submissionErrors->any() && old('deliverable_type') === $type;
                    $status = match ($row['status']) {
                        'Signed', 'Accepted' => 'reviewed',
                        'Awaiting secretary review', 'Awaiting Research Head review', 'Awaiting office review', 'Awaiting signed copy' => 'pending',
                        'Corrections requested', 'File unavailable' => 'revision_requested',
                        default => 'unsubmitted',
                    };
                @endphp
                <tr data-final-deliverable="{{ $type }}" class="grid gap-2 px-5 py-4 sm:px-6 lg:table-row">
                    <th scope="row" class="min-w-0 text-base font-semibold lg:px-6 lg:py-4">
                        {{ $row['label'] }}
                        @if ($file && $type === 'terminal')
                            <span class="block break-all text-sm font-normal">{{ $file['filename'] }}</span>
                        @elseif ($file)
                            <a class="block break-all text-sm font-normal text-brand underline underline-offset-2 dark:text-red-300"
                                href="{{ $file['download_url'] }}" aria-label="Download {{ $file['filename'] }}">{{ $file['filename'] }}</a>
                        @endif
                    </th>
                    <td class="min-w-0 lg:px-6 lg:py-4">
                        <x-report-review-status :status="$status" :label="$row['status']" />
                        @isset($row['similarity_percentage'])
                            <p class="mt-1 tabular-nums">{{ $row['similarity_percentage'] }}% similarity</p>
                        @endisset
                        @if ($row['secretary_remarks'] ?? null)
                            <p class="mt-2 whitespace-pre-line break-words text-slate-600 dark:text-slate-300"><strong class="block font-semibold">Secretary</strong>{{ $row['secretary_remarks'] }}</p>
                        @endif
                        @if ($row['remarks'] ?? null)
                            <p class="mt-1 whitespace-pre-line break-words text-slate-600 dark:text-slate-300"><strong class="block font-semibold">Research Head</strong>{{ $row['remarks'] }}</p>
                        @endif
                    </td>
                    <td class="min-w-0 lg:px-6 lg:py-4">
                        <div class="flex flex-wrap items-start gap-2">
                            @if ($type === 'terminal')
                                <a class="monitoring-secondary-action" href="{{ $file ? $file['download_url'] : $row['report_url'] }}">
                                    {{ $file ? 'Download signed PDF' : 'Open terminal report' }}
                                </a>
                            @elseif ($file && $file['view_url'])
                                <a class="monitoring-secondary-action" target="_blank" rel="noopener" href="{{ $file['view_url'] }}">Open PDF</a>
                            @endif
                            @if ($canUpload && ($row['can_upload'] ?? false))
                                <details class="min-w-0 max-w-full open:w-full" @if ($retry) open @endif>
                                    <summary class="workspace-primary cursor-pointer list-none">{{ $file ? 'Upload corrected PDF' : 'Upload PDF' }}</summary>
                                    <form class="mt-3 grid gap-3" method="POST" action="{{ route('topics.final-deliverables.store', $topic) }}" enctype="multipart/form-data">
                                        @csrf
                                        <input type="hidden" name="deliverable_type" value="{{ $type }}">
                                        <label class="grid min-w-0 gap-1 font-medium">
                                            PDF file (up to 25 MB)
                                            <input class="w-full min-w-0 text-sm" type="file" name="document" accept=".pdf,application/pdf" required>
                                        </label>
                                        @if ($type === \App\Models\ProjectDocument::DELIVERABLE_TURNITIN)
                                            <label class="grid gap-1 font-medium">
                                                Turnitin similarity percentage
                                                <input class="workspace-input w-28" type="number" name="similarity_percentage" min="0" max="100" step="0.01" value="{{ $retry ? old('similarity_percentage') : '' }}" required>
                                            </label>
                                        @endif
                                        <button type="submit" class="workspace-primary justify-self-start">Send to secretary</button>
                                    </form>
                                </details>
                            @elseif ($canReview && ($row['review_url'] ?? null))
                                <details class="min-w-0 max-w-full open:w-full" @if ($retry) open @endif>
                                    <summary class="workspace-primary cursor-pointer list-none">Review</summary>
                                    <form class="mt-3 grid gap-3" method="POST" action="{{ $row['review_url'] }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="deliverable_type" value="{{ $type }}">
                                        <label class="grid gap-1 font-medium">
                                            Remarks (required for corrections)
                                            <textarea class="workspace-input w-full" name="review_remarks" rows="2" maxlength="2000">{{ $retry ? old('review_remarks') : '' }}</textarea>
                                        </label>
                                        <div class="flex flex-wrap gap-2">
                                            <button type="submit" name="review_status" value="{{ $office ? 'forward' : 'accepted' }}" class="workspace-primary whitespace-normal">{{ $office ? 'Forward to Research Head' : 'Accept' }}</button>
                                            <button type="submit" name="review_status" value="corrections_requested" class="monitoring-secondary-action">Request corrections</button>
                                        </div>
                                    </form>
                                </details>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</section>
