<x-app-layout>
    <x-slot name="header">
        <x-page-header title="Draft proposals" data-draft-page-header>
            <x-slot:actions>
                <a wire:navigate href="{{ route('faculty.proposal-drafts.create') }}" class="dashboard-action text-base">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
                    New Proposal
                </a>
            </x-slot:actions>
        </x-page-header>
    </x-slot>
    <div class="space-y-5">
        @if (session('success'))
            <x-proposal-alert :data-alert-title="session('deleted_proposal_draft_id') ? 'Draft moved to Trash' : null" :data-alert-button="session('deleted_proposal_draft_id') ? 'OK' : 'Close'">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span>{{ session('success') }}</span>
                    @if (session('deleted_proposal_draft_id'))
                        <form data-proposal-alert-undo method="POST" action="{{ route('faculty.proposal-drafts.restore', session('deleted_proposal_draft_id')) }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-stone-300 px-4 font-semibold text-brand"><svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m7 4-4 4 4 4M3 8h10a7 7 0 1 1 0 14" /></svg>Undo</button>
                        </form>
                    @endif
                </div>
            </x-proposal-alert>
        @endif
        @if ($errors->any())
            <x-proposal-alert type="error">
                <p class="font-bold">The requested draft action could not be completed.</p>
                <ul class="mt-1 list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </x-proposal-alert>
        @endif
        @if (session('draft_list_status'))
            <p role="status" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 font-semibold text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ session('draft_list_status') }}</p>
        @endif
        @php
            $filtered = $filters['q'] !== '' || $filters['scope'] !== 'all' || $filters['ready'] || $filters['sort'] !== 'modified';
            $scopes = ['all' => 'All drafts', 'mine' => 'My drafts', 'shared' => 'Shared with me'];
            $shortScopes = ['all' => 'All', 'mine' => 'Mine', 'shared' => 'Shared'];
            $draftCount = $proposalDrafts->total().' '.str('draft')->plural($proposalDrafts->total());
            $listQuery = request()->only(['q', 'scope', 'sort', 'ready', 'view']);
        @endphp
        <section data-faculty-drafts class="draft-list rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" aria-labelledby="draft-projects-heading">
            <h2 id="draft-projects-heading" class="sr-only">{{ $archived ? 'Archived drafts' : 'Draft projects' }}</h2>
            <div class="draft-list-header flex items-center justify-between gap-2 border-b border-slate-200 dark:border-slate-700">
                <nav aria-label="Draft ownership" class="draft-list-scopes">
                    @foreach ($scopes as $key => $label)
                        <a wire:navigate href="{{ route('faculty.proposal-drafts.index', [...$listQuery, 'scope' => $key]) }}"
                            @if ($filters['scope'] === $key) aria-current="page" @endif
                            class="draft-scope-link">
                            <span class="draft-scope-full">{{ $label }}</span>
                            <span class="draft-scope-short">{{ $shortScopes[$key] }}</span>
                            @if ($filters['scope'] === $key)
                                <span class="draft-scope-total" aria-label="{{ $draftCount }}">({{ $proposalDrafts->total() }})</span>
                            @endif
                        </a>
                    @endforeach
                </nav>
                <span class="draft-list-count text-sm font-semibold text-slate-800 dark:text-slate-100">{{ $draftCount }}</span>
                <div class="flex shrink-0 items-center gap-1">
                    <a wire:navigate href="{{ route('faculty.proposal-drafts.index', $archived ? [] : ['view' => 'archived']) }}"
                        aria-label="{{ $archived ? 'Active drafts' : 'Archive' }}" title="{{ $archived ? 'Active drafts' : 'Archive' }}" class="draft-tool">
                        <x-report-library-icon :name="$archived ? 'back' : 'archive'" class="!h-[1.125rem] !w-[1.125rem]" />
                        <span>{{ $archived ? 'Active drafts' : 'Archive' }}</span>
                    </a>
                    <a wire:navigate href="{{ route('faculty.proposal-drafts.trash') }}" data-proposal-trash-entry
                        aria-label="Proposal Trash" title="Trash" class="draft-tool">
                        <x-report-library-icon name="remove" class="!h-[1.125rem] !w-[1.125rem]" />
                        <span>Trash</span>
                    </a>
                </div>
            </div>
            @if ($archived)
                <p class="border-b border-slate-200 px-4 py-3 text-sm text-slate-600 sm:px-6 dark:border-slate-700 dark:text-slate-300">
                    Archived drafts and their papers remain available to the project team.
                </p>
            @endif
            <x-proposal-draft-filters :filters="$filters" :archived="$archived" :filtered="$filtered" />
            @forelse ($proposalDrafts as $proposalDraft)
                @php
                    $draftTitle = $proposalDraft->project_title ?: 'Untitled proposal';
                    $pendingDeletion = $proposalDraft->pendingDeletionRequest;
                    $owned = $proposalDraft->isOwnedBy(auth()->user());
                    $pinned = $proposalDraft->is_pinned;
                @endphp
                <article data-proposal-draft="{{ $proposalDraft->id }}" @class(['draft-list-row', 'is-pinned' => $pinned])>
                    <div class="draft-project flex min-w-0 items-start gap-3">
                        <x-document-file-icon :number="$proposalDrafts->firstItem() + $loop->index" class="draft-number" />
                        <div class="grid min-w-0 gap-1.5">
                            <h3 class="text-[1.125rem] font-bold leading-snug tracking-tight text-slate-950 [overflow-wrap:anywhere] dark:text-slate-50">
                                <span class="sr-only">{{ $proposalDrafts->firstItem() + $loop->index }}. </span>
                                <a wire:navigate class="rounded-sm hover:text-brand hover:underline hover:underline-offset-4 dark:hover:text-red-300" href="{{ route('faculty.proposal-drafts.show', $proposalDraft) }}">{{ $draftTitle }}</a>
                            </h3>
                            <div class="draft-meta flex flex-wrap items-center gap-x-3 gap-y-1 text-slate-600 dark:text-slate-300">
                                <span class="inline-flex items-center gap-1.5 font-medium">
                                    <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true">
                                        @if ($owned)
                                            <circle cx="12" cy="7" r="4" /><path d="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2" />
                                        @else
                                            <circle cx="9" cy="8" r="3.5" /><path d="M2 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1M16 5a3.5 3.5 0 0 1 0 6.5M18 14a5 5 0 0 1 4 5v1" />
                                        @endif
                                    </svg>
                                    {{ $owned ? 'Project leader' : 'Project staff' }}
                                </span>
                                <span class="inline-flex items-center gap-1.5">
                                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" /></svg>
                                    <time datetime="{{ $proposalDraft->updated_at->toIso8601String() }}" title="{{ $proposalDraft->updated_at->format('M j, Y, g:i A') }}">Saved {{ $proposalDraft->updated_at->diffForHumans() }}</time>
                                </span>
                            </div>
                            <p class="draft-meta text-slate-500 [overflow-wrap:anywhere] dark:text-slate-400">
                                {{ $proposalDraft->researchCall?->title ?? 'Independent submission' }}
                                @unless ($owned)
                                    &middot; Project leader: {{ $proposalDraft->owner->name }}
                                @endunless
                            </p>
                            @if ($pendingDeletion)
                                <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">Deletion requested · {{ count($pendingDeletion->approved_member_ids) }} of {{ count($pendingDeletion->member_ids) }} approvals</p>
                            @endif
                        </div>
                    </div>
                    <x-proposal-draft-paper-status :draft="$proposalDraft" :summary="$summaries[$proposalDraft->id]" />
                    <form class="draft-pin" method="POST" action="{{ route($pinned ? 'faculty.proposal-drafts.unpin' : 'faculty.proposal-drafts.pin', [$proposalDraft, ...$listQuery]) }}">
                        @csrf
                        @method($pinned ? 'DELETE' : 'PUT')
                        <button type="submit" aria-label="{{ $pinned ? 'Unpin' : 'Pin' }} {{ $draftTitle }}" title="{{ $pinned ? 'Unpin draft' : 'Pin to top' }}"
                            @class([
                                'grid h-11 w-11 place-items-center rounded-lg transition-colors focus-visible:outline focus-visible:outline-offset-2 focus-visible:outline-rose-700',
                                'bg-brand-wash text-red-700 hover:bg-slate-200 dark:bg-slate-700 dark:text-red-300' => $pinned,
                                'text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white' => ! $pinned,
                            ])>
                            <svg class="h-5 w-5" aria-hidden="true" viewBox="0 0 24 24" fill="{{ $pinned ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m15 3 6 6-2 1-4 4v4L6 9h4l4-4 1-2Z M10.5 13.5 4 20" />
                            </svg>
                        </button>
                    </form>
                    <div data-draft-actions class="grid grid-cols-[max-content_2.75rem] items-center gap-2 justify-self-end">
                        <a wire:navigate.hover href="{{ route('faculty.proposal-drafts.show', $proposalDraft) }}" class="draft-resume">
                            Resume
                            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10h14m-6-6 6 6-6 6" /></svg>
                        </a>
                        @if (auth()->user()->can('organize', $proposalDraft) || $pendingDeletion)
                            <x-dropdown align="right" width="w-52" content-classes="p-1 bg-white dark:bg-slate-900">
                                <x-slot:trigger>
                                    <button type="button" aria-label="More actions for {{ $draftTitle }}" x-ref="draftActionTrigger" x-bind:aria-expanded="open.toString()" @keydown.escape.stop="open = false" class="draft-tool">
                                        <x-report-library-icon name="actions" class="!h-5 !w-5" />
                                    </button>
                                </x-slot:trigger>
                                <x-slot:content>
                                    <div @keydown.escape.stop="open = false; $refs.draftActionTrigger.focus()">
                                        @can('organize', $proposalDraft)
                                            <form method="POST" action="{{ route('faculty.proposal-drafts.archive', $proposalDraft) }}">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="archived" value="{{ $archived ? '0' : '1' }}">
                                                <button type="submit" class="flex min-h-11 w-full items-center gap-2 rounded-md px-3 text-left text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
                                                    <x-report-library-icon :name="$archived ? 'undo' : 'archive'" class="!h-4 !w-4" />
                                                    {{ $archived ? 'Unarchive' : 'Archive draft' }}
                                                </button>
                                            </form>
                                        @endcan
                                        @if ($pendingDeletion)
                                            <a wire:navigate href="{{ route('faculty.proposal-drafts.deletion.show', [$proposalDraft, $pendingDeletion]) }}" class="flex min-h-11 items-center gap-2 rounded-md px-3 text-sm font-semibold text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800">
                                                <x-report-library-icon name="history" class="!h-4 !w-4" />
                                                Review deletion request
                                            </a>
                                        @elseif ($proposalDraft->hasAcceptedMembers())
                                            <a wire:navigate href="{{ route('faculty.proposal-drafts.deletion.create', $proposalDraft) }}" class="flex min-h-11 items-center gap-2 rounded-md px-3 text-sm font-semibold text-rose-800 hover:bg-gray-100 dark:text-rose-200 dark:hover:bg-slate-700">
                                                <x-report-library-icon name="remove" class="!h-4 !w-4" />
                                                Request deletion
                                            </a>
                                        @else
                                            <form method="POST" action="{{ route('faculty.proposal-drafts.destroy', $proposalDraft) }}" data-proposal-confirm data-confirm-title="Move proposal draft to Trash?" data-confirm-text="{{ $proposalDraft->isLinkedToSubmission() ? 'You can restore the linked workspace from Trash to continue revisions.' : 'You can restore this draft with its saved papers and history from Trash for 30 days.' }}" data-confirm-button="Move to Trash">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="flex min-h-11 w-full items-center gap-2 rounded-md px-3 text-left text-sm font-semibold text-rose-800 hover:bg-gray-100 dark:text-rose-200 dark:hover:bg-slate-700">
                                                    <x-report-library-icon name="remove" class="!h-4 !w-4" />
                                                    Move to Trash
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </x-slot:content>
                            </x-dropdown>
                        @endif
                    </div>
                </article>
            @empty
                <div class="flex flex-col items-center gap-3 px-6 py-12 text-center">
                    <x-document-file-icon class="!h-12 !w-10" />
                    <h3 class="text-base font-semibold text-slate-900 dark:text-white">{{ $filtered ? 'No matching drafts' : ($archived ? 'No archived drafts' : 'No active proposal drafts') }}</h3>
                    @if ($filtered)
                        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">Try a different title or leader, or <a wire:navigate class="font-semibold underline underline-offset-4" href="{{ route('faculty.proposal-drafts.index', $archived ? ['view' => 'archived'] : []) }}">clear your filters</a>.</p>
                    @elseif (! $archived)
                        <a wire:navigate href="{{ route('faculty.proposal-drafts.create') }}" class="dashboard-action mt-5 text-base">New Proposal</a>
                    @endif
                </div>
            @endforelse
        </section>
        @if ($proposalDrafts->hasPages())
            <div>{{ $proposalDrafts->links() }}</div>
        @endif
    </div>
</x-app-layout>
