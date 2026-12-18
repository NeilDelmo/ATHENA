@php
    $showTable = ! $compact && ! $editingTargets && $hasTarget && $rows !== [] && ($canManage || $collegeCode);
    $collegeColumns = [];
    if ($canManage && ! $compact && ! $editingTargets) {
        $configuredGoals = collect($rows)->whereNotNull('total')->count();
        $collegeColumns = collect($rows)
            ->flatMap(fn (array $row): array => array_keys(array_filter($row['allocations'], fn ($value): bool => $value !== null)))
            ->unique()->sort()->values()->all();
    }
@endphp

<section id="research-targets" class="min-w-0 scroll-mt-40 {{ $showTable ? 'space-y-3' : 'dashboard-panel' }} {{ $compact ? '' : 'research-target-board' }}" aria-labelledby="research-targets-heading" data-research-target-board @if ($compact) data-dashboard-target-summary @endif>
    <div data-target-header class="bg-white dark:bg-slate-900 {{ $showTable ? 'rounded-xl border border-slate-200 dark:border-slate-700' : '' }}">
        <div class="{{ $compact ? 'dashboard-panel-heading' : 'flex flex-wrap items-center justify-between gap-3 p-4' }}">
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-brand text-white" aria-hidden="true">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><circle cx="12" cy="12" r="9" /><circle cx="12" cy="12" r="5" /><circle cx="12" cy="12" r="1" /></svg>
                </span>
                <div class="min-w-0">
                    <h2 id="research-targets-heading" class="text-lg font-bold leading-6 text-slate-950 dark:text-white">Research targets</h2>
                    @if (! $compact && ! $canManage)
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ $collegeName ?: 'Targets allocated to your college.' }}</p>
                    @endif
                    @if ($showTable && $period)
                        <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">
                            <time datetime="{{ $period['starts_on'] }}">{{ \Illuminate\Support\Carbon::parse($period['starts_on'])->format('M j, Y') }}</time>
                            – <time datetime="{{ $period['ends_on'] }}">{{ \Illuminate\Support\Carbon::parse($period['ends_on'])->format('M j, Y') }}</time>
                        </p>
                    @endif
                </div>
            </div>
            <div class="flex min-w-0 flex-wrap items-center gap-2 {{ $compact ? '' : 'target-year-controls' }}">
                <x-input-label for="research-target-year" :value="$compact ? 'Target year' : 'Year / academic year'" class="sr-only" />
                <select id="research-target-year" wire:model.live="year" @disabled($editingTargets) class="workspace-input h-[46px] min-w-0 max-w-full cursor-pointer text-sm font-semibold tabular-nums disabled:cursor-default disabled:opacity-60">
                    @if (! $years->contains($year))
                        <option value="{{ $year }}">{{ $year }}</option>
                    @endif
                    @foreach ($years as $availableYear)
                        <option value="{{ $availableYear }}">{{ $availableYear }}</option>
                    @endforeach
                </select>
                @if ($canManage && $compact)
                    <a wire:navigate href="{{ route('research_head.targets.index') }}" aria-label="Manage research targets" title="Manage research targets" class="workspace-icon bg-slate-100 text-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand dark:bg-slate-800 dark:text-rose-300">
                        <x-report-library-icon name="rename" class="!h-5 !w-5" />
                    </a>
                @elseif ($canManage && ! $editingTargets)
                    <div role="group" aria-label="Target actions" class="flex shrink-0 items-center gap-2">
                        <button type="button" wire:click="editTargets" wire:loading.attr="disabled" title="{{ $hasTarget ? 'Edit targets' : 'Set targets' }}" class="inline-flex h-11 w-11 items-center justify-center rounded-lg bg-brand text-white transition-colors enabled:!bg-brand enabled:hover:!bg-[#590013] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:!outline-brand dark:focus-visible:!outline-white">
                            <x-report-library-icon name="rename" class="!h-5 !w-5" />
                            <span class="sr-only">{{ $hasTarget ? 'Edit targets' : 'Set targets' }}</span>
                        </button>
                        <button type="button" wire:click="editTargets(true)" wire:loading.attr="disabled" title="Add year" class="workspace-icon border border-slate-300 !text-brand hover:border-brand focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand dark:border-slate-600 dark:!text-white dark:hover:border-slate-400 dark:focus-visible:outline-white">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 5v14M5 12h14" stroke-linecap="round" /></svg>
                            <span class="sr-only">Add year</span>
                        </button>
                    </div>
                @endif
            </div>
        </div>
        @if ($canManage && ! $compact && ! $editingTargets)
            <dl data-target-plan-overview class="mx-4 grid grid-cols-3 divide-x divide-slate-200 border-t border-slate-200 py-3 dark:divide-slate-700 dark:border-slate-700">
                @foreach (['indicators' => ['Indicators', count($indicators)], 'configured' => ['Goals set', $configuredGoals], 'colleges' => ['Colleges', count($collegeColumns)]] as $stat => [$label, $value])
                    <div data-target-plan-stat="{{ $stat }}" class="flex min-w-0 items-center">
                        <dt class="text-slate-600 dark:text-slate-300">{{ $label }}@if ($stat === 'colleges')<span class="sr-only"> with allocations</span>@endif</dt>
                        <dd class="text-xl font-bold leading-6 tabular-nums text-brand dark:text-white">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        @endif
        @if (session('research_targets_saved'))
            <p role="status" class="px-4 pb-3 text-sm font-semibold text-emerald-700 dark:text-emerald-300">{{ session('research_targets_saved') }}</p>
        @endif
    </div>

    @if ($compact && $canManage && $hasTarget)
        <dl class="grid gap-px border-t border-slate-100 bg-slate-100 sm:grid-cols-2 xl:grid-cols-3 dark:border-slate-800 dark:bg-slate-800">
            @foreach ($rows as $key => $row)
                <div wire:key="target-summary-{{ $year }}-{{ $key }}" data-target-indicator="{{ $key }}" class="flex min-w-0 items-center justify-between gap-4 bg-white px-5 py-4 dark:bg-slate-900">
                    <dt class="text-sm leading-5 text-slate-600 dark:text-slate-400">{{ $row['label'] }}</dt>
                    <dd class="shrink-0 font-bold tabular-nums {{ $row['total'] !== null ? 'text-xl text-brand dark:text-rose-300' : 'text-sm text-slate-400 dark:text-slate-500' }}">{{ $row['total'] !== null ? ($row['unit'] === 'percent' ? $row['total'].'%' : number_format($row['total'])) : 'Not set' }}</dd>
                </div>
            @endforeach
        </dl>
    @elseif ($canManage && $editingTargets)
        <form wire:submit="saveTargets" class="flex flex-col gap-4 p-4">
            @if ($errors->any())
                <x-input-error :messages="$errors->all()" role="alert" />
            @endif
            <h3 class="text-sm font-bold text-slate-950 dark:text-white">Plan details</h3>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <x-input-label for="research-target-academic-year" value="Year / academic year" />
                    <x-text-input id="research-target-academic-year" type="text" wire:model="targetForm.academic_year" placeholder="e.g. 2026-2027" required class="mt-1 block min-h-11 w-full" />
                    <x-input-error :messages="$errors->get('targetForm.academic_year')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="research-target-starts-on" value="Year starts" />
                    <x-text-input id="research-target-starts-on" type="date" wire:model="targetForm.starts_on" required class="mt-1 block min-h-11 w-full" />
                    <x-input-error :messages="$errors->get('targetForm.starts_on')" class="mt-2" />
                </div>
                <div>
                    <x-input-label for="research-target-ends-on" value="Year ends" />
                    <x-text-input id="research-target-ends-on" type="date" wire:model="targetForm.ends_on" required class="mt-1 block min-h-11 w-full" />
                    <x-input-error :messages="$errors->get('targetForm.ends_on')" class="mt-2" />
                </div>
            </div>
            <p class="rounded-lg border border-slate-300 bg-gray-50 px-3 py-2 text-xs leading-5 text-slate-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-300">Choose a college for each indicator. All allocations are saved together. Leave unassigned targets blank; use 0 for an intentional zero. Count allocations cannot exceed the overall target; percentages apply separately to each college.</p>
            <div class="flex flex-col gap-2">
                @foreach ($indicators as $key => $indicator)
                    <details wire:key="target-editor-{{ $key }}" x-data="{ selectedCollege: @js(array_key_first($colleges)) }" class="target-editor-section group rounded-xl border border-slate-200 dark:border-slate-700" @if ($errors->has('targetForm.indicators.'.$key.'.*')) open @endif>
                        <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 rounded-xl px-3 py-2 text-sm font-semibold text-slate-950 transition-colors hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand dark:text-white dark:hover:bg-slate-800/60">
                            <span>{{ $indicator['label'] }}{{ $indicator['unit'] === 'percent' ? ' (%)' : '' }}</span>
                            <span class="flex shrink-0 items-center gap-3"><span class="hidden text-xs font-medium text-slate-500 sm:inline dark:text-slate-400">{{ $indicator['unit'] === 'percent' ? 'Percentage' : 'Count' }}</span><svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform group-open:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg></span>
                        </summary>
                        <div class="grid items-start gap-3 border-t border-slate-100 p-3 dark:border-slate-800 lg:grid-cols-4">
                            <div>
                                <x-input-label :for="'research-target-'.$key.'-total'">
                                    <span class="sr-only">{{ $indicator['label'] }} — </span>Overall target{{ $indicator['unit'] === 'percent' ? ' (%)' : '' }}
                                </x-input-label>
                                <x-text-input :id="'research-target-'.$key.'-total'" type="number" wire:model="targetForm.indicators.{{ $key }}.total" min="0" :max="$indicator['unit'] === 'percent' ? 100 : 1000000" :step="$indicator['unit'] === 'percent' ? '0.01' : '1'" :inputmode="$indicator['unit'] === 'percent' ? 'decimal' : 'numeric'" placeholder="Not set" class="mt-1 block min-h-11 w-full" />
                                <x-input-error :messages="$errors->get('targetForm.indicators.'.$key.'.total')" class="mt-2" />
                            </div>
                            <div class="min-w-0 lg:col-span-2">
                                <x-input-label :for="'research-target-'.$key.'-college'"><span class="sr-only">{{ $indicator['label'] }} — </span>College</x-input-label>
                                <select id="research-target-{{ $key }}-college" x-model="selectedCollege" class="mt-1 block min-h-11 w-full min-w-0 rounded-md border-gray-300 bg-white text-sm text-gray-900 shadow-sm focus:border-brand focus:ring-brand dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                                    @foreach ($colleges as $code => $name)
                                        <option value="{{ $code }}">{{ $code === 'LAB_SCHOOL' ? $name : $code.' — '.$name }}{{ $errors->has('targetForm.indicators.'.$key.'.allocations.'.$code) ? ' (check target)' : '' }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                @foreach ($colleges as $code => $name)
                                    <div wire:key="target-allocation-{{ $key }}-{{ $code }}" x-show="selectedCollege === @js($code)" x-cloak>
                                        <x-input-label :for="'research-target-'.$key.'-'.$code">
                                            <span class="sr-only">{{ $indicator['label'] }} — {{ $name }} — </span>College target{{ $indicator['unit'] === 'percent' ? ' (%)' : '' }}
                                        </x-input-label>
                                        <x-text-input :id="'research-target-'.$key.'-'.$code" type="number" wire:model="targetForm.indicators.{{ $key }}.allocations.{{ $code }}" x-bind:disabled="selectedCollege !== '{{ $code }}'" min="0" :max="$indicator['unit'] === 'percent' ? 100 : 1000000" :step="$indicator['unit'] === 'percent' ? '0.01' : '1'" :inputmode="$indicator['unit'] === 'percent' ? 'decimal' : 'numeric'" placeholder="Not assigned" class="mt-1 block min-h-11 w-full" />
                                        <x-input-error :messages="$errors->get('targetForm.indicators.'.$key.'.allocations.'.$code)" class="mt-2" />
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </details>
                @endforeach
            </div>
            <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-3 dark:border-slate-800">
                <button type="submit" wire:loading.attr="disabled" class="dashboard-action disabled:opacity-60">Save targets</button>
                <x-secondary-button wire:click="cancelEditing" wire:loading.attr="disabled" class="min-h-11 !rounded-lg !text-sm !normal-case !tracking-normal">Cancel</x-secondary-button>
                <span wire:loading wire:target="saveTargets" role="status" class="text-sm text-slate-600 dark:text-slate-400">Saving targets…</span>
            </div>
        </form>
    @elseif (! $canManage && ! $collegeCode)
        <p class="px-5 py-8 text-sm text-slate-600 dark:text-slate-400">Your account needs an assigned college before its research targets can be shown.</p>
    @elseif (! $hasTarget || $rows === [])
        @if ($compact)
            <p class="px-5 py-8 text-sm text-slate-600 dark:text-slate-400">{{ $canManage ? 'No research targets have been set for '.$year.'.' : 'No research targets have been allocated to your college for '.$year.'.' }}</p>
        @else
        <div class="flex flex-col items-center gap-2 px-4 py-6 text-center">
            <h3 class="text-base font-bold text-slate-950 dark:text-white">{{ $canManage ? 'A new year of research starts here' : 'Your college targets will appear here' }}</h3>
            <p class="max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">{{ $canManage ? 'No research targets have been set for '.$year.'.' : 'No research targets have been allocated to your college for '.$year.'.' }}</p>
            @if ($canManage && ! $compact)
                <button type="button" wire:click="editTargets" wire:loading.attr="disabled" class="dashboard-action mt-2 disabled:opacity-60">Start planning</button>
            @endif
        </div>
        @endif
    @else
        <div data-target-allocations role="region" aria-label="Research targets for {{ $year }}" tabindex="0" class="overflow-hidden rounded-xl border border-slate-200 bg-white focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand dark:border-slate-700 dark:bg-slate-900">
            <table class="research-target-table w-full text-left text-sm" @if ($canManage) data-target-manager-table @endif>
                <caption class="sr-only">Research targets for {{ $year }}{{ ! $canManage && $collegeName ? ' — '.$collegeName : '' }}</caption>
                <thead class="bg-brand text-sm text-white">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-semibold">Indicator</th>
                        @if ($canManage)
                            <th scope="col" class="target-campus px-2 py-3 text-center font-semibold">Campus target</th>
                            @foreach ($collegeColumns as $code)
                                <th scope="col" data-target-college="{{ $code }}" title="{{ $colleges[$code] }}" class="px-2 py-3 text-center font-semibold">
                                    {{ $code === 'LAB_SCHOOL' ? 'Lab School' : $code }}
                                </th>
                            @endforeach
                        @else
                            <th scope="col" class="px-4 py-3 text-right font-semibold">Your college target</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach ($rows as $key => $row)
                        <tr wire:key="target-row-{{ $year }}-{{ $key }}" data-target-indicator="{{ $key }}" class="transition-colors hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                            <th scope="row" class="target-indicator-label px-4 py-3 font-medium leading-5 text-slate-950 dark:text-white">{{ $row['label'] }}<span class="sr-only"> — {{ $row['unit'] === 'percent' ? 'Percentage target' : 'Count target' }}</span></th>
                            @if ($canManage)
                                <td class="target-campus px-2 py-3 text-center tabular-nums">
                                    <span class="target-mobile-label">Campus target</span>
                                    <span data-target-overall class="{{ $row['total'] !== null ? 'font-bold text-brand dark:text-white' : 'text-slate-500 dark:text-slate-400' }}">{{ $row['total'] !== null ? ($row['unit'] === 'percent' ? $row['total'].'%' : number_format($row['total'])) : 'Not set' }}</span>
                                </td>
                                @foreach ($collegeColumns as $code)
                                    @php($allocation = $row['allocations'][$code] ?? null)
                                    <td data-target-college="{{ $code }}" @if ($allocation === null) data-unassigned @endif class="px-2 py-3 text-center font-medium tabular-nums text-slate-700 dark:text-slate-200">
                                        @if ($allocation !== null)
                                            <span class="target-allocation" title="{{ $colleges[$code] }}">
                                                <span class="target-mobile-label">{{ $code === 'LAB_SCHOOL' ? 'Lab School' : $code }}</span>
                                                <span data-allocation-value>{{ $row['unit'] === 'percent' ? $allocation.'%' : number_format($allocation) }}</span>
                                            </span>
                                        @else
                                            <span class="text-slate-400 dark:text-slate-500" aria-hidden="true">—</span><span class="sr-only">Not assigned</span>
                                        @endif
                                    </td>
                                @endforeach
                            @else
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ $row['value'] !== null ? ($row['unit'] === 'percent' ? $row['value'].'%' : number_format($row['value'])) : 'Not assigned' }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="border-t border-slate-200 bg-slate-50 px-4 py-3 text-xs leading-5 text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                {{ $canManage ? 'A dash means no allocation. A zero is an explicit target. Percentage targets apply separately to each college.' : 'Not assigned means no allocation. Zero is a target.' }}
            </p>
        </div>    @endif
</section>
