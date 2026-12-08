@props(['topic', 'rows'])

@php
    $canUpload = auth()->user()->can('submitFinalDeliverables', $topic);
    $canReview = auth()->user()->can('reviewFinalDeliverables', $topic);
@endphp

<section id="final-deliverables" data-final-deliverables>
    <h3 class="text-lg font-semibold text-slate-950 dark:text-white">Final deliverables</h3>
    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">The signed Terminal Report appears here after it is recorded in Monitoring.</p>
    @if ($errors->finalDeliverables->any())
        <div class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200" role="alert">
            @foreach ($errors->finalDeliverables->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif
    <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
        <table class="w-full min-w-[42rem] text-left text-sm">
            <thead class="bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                <tr>
                    <th scope="col" class="px-4 py-3">Deliverable</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    <th scope="col" class="px-4 py-3">File and actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @foreach ($rows as $row)
                    <tr data-final-deliverable="{{ $row['type'] }}" class="align-top">
                        <th scope="row" class="px-4 py-4 font-semibold text-slate-950 dark:text-white">{{ $row['label'] }}</th>
                        <td class="min-w-44 px-4 py-4 text-slate-700 dark:text-slate-300">
                            <p class="font-medium">{{ $row['status'] }}</p>
                            @isset($row['similarity_percentage'])
                                <p class="mt-1">{{ $row['similarity_percentage'] }}% similarity</p>
                            @endisset
                            @if ($row['remarks'] ?? null)
                                <p class="mt-2 break-words">{{ $row['remarks'] }}</p>
                            @endif
                        </td>
                        <td class="min-w-72 space-y-3 px-4 py-4">
                            @if ($file = $row['document'])
                                <p class="break-all text-slate-700 dark:text-slate-300">{{ $file['filename'] }}</p>
                                <div class="flex flex-wrap gap-2">
                                    @if ($file['view_url'])
                                        <a class="workspace-secondary" target="_blank" rel="noopener" href="{{ $file['view_url'] }}">Open PDF</a>
                                    @endif
                                    <a class="workspace-secondary" href="{{ $file['download_url'] }}">Download PDF</a>
                                </div>
                            @elseif ($row['type'] === 'terminal')
                                <a class="workspace-secondary" href="{{ $row['report_url'] }}">Open Terminal Reports</a>
                            @endif
                            @if ($canUpload && ($row['can_upload'] ?? false))
                                <form class="space-y-3" method="POST" action="{{ route('topics.final-deliverables.store', $topic) }}" enctype="multipart/form-data">
                                    @csrf
                                    <input type="hidden" name="deliverable_type" value="{{ $row['type'] }}">
                                    <div>
                                        <label class="block font-medium" for="deliverable-file-{{ $row['type'] }}">PDF file</label>
                                        <input id="deliverable-file-{{ $row['type'] }}" class="w-full max-w-full text-sm" type="file" name="document" accept=".pdf,application/pdf" required>
                                    </div>
                                    @if ($row['type'] === \App\Models\ProjectDocument::DELIVERABLE_TURNITIN)
                                        <div>
                                            <label class="block font-medium" for="deliverable-similarity">Turnitin similarity percentage</label>
                                            <input id="deliverable-similarity" class="workspace-input w-28" type="number" name="similarity_percentage" min="0" max="100" step="0.01" value="{{ old('similarity_percentage') }}" required>
                                        </div>
                                    @endif
                                    <button type="submit" class="workspace-primary">{{ $file ? 'Upload corrected PDF' : 'Send for review' }}</button>
                                </form>
                            @elseif ($canReview && ($row['review_url'] ?? null))
                                <form class="space-y-3" method="POST" action="{{ $row['review_url'] }}">
                                    @csrf
                                    @method('PATCH')
                                    <div>
                                        <label class="block font-medium" for="deliverable-remarks-{{ $row['type'] }}">Review remarks</label>
                                        <textarea id="deliverable-remarks-{{ $row['type'] }}" class="workspace-input w-full" name="review_remarks" rows="2" maxlength="2000"></textarea>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <button type="submit" name="review_status" value="accepted" class="workspace-primary">Accept</button>
                                        <button type="submit" name="review_status" value="corrections_requested" class="workspace-secondary">Request corrections</button>
                                    </div>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
