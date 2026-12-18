<?php

namespace App\Http\Controllers;

use App\Models\ProposalDraft;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProposalDraftPinController extends Controller
{
    public function store(Request $request, ProposalDraft $proposalDraft): RedirectResponse
    {
        Gate::authorize('view', $proposalDraft);
        $proposalDraft->pinnedBy()->syncWithoutDetaching([$request->user()->getKey()]);

        return $this->returnToList($request, 'Draft pinned to the top of your list.');
    }

    public function destroy(Request $request, ProposalDraft $proposalDraft): RedirectResponse
    {
        Gate::authorize('view', $proposalDraft);
        $proposalDraft->pinnedBy()->detach($request->user()->getKey());

        return $this->returnToList($request, 'Draft unpinned.');
    }

    private function returnToList(Request $request, string $message): RedirectResponse
    {
        return redirect()->route('faculty.proposal-drafts.index', $request->only(['q', 'scope', 'sort', 'ready', 'view']))
            ->with('draft_list_status', $message);
    }
}
