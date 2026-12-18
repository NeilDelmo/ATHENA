@props(['filters', 'archived', 'filtered'])

<form method="GET" action="{{ route('faculty.proposal-drafts.index') }}" role="search" aria-label="Filter drafts" x-data="{ expanded: false }"
    class="draft-toolbar border-b border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-950">
    @if ($archived)
        <input type="hidden" name="view" value="archived">
    @endif
    <div class="relative min-w-0">
        <label for="draft-search" class="sr-only">Search by title or project leader</label>
        <input id="draft-search" name="q" type="search" maxlength="255" value="{{ $filters['q'] }}" placeholder="Search title or leader"
            class="draft-field w-full pl-11 placeholder:text-slate-500 dark:placeholder:text-slate-400">
        <span aria-hidden="true" class="draft-search-short pointer-events-none absolute left-11 top-1/2 -translate-y-1/2 text-slate-500 dark:text-slate-400">Search</span>
        <button type="submit" aria-label="Search drafts" class="draft-tool absolute inset-y-0 left-0">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <circle cx="10.5" cy="10.5" r="7.5" /><path stroke-linecap="round" d="m16 16 5 5" />
            </svg>
        </button>
    </div>
    <button type="button" x-cloak @click="expanded = ! expanded" :aria-expanded="expanded.toString()" aria-controls="draft-filters"
        class="draft-toggle draft-tool" aria-label="Filter and sort drafts">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
            <path d="M3 7h3m6 0h9M3 17h9m6 0h3"/><circle cx="9" cy="7" r="3"/><circle cx="15" cy="17" r="3"/>
        </svg>
        <span>Filters</span>
    </button>
    <div id="draft-filters" :class="{ 'is-collapsed': ! expanded }">
        <input type="hidden" name="scope" value="{{ $filters['scope'] }}">
        <div class="relative min-w-0">
            <label for="draft-sort" class="sr-only">Sort drafts by</label>
            <x-report-library-icon name="sort-desc" class="pointer-events-none absolute left-3 top-1/2 !h-4 !w-4 -translate-y-1/2 text-slate-500 dark:text-slate-400" />
            <select id="draft-sort" name="sort" class="draft-field w-full pl-9">
                <option value="modified" @selected($filters['sort'] === 'modified')>Last modified</option>
                <option value="title" @selected($filters['sort'] === 'title')>Title (A–Z)</option>
                <option value="completion" @selected($filters['sort'] === 'completion')>Most complete</option>
            </select>
        </div>
        <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 font-medium text-slate-700 dark:text-slate-200">
            <input type="checkbox" name="ready" value="1" @checked($filters['ready']) class="rounded border-slate-400 text-brand focus:ring-brand dark:border-slate-500 dark:bg-slate-800 dark:checked:bg-red-600">
            Ready for submission
        </label>
        <button type="submit" class="draft-apply">Apply</button>
    </div>
    @if ($filtered)
        <div class="col-span-full flex flex-wrap items-center gap-x-3 gap-y-1 text-slate-600 dark:text-slate-300">
            @if ($filters['q'] !== '')
                <span class="min-w-0 [overflow-wrap:anywhere]">Results for “{{ $filters['q'] }}”</span>
            @endif
            @if ($filters['ready'])
                <span>Ready for submission</span>
            @endif
            @if ($filters['sort'] !== 'modified')
                <span>Sorted by {{ $filters['sort'] === 'title' ? 'title' : 'completion' }}</span>
            @endif
            <a wire:navigate class="inline-flex items-center gap-1 font-semibold text-brand hover:underline dark:text-rose-300" href="{{ route('faculty.proposal-drafts.index', $archived ? ['view' => 'archived'] : []) }}">
                <svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" class="h-4 w-4" aria-hidden="true"><path d="m4 4 8 8m0-8-8 8"/></svg>
                Clear filters
            </a>
        </div>
    @endif
</form>
