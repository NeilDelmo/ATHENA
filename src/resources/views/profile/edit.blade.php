<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Account Profile" />
    </x-slot>

    <x-back-link href="{{ route('dashboard') }}">Back to workspace</x-back-link>

    @php
        $workspaceDefinitions = \App\Models\User::workspaceDefinitions();
        $workspaces = $user->availableWorkspaces();
        $activeWorkspace = $user->activeWorkspace();
        $collegeLocked = $user->hasRole('research_coordinator');
        $collegeCode = array_search($user->college, \App\Models\User::COLLEGES, true);
        $selectedCollege = old('college', $user->college);
        $cvDefaults = old('cv_defaults', $user->cv_defaults ?? []);
        $cvDefaults = is_array($cvDefaults) ? $cvDefaults : [];
        $inputClass = 'mt-1.5 block min-h-11 w-full rounded-xl border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-red-600 focus:ring-red-600 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:focus:border-red-400 dark:focus:ring-red-400';
        $researcherProfile = $user->researcherProfile;
        $orcid = $researcherProfile?->orcid;
        $orcidUrl = is_string($orcid) && preg_match('~^(?:https://orcid\.org/)?(\d{4}-\d{4}-\d{4}-\d{3}[\dX])$~i', $orcid, $orcidMatches) ? 'https://orcid.org/'.$orcidMatches[1] : null;
        $scholarUrl = $researcherProfile?->scholar_url;
        $scholarUrl = is_string($scholarUrl) && preg_match('~^https://scholar\.google\.com/citations\?[^#]*\buser=[A-Za-z0-9_-]+(?:&[^#]*)?$~', $scholarUrl) ? $scholarUrl : null;
        $openalexId = $researcherProfile?->openalex_id;
        $openalexUrl = is_string($openalexId) && preg_match('~^(?:https://openalex\.org/)?(A\d+)$~', $openalexId, $openalexMatches) ? 'https://openalex.org/'.$openalexMatches[1] : null;
    @endphp

    <div class="mx-auto grid max-w-7xl items-start gap-6 xl:grid-cols-[20rem_minmax(0,1fr)]" data-account-profile>
        <aside class="grid min-w-0 gap-5">
            <section aria-labelledby="profile-name" class="min-w-0 xl:pt-2">
                <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center xl:flex-col xl:items-start">
                    <x-user-avatar :user="$user" class="h-20 w-20 rounded-xl bg-slate-200 text-2xl !text-slate-700 ring-1 ring-slate-200 xl:h-24 xl:w-24 dark:bg-slate-800 dark:!text-slate-200 dark:ring-slate-700" />
                    <div class="min-w-0 max-w-full [overflow-wrap:anywhere]">
                        <h2 id="profile-name" class="break-words text-2xl font-bold tracking-tight text-slate-950 dark:text-white">{{ $user->name }}</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $user->email }}</p>
                    </div>
                </div>

                <details class="group mt-2">
                    <summary class="flex min-h-11 w-fit cursor-pointer list-none items-center gap-1.5 rounded-md text-sm font-medium text-slate-700 transition-colors hover:text-slate-950 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-600 dark:text-slate-300 dark:hover:text-white dark:focus-visible:outline-slate-300 [&::-webkit-details-marker]:hidden">
                        Account details
                        <svg class="h-4 w-4 transition-transform group-open:rotate-180 motion-reduce:transition-none" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path d="m5 7.5 5 5 5-5" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </summary>
                    <div class="grid gap-4 border-t border-slate-200 pt-4 text-xs text-slate-600 dark:border-slate-700 dark:text-slate-300">
                        <div>
                            <p>{{ $user->google_id ? 'Google account connected' : 'Google account not connected' }}</p>
                            <p>Member since {{ $user->created_at->format('F Y') }}</p>
                        </div>
                        <div>
                            <h3 class="mb-1 font-semibold text-slate-900 dark:text-slate-100">Roles</h3>
                            <ul aria-label="Roles" class="[overflow-wrap:anywhere]">
                                @forelse ($user->getRoleNames() as $role)
                                    <li class="inline">{{ $workspaceDefinitions[$role]['label'] ?? Str::headline($role) }}{{ $loop->last ? '' : ',' }}</li>
                                @empty
                                    <li>Contact the Research Office for access.</li>
                                @endforelse
                            </ul>
                        </div>
                        @if ($workspaces)
                            <div class="border-t border-slate-200 pt-4 dark:border-slate-700">
                                <h3 class="mb-3 font-semibold text-slate-900 dark:text-slate-100">Workspace access</h3>
                                <dl class="grid gap-4">
                                    @foreach ($workspaces as $key => $workspace)
                                        <div>
                                            <dt class="flex flex-wrap items-baseline justify-between gap-x-2 font-medium text-slate-900 dark:text-slate-100">
                                                {{ $workspace['label'] }}
                                                @if ($key === $activeWorkspace)
                                                    <span class="font-normal text-slate-500 dark:text-slate-400">Current</span>
                                                @endif
                                            </dt>
                                            <dd class="mt-1">{{ $workspace['description'] }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        @endif
                    </div>
                </details>
            </section>

            @if ($orcidUrl || $scholarUrl || $openalexUrl || filled($researcherProfile?->display_name))
                <section class="rounded-2xl border border-gray-200 bg-white p-6 dark:border-slate-800 dark:bg-slate-900">
                    <h2 class="text-base font-bold text-gray-900 dark:text-white">Research profiles</h2>
                    @if (filled($researcherProfile->display_name))
                        <p class="mt-2 break-words text-sm text-gray-700 dark:text-slate-200">{{ $researcherProfile->display_name }}</p>
                    @endif
                    <div class="mt-3 flex flex-col items-start gap-2 text-sm">
                        @if ($orcidUrl)<a href="{{ $orcidUrl }}" target="_blank" rel="noopener noreferrer" class="break-all secondary-action">ORCID {{ $orcidMatches[1] }}<span class="sr-only"> (opens in a new tab)</span></a>@endif
                        @if ($scholarUrl)<a href="{{ $scholarUrl }}" target="_blank" rel="noopener noreferrer" class="secondary-action">Google Scholar<span class="sr-only"> (opens in a new tab)</span></a>@endif
                        @if ($openalexUrl)<a href="{{ $openalexUrl }}" target="_blank" rel="noopener noreferrer" class="secondary-action">OpenAlex author<span class="sr-only"> (opens in a new tab)</span></a>@endif
                    </div>
                </section>
            @endif
        </aside>

        <div class="min-w-0">
            <form method="POST" action="{{ route('profile.details.update') }}" class="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900" data-profile-details>
                @csrf
                @method('PATCH')

                <div class="border-b border-gray-100 p-5 sm:p-6 dark:border-slate-800">
                    <h2 class="text-lg font-bold tracking-tight text-gray-900 dark:text-white">Proposal defaults</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-slate-300">New proposals and CVs use these details. Saved documents stay unchanged.</p>
                </div>

                <div class="space-y-6 p-5 sm:p-6">
                    @if ($errors->any())
                        <div role="alert" class="rounded-xl border border-red-600 bg-gray-50 p-4 text-sm text-red-800 dark:border-red-500 dark:bg-slate-800 dark:text-red-200">
                            <p class="font-semibold">Please correct the following:</p>
                            <ul class="mt-2 list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                        </div>
                    @endif

                    <div class="grid gap-5 md:grid-cols-2">
                        <div @if ($collegeLocked) data-college-locked @endif>
                            @if ($collegeLocked)
                                <input type="hidden" name="college" value="{{ $user->college }}">
                                <x-input-label for="college-locked" value="College" />
                                <select id="college-locked" disabled class="mt-1.5 block min-h-11 w-full scroll-mt-36 cursor-not-allowed truncate rounded-xl border-amber-200 bg-amber-50 text-sm text-amber-900 shadow-sm disabled:opacity-100 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200" aria-describedby="college-help">
                                    <option selected>{{ $collegeCode ? $collegeCode.' · '.$user->college : ($user->college ?: 'No college set') }}</option>
                                </select>
                                <p id="college-help" class="mt-2 text-xs leading-5 text-amber-700 dark:text-amber-300">Ask the Research Head to remove your coordinator assignment before changing colleges.</p>
                            @else
                                <x-input-label for="college">College <span aria-hidden="true" class="text-xs font-normal text-gray-500 dark:text-slate-400">(required)</span></x-input-label>
                                <select id="college" name="college" required x-init="if (window.location.hash === '#college') $nextTick(() => $el.focus())" @hashchange.window="if (window.location.hash === '#college') $el.focus()" class="{{ $inputClass }} scroll-mt-36 truncate" @if ($errors->has('college')) aria-invalid="true" aria-describedby="college-error" @endif>
                                    <option value="" disabled @selected(! $selectedCollege)>Set your college</option>
                                    @foreach (\App\Models\User::COLLEGES as $code => $college)
                                        <option value="{{ $college }}" @selected($selectedCollege === $college)>{{ $code }} · {{ $college }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <x-input-error id="college-error" :messages="$errors->get('college')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="department" value="Department" />
                            <input id="department" name="department" type="text" maxlength="255" value="{{ old('department', $user->department) }}" class="{{ $inputClass }}" @if ($errors->has('department')) aria-invalid="true" aria-describedby="department-error" @endif>
                            <x-input-error id="department-error" :messages="$errors->get('department')" class="mt-2" />
                        </div>
                        <div>
                            <x-input-label for="professional_title" value="Professional title" />
                            <input id="professional_title" name="professional_title" type="text" list="profile-professional-titles" maxlength="50" placeholder="Dr. or Asst Prof." value="{{ old('professional_title', $user->professional_title) }}" class="{{ $inputClass }}" @if ($errors->has('professional_title')) aria-invalid="true" aria-describedby="professional-title-error" @endif>
                            <datalist id="profile-professional-titles">@foreach (config('detailed_proposal.professional_titles') as $title)<option value="{{ $title }}"></option>@endforeach</datalist>
                            <x-input-error id="professional-title-error" :messages="$errors->get('professional_title')" class="mt-2" />
                        </div>
                        <div data-profile-contact-number>
                            <x-input-label for="contact_number">Contact number <span class="text-xs font-normal text-gray-500 dark:text-slate-400">(11 digits)</span></x-input-label>
                            <input id="contact_number" name="contact_number" type="tel" inputmode="numeric" pattern="[0-9]{11}" maxlength="11" value="{{ old('contact_number', $user->contact_number) }}" placeholder="09171234567" autocomplete="tel" class="{{ $inputClass }}" @if ($errors->has('contact_number')) aria-invalid="true" aria-describedby="contact-number-error" @endif>
                            <x-input-error id="contact-number-error" :messages="$errors->get('contact_number')" class="mt-2" />
                        </div>
                    </div>

                    <section class="space-y-5 border-t border-gray-100 pt-6 dark:border-slate-800" aria-labelledby="cv-defaults-heading">
                        <h2 id="cv-defaults-heading" class="text-base font-bold tracking-tight text-gray-900 dark:text-white">Curriculum vitae</h2>
                        <div>
                            <x-input-label for="cv_agency" value="Agency or institution" />
                            <input id="cv_agency" name="cv_defaults[agency]" type="text" maxlength="255" value="{{ $cvDefaults['agency'] ?? '' }}" class="{{ $inputClass }}" @if ($errors->has('cv_defaults.agency')) aria-invalid="true" aria-describedby="cv-agency-error" @endif>
                            <x-input-error id="cv-agency-error" :messages="$errors->get('cv_defaults.agency')" class="mt-2" />
                        </div>

                        @foreach (['academic_background', 'specializations'] as $sectionKey)
                            @php
                                $section = config('curriculum_vitae.sections.'.$sectionKey);
                                $emptyRow = array_fill_keys(array_column($section['fields'], 'key'), '');
                                $sectionRows = $cvDefaults[$sectionKey] ?? [];
                                $sectionRows = is_array($sectionRows) ? array_values($sectionRows) : [];
                                $sectionRows = array_map(static fn (mixed $row): array => array_replace($emptyRow, is_array($row) ? $row : []), $sectionRows);
                                $sectionHasErrors = $errors->has('cv_defaults.'.$sectionKey) || $errors->has('cv_defaults.'.$sectionKey.'.*');
                            @endphp
                            <details @if (count($sectionRows) || $sectionHasErrors) open @endif class="rounded-xl border border-gray-200 dark:border-slate-700" data-profile-cv-section="{{ $sectionKey }}" x-data="{
                                rows: @js($sectionRows).map((row, index) => ({ ...row, _key: index + 1, _errorIndex: index })),
                                nextId: {{ count($sectionRows) }},
                                errors: @js($errors->getMessages()),
                            }">
                                <summary class="disclosure-summary cursor-pointer select-none rounded-xl px-4 py-3 text-sm font-semibold text-gray-900 transition hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-inset focus:ring-red-500 dark:text-slate-100 dark:hover:bg-slate-800">{{ $section['label'] }} <span class="font-normal text-gray-500 dark:text-slate-400" x-show="rows.length" x-text="`(${rows.length})`"></span></summary>
                                <div class="space-y-4 border-t border-gray-100 p-4 dark:border-slate-800">
                                    <input type="hidden" name="cv_defaults[{{ $sectionKey }}]" value="">
                                    <x-input-error :messages="$errors->get('cv_defaults.'.$sectionKey)" />
                                    <div x-ref="entries" class="space-y-4">
                                        <template x-for="(row, rowIndex) in rows" :key="row._key">
                                            <fieldset class="min-w-0 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-slate-700 dark:bg-slate-950/50">
                                                <legend class="px-1 text-xs font-semibold text-gray-700 dark:text-slate-300" x-text="`Entry ${rowIndex + 1}`"></legend>
                                                <div class="grid gap-4 md:grid-cols-2">
                                                    @foreach ($section['fields'] as $field)
                                                        @php($errorExpression = "errors['cv_defaults.{$sectionKey}.' + row._errorIndex + '.{$field['key']}']?.[0] || ''")
                                                        <div class="{{ ($field['wide'] ?? false) ? 'md:col-span-2' : '' }}">
                                                            <label :for="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}`" class="block text-sm font-medium text-gray-700 dark:text-slate-300">{{ $field['label'] }}</label>
                                                            @if ($field['type'] === 'select' || $field['type'] === 'yes_no')
                                                                <select :id="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}`" :name="`cv_defaults[{{ $sectionKey }}][${rowIndex}][{{ $field['key'] }}]`" x-model="row.{{ $field['key'] }}" @if ($field['key'] === 'status') @change="if (row.status === 'Ongoing') row.year_end = ''" @endif class="{{ $inputClass }}" :aria-invalid="Boolean({{ $errorExpression }})" :aria-describedby="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}-error`">
                                                                    <option value="">Leave blank</option>
                                                                    @if ($field['type'] === 'yes_no')<option value="yes">Yes</option><option value="no">No</option>@else @foreach ($field['options'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach @endif
                                                                </select>
                                                            @elseif ($field['type'] === 'text' && ($field['wide'] ?? false))
                                                                <textarea :id="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}`" :name="`cv_defaults[{{ $sectionKey }}][${rowIndex}][{{ $field['key'] }}]`" x-model="row.{{ $field['key'] }}" rows="2" maxlength="500" class="{{ $inputClass }}" :aria-invalid="Boolean({{ $errorExpression }})" :aria-describedby="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}-error`"></textarea>
                                                            @else
                                                                <input :id="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}`" :name="`cv_defaults[{{ $sectionKey }}][${rowIndex}][{{ $field['key'] }}]`" type="{{ $field['type'] === 'year' ? 'number' : 'text' }}" @if ($field['type'] === 'year') min="1900" max="2100" step="1" @else maxlength="500" @endif x-model="row.{{ $field['key'] }}" @if ($field['key'] === 'year_end') :disabled="row.status === 'Ongoing'" @endif class="{{ $inputClass }} disabled:cursor-not-allowed disabled:bg-gray-100 dark:disabled:bg-slate-800" :aria-invalid="Boolean({{ $errorExpression }})" :aria-describedby="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}-error`">
                                                            @endif
                                                            <p :id="`profile-{{ $sectionKey }}-${row._key}-{{ $field['key'] }}-error`" x-show="{{ $errorExpression }}" x-text="{{ $errorExpression }}" class="mt-2 text-sm text-red-600 dark:text-red-400"></p>
                                                        </div>
                                                    @endforeach
                                                </div>
                                                <div class="mt-4 flex justify-end">
                                                    <button type="button" @click="const addButton = $refs.add; rows.splice(rowIndex, 1); $nextTick(() => addButton.focus())" :aria-label="`Remove {{ strtolower($section['label']) }} entry ${rowIndex + 1}`" class="min-h-11 rounded-lg px-3 py-2 text-sm font-semibold text-red-700 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-red-500 dark:text-red-300 dark:hover:bg-slate-700">Remove entry</button>
                                                </div>
                                            </fieldset>
                                        </template>
                                    </div>
                                    <button x-ref="add" type="button" @click="rows.push({ ...@js($emptyRow), _key: ++nextId, _errorIndex: null }); $nextTick(() => $refs.entries.lastElementChild.querySelector('input, select, textarea')?.focus())" :disabled="rows.length >= {{ config('curriculum_vitae.max_rows_per_section') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold text-red-700 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-red-500 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-600 dark:text-red-300 dark:hover:bg-slate-700">{{ $sectionKey === 'academic_background' ? 'Add academic background' : 'Add specialization' }}</button>
                                </div>
                            </details>
                        @endforeach
                    </section>
                </div>

                <div class="flex flex-col gap-3 border-t border-gray-100 px-5 py-4 sm:flex-row-reverse sm:items-center sm:px-6 dark:border-slate-800">
                    <button type="submit" disabled x-init="$el.disabled = false" class="inline-flex min-h-11 shrink-0 items-center justify-center rounded-xl bg-red-700 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-red-800 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-offset-slate-950">Save changes</button>
                    <noscript><p class="text-sm text-amber-700 dark:text-amber-300">Enable JavaScript to save changes.</p></noscript>
                    @if (in_array(session('status'), ['profile-details-updated', 'college-updated', 'contact-number-updated'], true))
                        <p role="status" class="text-sm font-semibold text-green-700 dark:text-green-400">Profile saved.</p>
                    @endif
                </div>
            </form>
        </div>
    </div>
</x-app-layout>
