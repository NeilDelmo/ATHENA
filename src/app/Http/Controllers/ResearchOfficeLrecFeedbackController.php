<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreResearchOfficeLrecFeedbackRequest;
use App\Models\ProposalVersionFile;
use App\Models\TopicProposal;
use App\Models\User;
use App\Notifications\ProposalActivityNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ResearchOfficeLrecFeedbackController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'status' => ['nullable', 'in:review,queued,revision']]);
        $secretary = $request->user();
        $query = TopicProposal::query()->forLrecCollege($secretary->college)
            ->with(['user:id,name,college', 'latestVersion'])
            ->orderByRaw('COALESCE(status_started_at, created_at)')->orderBy('id');
        if (filled($filters['status'] ?? null)) {
            $query->where('status', match ($filters['status']) {
                'review' => TopicProposal::STATUS_LREC_REVIEW,
                'queued' => TopicProposal::STATUS_LREC_QUEUED,
                'revision' => 'revision_requested',
            });
        }
        if (filled($filters['q'] ?? null)) {
            $search = '%'.trim($filters['q']).'%';
            $query->where(fn (Builder $query): Builder => $query->where('title', 'like', $search)
                ->orWhereHas('user', fn (Builder $user): Builder => $user->where('name', 'like', $search)));
        }

        return view('research_secretary.proposals', ['secretary' => $secretary, 'lrecProposals' => $query->paginate(12)->withQueryString()]);
    }

    public function start(Request $request, TopicProposal $topic): RedirectResponse
    {
        DB::transaction(function () use ($request, $topic): void {
            $reviewedTopic = TopicProposal::query()
                ->whereKey($topic->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($request->user())->authorize('startLrecReview', $reviewedTopic);

            if (! $reviewedTopic->latestVersion()->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'A submitted proposal version is required before LREC review can start.',
                ]);
            }

            $reviewedTopic->update(['status' => TopicProposal::STATUS_LREC_REVIEW]);
            $reviewedTopic->reviews()->create([
                'reviewer_id' => $request->user()->id,
                'decision' => TopicProposal::STATUS_LREC_REVIEW,
                'review_stage' => 'lrec',
            ]);
        });

        $topic->user()->firstOrFail()->notify(new ProposalActivityNotification(
            'LREC review started',
            'The research office is recording the LREC outcome for “'.$topic->title.'”. Any revisions will be shared in a Comment Response paper.',
            route('topics.show', $topic),
            'info',
            $topic->id,
            workspace: User::WORKSPACE_FACULTY,
            sidebarArea: ProposalActivityNotification::SIDEBAR_AREA_SUBMITTED_PROPOSALS,
        ));

        return redirect()->to(route('topics.show', $topic).'#proposal-review')
            ->with('success', 'LREC review is open. Record the committee comments below.')
            ->with('topic_tab', 'review');
    }

    public function store(StoreResearchOfficeLrecFeedbackRequest $request, TopicProposal $topic): RedirectResponse
    {
        $comments = array_values($request->validated('committee_comments'));

        DB::transaction(function () use ($request, $topic, $comments): void {
            $reviewedTopic = TopicProposal::query()
                ->whereKey($topic->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($request->user())->authorize('recordLrecFeedback', $reviewedTopic);

            $latestVersion = $reviewedTopic->latestVersion()->with('files')->lockForUpdate()->first();

            if (! $latestVersion) {
                throw ValidationException::withMessages([
                    'committee_comments' => 'A submitted proposal version is required before LREC feedback can be recorded.',
                ]);
            }

            $revisionCandidates = $latestVersion->files->whereNotIn('document_type', [
                ProposalVersionFile::TYPE_HEAD_UPLOAD,
                ProposalVersionFile::TYPE_COMMENT_RESPONSE,
                ...ProposalVersionFile::GENERATED_ASSESSMENT_FORM_TYPES,
            ]);
            $selectedIds = collect($request->validated('revision_file_ids', $revisionCandidates
                ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)->pluck('id')->all()))
                ->map(fn ($id): int => (int) $id);
            $selectedFiles = $revisionCandidates->whereIn('id', $selectedIds);

            if ($selectedFiles->count() !== $selectedIds->count()) {
                throw ValidationException::withMessages([
                    'revision_file_ids' => 'Every selected paper must belong to the latest proposal version and be editable by faculty.',
                ]);
            }

            $reviewedTopic->update([
                'status' => 'revision_requested',
                'lrec_cleared_at' => null,
            ]);

            $review = $reviewedTopic->reviews()->create([
                'reviewer_id' => $request->user()->id,
                'decision' => 'revision_requested',
                'review_stage' => 'lrec',
                'committee_comments' => $comments,
            ]);
            $review->fileRevisions()->createMany($selectedFiles->map(fn (ProposalVersionFile $file): array => [
                'proposal_version_file_id' => $file->id,
                'document_type' => $file->document_type,
                'original_filename' => $file->original_filename,
            ])->all());
        });

        $topic->user()->firstOrFail()->notify(new ProposalActivityNotification(
            'LREC revision requested',
            'The LREC committee requested changes to “'.$topic->title.'”. Open the Comment Response paper, respond to each comment, and submit a revised version.',
            route('faculty.topics.revision', $topic),
            'warning',
            $topic->id,
            workspace: User::WORKSPACE_FACULTY,
            sidebarArea: ProposalActivityNotification::SIDEBAR_AREA_SUBMITTED_PROPOSALS,
        ));

        return redirect()->to(route('topics.show', $topic).'#proposal-review')
            ->with('success', 'LREC comments were sent to the faculty member and added to the Comment Response paper.')
            ->with('topic_tab', 'review');
    }
}
