@php($noticePreparedForSigning = $topic->hasPreparedNoticeToProceed())

<section id="notice-to-proceed" class="ntp-workspace scroll-mt-32 rounded-2xl border border-slate-200">
    <div class="rounded-t-2xl border-b border-slate-200 bg-slate-50 px-5 py-6 dark:border-slate-700 dark:bg-slate-900 sm:px-7">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
            <div>
                <h3 tabindex="-1" class="text-2xl font-semibold tracking-tight text-gray-950 focus:outline-none">Notice to Proceed</h3>

                @if ($topic->hasIssuedNoticeToProceed())
                    <p class="mt-2 max-w-3xl text-base leading-6 text-gray-600">
                        Signed copy issued {{ $topic->notice_to_proceed_issued_at->format('M j, Y g:i A') }}
                        @if ($topic->noticeIssuer)
                            by {{ $topic->noticeIssuer->name }}
                        @endif.
                        {{ $topic->isCompletedProject() ? 'This notice remains part of the completed project archive.' : 'Project monitoring is now open.' }}
                    </p>
                @elseif ($canManageNoticeToProceed && $noticeToProceedForm === null)
                    <p class="mt-2 text-base font-semibold text-gray-950">Waiting for assessment clearance</p>
                    <p class="mt-1 max-w-3xl text-base leading-6 text-gray-600">The latest proposal version needs a signed passing GAD assessment and the co-evaluator’s For Endorsement recommendation.</p>
                @elseif ($noticePreparedForSigning && $noticeToProceedForm !== null)
                    <p class="mt-2 max-w-3xl text-base leading-6 text-gray-600">Review the saved details below, then download the unsigned PDF for signatures and upload the signed copy at the bottom.</p>
                @else
                    <p class="mt-2 max-w-3xl text-base leading-6 text-gray-600">The Research Office Secretary prepares the unsigned PDF, obtains signatures, and uploads the signed copy.</p>
                @endif
            </div>

            @if ($topic->hasIssuedNoticeToProceed())
                <div class="relative flex shrink-0 flex-col gap-2 sm:flex-row">
                    <a href="{{ route('topics.notice-to-proceed.download', $topic) }}" class="rh-button !min-h-12 !text-base gap-2">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 15v5h14v-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                        <span>Download signed PDF</span>
                    </a>
                </div>
            @elseif ($noticePreparedForSigning && $noticeToProceedForm !== null)
                <a href="{{ route('topics.notice-to-proceed.download-unsigned', $topic) }}" class="rh-button-secondary !min-h-12 !text-base shrink-0 gap-2">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 15v5h14v-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    <span>Download unsigned PDF</span>
                </a>
            @endif
        </div>
    </div>

    <p class="border-b border-slate-200 px-5 py-4 text-sm leading-6 text-gray-600 dark:border-slate-700 dark:text-slate-300 sm:px-7">This notice authorizes the approved proposal and its Work Plan. The approved dates below set the timeline for monitoring the Work Plan's activities; releasing the signed copy opens project monitoring.</p>

    @if ($topic->hasIssuedNoticeToProceed())
        <div class="grid gap-px border-b border-gray-200 bg-gray-200 sm:grid-cols-3">
            <div class="bg-white px-5 py-4">
                <p class="text-base font-black uppercase tracking-wider text-gray-500">Document</p>
                <p class="mt-1 truncate text-base font-bold text-gray-900">{{ $topic->notice_to_proceed_original_filename }}</p>
            </div>
            <div class="bg-white px-5 py-4">
                <p class="text-base font-black uppercase tracking-wider text-gray-500">Approved period</p>
                <p class="mt-1 text-base font-bold text-gray-900">
                    {{ data_get($topic->notice_to_proceed_data, 'approved_start_date', '—') }} to {{ data_get($topic->notice_to_proceed_data, 'approved_end_date', '—') }}
                </p>
            </div>
            <div class="bg-white px-5 py-4">
                <p class="text-base font-black uppercase tracking-wider text-gray-500">Approved budget</p>
                <p class="mt-1 text-base font-bold text-gray-900">Php {{ number_format((float) data_get($topic->notice_to_proceed_data, 'approved_budget', 0), 2) }}</p>
            </div>
        </div>
    @endif

    @if ($canManageNoticeToProceed && $noticeToProceedForm && ! $topic->isCompletedProject() && ! $topic->hasIssuedNoticeToProceed())
        <div
            class="p-5 sm:p-7"
            data-proposal-paper-workspace
            x-data="noticeToProceedForm({
                previewUrl: @js(route('topics.notice-to-proceed.preview', $topic)),
                csrfToken: @js(csrf_token()),
            })"
            data-notice-to-proceed-autosave="true"
        >
            <form id="notice-to-proceed-form-{{ $topic->id }}" x-ref="form" data-notice-to-proceed-autosave-form method="POST" action="{{ route('topics.notice-to-proceed.store', $topic) }}" class="space-y-6" @submit="submitNoticeDetails">
                @csrf

                <x-proposal-writing-toolbar :toolbar-id="'notice-to-proceed-tools-'.$topic->id" data-notice-writing-toolbar aria-label="Notice to Proceed tools">
                    <x-slot:context>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <p class="proposal-writing-target">Editing: <span>Notice to Proceed</span></p>
                            <x-proposal-autosave-status />
                        </div>
                    </x-slot:context>
                    <div class="proposal-writing-toolbar-row" role="toolbar" aria-label="Notice to Proceed editing and preview">
                        <div class="proposal-writing-buttons">
                            <button type="button" data-notice-to-proceed-preview-button @click="showProposalPreview()" :aria-expanded="previewPaneOpen" aria-controls="notice-to-proceed-preview-panel-{{ $topic->id }}" aria-haspopup="dialog" :disabled="previewLoading || submitting">
                                <svg class="inline h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <span x-show="!previewLoading">Preview notice</span>
                                <span x-show="previewLoading" x-cloak>Generating preview...</span>
                            </button>
                            <button type="submit" form="notice-to-proceed-form-{{ $topic->id }}" :disabled="submitting || previewLoading" class="!border-red-700 !bg-red-700 !text-white hover:!bg-red-800">
                                <svg class="inline h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M5 3h12l4 4v14H3V3h2Zm2 0v6h10V3M7 21v-8h10v8" stroke-linejoin="round"/></svg>
                                <span x-show="!submitting">Save notice details</span>
                                <span x-show="submitting" x-cloak>Saving details...</span>
                            </button>
                        </div>
                    </div>
                </x-proposal-writing-toolbar>

                @error('notice_to_proceed')
                    <div class="rounded-2xl border border-red-600 bg-gray-50 px-4 py-3 text-base font-bold text-red-800 dark:text-red-200">{{ $message }}</div>
                @enderror

                <div class="space-y-6">
                    <div class="ntp-form-section">
                        <h4 class="text-lg font-semibold text-gray-950">Project details</h4>

                        <div class="mt-5 grid gap-6 md:grid-cols-2" x-data="{ projectStaff: @js(old('researcher_names', $noticeToProceedForm['researcher_names'])) }">
                            <div>
                                <span class="block text-base font-semibold leading-6 text-slate-800 dark:text-slate-200">Project staff</span>
                                <div class="mt-2 space-y-2">
                                    <template x-for="(staffMember, index) in projectStaff" :key="index">
                                        <div class="flex min-w-0 items-center gap-2">
                                            <input data-project-staff-input type="text" :name="`researcher_names[${index}]`" x-model="projectStaff[index]" required maxlength="255" placeholder="Full name" class="block min-w-0 w-full" :aria-label="`Project staff member ${index + 1}`">
                                            <button type="button" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-gray-100 hover:text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand dark:hover:bg-slate-700 dark:hover:text-red-300" x-show="projectStaff.length > 1" @click="projectStaff.splice(index, 1)" :aria-label="`Remove project staff member ${index + 1}`"><svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6" stroke-linecap="round" /></svg></button>
                                        </div>
                                    </template>
                                </div>
                                @error('researcher_names')<p class="mt-2 text-base font-semibold text-red-700">{{ $message }}</p>@enderror
                                @error('researcher_names.*')<p class="mt-2 text-base font-semibold text-red-700">{{ $message }}</p>@enderror
                                <div class="mt-3 space-y-3">
                                    <button data-add-project-staff type="button" class="flex min-h-11 w-full items-center justify-center gap-2 rounded-lg border border-dashed border-slate-300 bg-white px-4 py-2.5 text-base font-semibold text-brand hover:border-slate-500 hover:bg-brand-wash focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-rose-800 dark:bg-slate-800 dark:text-rose-200 dark:hover:bg-slate-700" @click="projectStaff.push(''); $nextTick(() => $el.closest('[x-data]').querySelectorAll('[data-project-staff-input]').item(projectStaff.length - 1).focus())">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14M5 12h14" /></svg>
                                        <span>Add project staff</span>
                                    </button>
                                    <p class="text-base leading-5 text-slate-500 dark:text-slate-400">Names from the proposal. Add or update project staff as needed.</p>
                                </div>
                            </div>

                            <label class="block text-base font-bold text-gray-800">
                                <span class="block">Institution / campus</span>
                                <input name="campus_line" type="text" value="{{ old('campus_line', $noticeToProceedForm['campus_line']) }}" required maxlength="255" class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                                @error('campus_line')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                            </label>

                            <label class="block text-base font-bold text-gray-800 md:col-span-2">
                                Approved project title
                                <textarea name="project_title" rows="2" required maxlength="500" class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">{{ old('project_title', $noticeToProceedForm['project_title']) }}</textarea>
                                @error('project_title')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                            </label>
                        </div>
                    </div>

                    <div class="ntp-form-section">
                        <h4 class="text-lg font-semibold text-gray-950">Approval record</h4>

                        <div class="mt-4 grid gap-5 md:grid-cols-2">
                            <label class="block text-base font-bold text-gray-800">
                                Notice date
                                <x-date-picker id="notice-date" name="notice_date" :value="old('notice_date', $noticeToProceedForm['notice_date'])" required class="mt-2" />
                                @error('notice_date')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                            </label>

                            <div class="grid grid-cols-[minmax(0,1fr)_110px] gap-4">
                                <label class="block text-base font-bold text-gray-800">
                                    LREC Resolution No.
                                    <input name="resolution_number" type="text" value="{{ old('resolution_number', $noticeToProceedForm['resolution_number']) }}" required maxlength="50" placeholder="01" class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                                    @error('resolution_number')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                                </label>
                                <label class="block text-base font-bold text-gray-800">
                                    Series
                                    <input name="resolution_year" type="number" min="2000" max="2100" value="{{ old('resolution_year', $noticeToProceedForm['resolution_year']) }}" required class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                                    @error('resolution_year')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="ntp-form-section">
                    <h4 class="text-lg font-semibold text-gray-950">Schedule and budget</h4>
                    <p class="mt-1 text-base leading-5 text-gray-500">Update the proposed values if the final approval changed them.</p>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label class="block text-base font-bold text-gray-800">
                            Approved start date
                                <x-date-picker id="approved-start-date" name="approved_start_date" :value="old('approved_start_date', $noticeToProceedForm['approved_start_date'])" required class="mt-2" />
                            @error('approved_start_date')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="block text-base font-bold text-gray-800">
                            Approved end date
                                <x-date-picker id="approved-end-date" name="approved_end_date" :value="old('approved_end_date', $noticeToProceedForm['approved_end_date'])" required class="mt-2" />
                            @error('approved_end_date')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="block text-base font-bold text-gray-800">
                            Duration (months)
                            <input name="approved_duration_months" type="number" min="1" max="120" value="{{ old('approved_duration_months', $noticeToProceedForm['approved_duration_months']) }}" required class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                            @error('approved_duration_months')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                        </label>
                        <label class="block text-base font-bold text-gray-800">
                            Approved budget (Php)
                            <input name="approved_budget" type="number" min="0" max="999999999.99" step="0.01" value="{{ old('approved_budget', $noticeToProceedForm['approved_budget']) }}" required class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                            @error('approved_budget')<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                        </label>
                    </div>
                </div>

                <section data-notice-signatories class="ntp-form-section">
                    <h4 class="text-lg font-semibold text-gray-950">Authorized signatories</h4>
                    <p class="mt-1 text-base text-slate-500 dark:text-slate-400">Review the names and positions before preparing the notice.</p>
                    <div class="grid gap-5 border-t border-gray-200 bg-white p-5 lg:grid-cols-2">
                        <div class="space-y-4">
                            <p class="text-base font-black uppercase tracking-wider text-red-700">Issuing officer</p>
                            @foreach ([
                                'issuing_officer_name' => 'Name',
                                'issuing_officer_title' => 'Position',
                                'issuing_officer_committee_role' => 'Committee role',
                            ] as $field => $label)
                                <label class="block text-base font-bold text-gray-800">
                                    {{ $label }}
                                    <input name="{{ $field }}" type="text" value="{{ old($field, $noticeToProceedForm[$field]) }}" required maxlength="255" class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                                    @error($field)<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                                </label>
                            @endforeach
                        </div>
                        <div class="space-y-4">
                            <p class="text-base font-black uppercase tracking-wider text-red-700">Checking and verifying officer</p>
                            @foreach ([
                                'verifying_officer_name' => 'Name',
                                'verifying_officer_title' => 'Position',
                                'verifying_officer_committee_role' => 'Committee role',
                            ] as $field => $label)
                                <label class="block text-base font-bold text-gray-800">
                                    {{ $label }}
                                    <input name="{{ $field }}" type="text" value="{{ old($field, $noticeToProceedForm[$field]) }}" required maxlength="255" class="mt-2 block w-full rounded-xl border-gray-300 text-base shadow-sm focus:border-red-600 focus:ring-red-600">
                                    @error($field)<span class="mt-2 block text-base font-semibold text-red-700">{{ $message }}</span>@enderror
                                </label>
                            @endforeach
                        </div>
                    </div>
                </section>

                <div class="border-t border-slate-300 pt-6 dark:border-slate-700">
                    <div>
                        <p class="text-base font-black text-gray-950">Preview the unsigned PDF before preparing it for signatures.</p>
                        <p class="mt-1 text-base leading-5 text-gray-600">Previewing does not release anything. Faculty access and project monitoring remain locked until the signed PDF is uploaded.</p>
                    </div>
                </div>

                <p x-show="previewError" x-cloak x-text="previewError" class="rounded-2xl border border-red-600 bg-gray-50 px-4 py-3 text-base font-semibold text-red-700"></p>

                <x-proposal-document-preview
                    panel-id="notice-to-proceed-preview-panel-{{ $topic->id }}"
                    title="Notice to Proceed preview"
                    description="Unsigned notice generated from the current form details."
                    frame-title="Notice to Proceed document preview"
                />
            </form>

            @if ($noticePreparedForSigning)
                <section data-notice-signed-upload class="mt-8 rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                    <div class="border-b border-slate-200 bg-slate-50 px-5 py-4 dark:border-slate-700 dark:bg-slate-800">
                        <h4 class="text-lg font-semibold text-slate-900 dark:text-white">Signed notice and release</h4>
                        <p class="mt-1 text-base text-slate-600 dark:text-slate-300">After reviewing and saving the details above, download the unsigned PDF, obtain signatures, and upload the signed copy here.</p>
                    </div>
                    <form method="POST" action="{{ route('topics.notice-to-proceed.upload-signed', $topic) }}" enctype="multipart/form-data" class="p-5">
                        @csrf
                        <div class="space-y-5">
                            <div class="min-w-0 flex-1">
                                <x-file-dropzone
                                    id="signed-notice-to-proceed"
                                    name="signed_notice_to_proceed"
                                    label="Signed Notice to Proceed PDF"
                                    accept=".pdf"
                                    :required="true"
                                    :max-bytes="25 * 1024 * 1024"
                                />
                                @error('signed_notice_to_proceed')<p class="mt-2 text-base font-semibold text-red-700">{{ $message }}</p>@enderror
                            </div>
                            <div class="flex justify-end border-t border-slate-200 pt-5 dark:border-slate-700">
                            <button type="submit" class="rh-button !min-h-12 !text-base w-full min-w-0 gap-2 !whitespace-normal sm:w-auto"><svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path d="M12 3v12m-4-4 4 4 4-4M5 15v5h14v-5" stroke-linecap="round" stroke-linejoin="round" /></svg><span>Release papers and Notice to Proceed</span></button>
                            </div>
                        </div>
                    </form>
                </section>
            @endif
        </div>
    @elseif (! $topic->hasIssuedNoticeToProceed())
        <div class="px-5 py-5 text-base text-gray-600 sm:px-7">
            The Research Office Secretary will prepare the Notice to Proceed, obtain signatures, and upload the signed copy for release.
        </div>
    @endif
</section>
