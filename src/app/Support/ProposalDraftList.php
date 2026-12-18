<?php

namespace App\Support;

use App\Models\ProposalDraft;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ProposalDraftList
{
    private const PER_PAGE = 12;

    public function __construct(private readonly ProposalDraftReadiness $readiness) {}

    /**
     * @return array{q: string, scope: string, ready: bool, sort: string}
     */
    public function filters(Request $request): array
    {
        $search = $request->query('q');
        $scope = $request->query('scope');
        $sort = $request->query('sort');

        return [
            'q' => is_string($search) ? mb_substr(trim($search), 0, 255) : '',
            'scope' => in_array($scope, ['mine', 'shared'], true) ? $scope : 'all',
            'ready' => $request->boolean('ready'),
            'sort' => in_array($sort, ['title', 'completion'], true) ? $sort : 'modified',
        ];
    }

    /** @param array{q: string, scope: string, ready: bool, sort: string} $filters */
    public function paginate(User $user, bool $archived, array $filters): LengthAwarePaginator
    {
        $query = ProposalDraft::query()
            ->accessibleTo($user)
            ->when($archived, fn (Builder $drafts) => $drafts->whereNotNull('archived_at'), fn (Builder $drafts) => $drafts->whereNull('archived_at'))
            ->when($filters['scope'] === 'mine', fn (Builder $drafts) => $drafts->whereBelongsTo($user, 'owner'))
            ->when($filters['scope'] === 'shared', fn (Builder $drafts) => $drafts->where('user_id', '!=', $user->getKey()))
            ->withExists(['pinnedBy as is_pinned' => fn (Builder $users) => $users->whereKey($user->getKey())])
            ->orderByDesc('is_pinned')
            ->when($filters['sort'] === 'title', fn (Builder $drafts) => $drafts->orderBy('project_title'))
            ->latest('updated_at')
            ->latest('id');

        if ($filters['q'] !== '') {
            $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn (Builder $drafts) => $drafts
                ->whereLike('project_title', $pattern)
                ->orWhereLike('project_leader', $pattern)
                ->orWhereHas('owner', fn (Builder $owner) => $owner->whereLike('name', $pattern)));
        }

        $query->with(['researchCall:id,title,maximum_budget', 'documents', 'pendingDeletionRequest']);
        if ($filters['ready']) {
            $query->where('status', ProposalDraft::STATUS_DRAFT)->with('topic');
        }
        $rows = (clone $query)->with('owner:id,name')->withExists(['acceptedMembers', 'submittedDocumentVersions']);

        if (! $filters['ready'] && $filters['sort'] !== 'completion') {
            return $rows->paginate(self::PER_PAGE)->withQueryString();
        }

        // Paper content and files on disk determine the order, so rank before slicing the page.
        $ranks = collect();
        foreach ($query->lazy(40) as $draft) {
            $summary = $this->readiness->paperSummary($draft);
            if ($filters['ready'] && ($summary['remaining'] !== [] || ! $this->readyForSubmission($draft))) {
                continue;
            }

            $ranks->put($draft->getKey(), [(int) $draft->is_pinned, $summary['completed']]);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $positions = $ranks->sortDesc()->keys()->forPage($page, self::PER_PAGE)->flip();
        $items = $rows->whereKey($positions->keys()->all())->get()
            ->sortBy(fn (ProposalDraft $draft): int => $positions[$draft->getKey()])->values();

        return (new LengthAwarePaginator($items, $ranks->count(), self::PER_PAGE, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]))->withQueryString();
    }

    private function readyForSubmission(ProposalDraft $draft): bool
    {
        return $this->readiness->isReady($draft)
            && ($draft->topic_id === null || ($draft->topic?->canUpdateBeforeReview() ?? false));
    }
}
