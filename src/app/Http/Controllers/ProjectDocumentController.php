<?php

namespace App\Http\Controllers;

use App\Actions\StoreProjectDocuments;
use App\Http\Requests\ReviewFinalProjectDocumentRequest;
use App\Http\Requests\StoreFinalProjectDocumentRequest;
use App\Http\Requests\StoreSupportingProjectFilesRequest;
use App\Models\ProjectDocument;
use App\Models\TopicProposal;
use App\Models\User;
use App\Notifications\ProposalActivityNotification;
use App\Services\ImagePreviewService;
use App\Services\ProjectLibraryUploads;
use App\Services\ProjectReportReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectDocumentController extends Controller
{
    public function storeSupportingFiles(
        StoreSupportingProjectFilesRequest $request,
        TopicProposal $topic,
        ProjectLibraryUploads $uploads,
    ): RedirectResponse {
        $user = $request->user();
        $key = $request->header('X-Athena-Upload-ID') ?? (string) Str::uuid();
        $files = $request->file('documents');
        $uploads->begin($topic, $user, $key, [
            'folders' => [],
            'files' => array_map(fn ($file): array => ['path' => $file->getClientOriginalName(), 'size' => $file->getSize()], $files),
        ]);
        foreach ($files as $slot => $file) {
            $uploads->stage($topic, $user, $key, [$slot => $file]);
        }
        $uploads->complete($topic, $user, $key);

        if ($user->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && $request->boolean('library')) {
            return back(fallback: route('research_head.projects.index', ['view' => 'files']));
        }

        $route = $user->isUsingWorkspace(User::WORKSPACE_FACULTY_RESEARCHER) ? 'research.show' : 'topics.show';

        return to_route($route, $topic)->withFragment('project-files')->with('project_supporting_files_uploaded', $topic->id);
    }

    public function storeFinalDeliverable(
        StoreFinalProjectDocumentRequest $request,
        TopicProposal $topic,
        StoreProjectDocuments $documents,
    ): RedirectResponse {
        $validated = $request->validated();
        $stored = null;

        try {
            DB::transaction(function () use ($request, $topic, $documents, $validated, &$stored): void {
                $project = TopicProposal::query()->lockForUpdate()->findOrFail($topic->id);
                Gate::authorize('submitFinalDeliverables', $project);
                $latest = $project->projectDocuments()
                    ->where('category', ProjectDocument::CATEGORY_FINAL_DELIVERABLES)
                    ->where('deliverable_type', $validated['deliverable_type'])
                    ->latest('id')->first();

                if ($latest && ! $latest->needsCorrections()
                    && Storage::disk('local')->exists($latest->file_path)) {
                    throw ValidationException::withMessages(['document' => 'This deliverable is already on file. You can replace it when corrections are requested.'])
                        ->errorBag('finalDeliverables')->redirectTo(route('topics.show', $project).'#final-deliverables');
                }

                $stored = $documents->handle(
                    $project,
                    $request->user(),
                    [$request->file('document')],
                    ProjectDocument::CATEGORY_FINAL_DELIVERABLES,
                    null,
                    'final-deliverables',
                )->sole();
                $stored->update([
                    'title' => ProjectDocument::FINAL_DELIVERABLE_TYPES[$validated['deliverable_type']],
                    'deliverable_type' => $validated['deliverable_type'],
                    'similarity_percentage' => $validated['similarity_percentage'] ?? null,
                    'review_status' => ProjectDocument::REVIEW_PENDING,
                ]);
            });
        } catch (Throwable $exception) {
            if ($stored) {
                Storage::disk('local')->delete($stored->file_path);
            }

            throw $exception;
        }

        if (! $this->notifyDeliverable($topic, $stored)) {
            return redirect()->route('topics.show', $topic)->withFragment('final-deliverables')
                ->with('deliverable_warning', 'PDF saved. No Research Office Secretary is assigned to this college. Check the project college or contact the Research Office.');
        }

        return redirect()->route('topics.show', $topic)->withFragment('final-deliverables')
            ->with('success', 'Sent to the Research Office Secretary for review.');
    }

    public function reviewFinalDeliverable(
        ReviewFinalProjectDocumentRequest $request,
        TopicProposal $topic,
        ProjectDocument $projectDocument,
    ): RedirectResponse {
        $document = DB::transaction(function () use ($request, $topic, $projectDocument): ProjectDocument {
            $project = TopicProposal::query()->lockForUpdate()->findOrFail($topic->id);
            Gate::authorize('reviewFinalDeliverables', $project);
            abort_unless($projectDocument->category === ProjectDocument::CATEGORY_FINAL_DELIVERABLES
                && isset(ProjectDocument::FINAL_DELIVERABLE_TYPES[$projectDocument->deliverable_type]), 404);

            $latest = $project->projectDocuments()
                ->where('category', ProjectDocument::CATEGORY_FINAL_DELIVERABLES)
                ->where('deliverable_type', $projectDocument->deliverable_type)
                ->latest('id')->firstOrFail();

            if (! $latest->is($projectDocument) || ! in_array($latest->review_status, [ProjectDocument::REVIEW_PENDING, ProjectDocument::REVIEW_HEAD], true)
                || ! Storage::disk('local')->exists($latest->file_path)) {
                throw ValidationException::withMessages(['review_status' => 'This file is no longer awaiting review. Reload the project for the current version.'])
                    ->errorBag('finalDeliverables')->redirectTo(route('topics.show', $project).'#final-deliverables');
            }

            $reviewer = $request->user();
            $office = $reviewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY);
            abort_unless($office === ($latest->review_status === ProjectDocument::REVIEW_PENDING), 403);
            abort_if($latest->secretary_reviewed_by === $reviewer->id, 403);

            $latest->update($office ? [
                'review_status' => $request->validated('review_status') === 'forward'
                    ? ProjectDocument::REVIEW_HEAD : ProjectDocument::REVIEW_OFFICE_CORRECTIONS,
                'secretary_remarks' => $request->validated('review_remarks'),
                'secretary_reviewed_by' => $reviewer->id,
                'secretary_reviewed_at' => now(),
            ] : [
                ...$request->validated(),
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            return $latest;
        });

        if (! $this->notifyDeliverable($topic, $document)) {
            return redirect()->route('topics.show', $topic)->withFragment('final-deliverables')
                ->with('deliverable_warning', 'Review saved. No eligible Research Head is available. Contact the Research Office.');
        }

        return redirect()->route('topics.show', $topic)->withFragment('final-deliverables')
            ->with('success', $document->review_status === ProjectDocument::REVIEW_HEAD
                ? 'Forwarded to the Research Head.' : 'Final deliverable review recorded.');
    }

    private function notifyDeliverable(TopicProposal $topic, ProjectDocument $document): bool
    {
        [$recipients, $workspace, $title] = match ($document->review_status) {
            ProjectDocument::REVIEW_PENDING => [app(ProjectReportReviewService::class)->officeSecretaries($topic), User::WORKSPACE_RESEARCH_SECRETARY, 'Final deliverable submitted'],
            ProjectDocument::REVIEW_HEAD => [User::assignedToRole(User::WORKSPACE_RESEARCH_HEAD)->get(), User::WORKSPACE_RESEARCH_HEAD, 'Final deliverable forwarded'],
            default => [[$topic->user], User::WORKSPACE_FACULTY_RESEARCHER, $document->needsCorrections() ? 'Final deliverable corrections requested' : 'Final deliverable accepted'],
        };
        $notification = new ProposalActivityNotification(
            title: $title,
            message: $document->title.' · '.$topic->title,
            url: route('topics.show', $topic).'#final-deliverables',
            topicId: $topic->id,
            workspace: $workspace,
            sidebarArea: $workspace === User::WORKSPACE_FACULTY_RESEARCHER
                ? ProposalActivityNotification::SIDEBAR_AREA_MY_PROJECTS
                : ProposalActivityNotification::SIDEBAR_AREA_PROJECT_MONITORING,
        );

        $hasRecipient = false;
        foreach ($recipients as $recipient) {
            if ($workspace !== User::WORKSPACE_FACULTY_RESEARCHER
                && in_array($recipient->id, [$topic->user_id, $document->secretary_reviewed_by], true)) {
                continue;
            }

            $hasRecipient = true;
            rescue(fn () => $recipient->notify($notification));
        }

        return $hasRecipient;
    }

    public function view(
        Request $request,
        TopicProposal $topic,
        ProjectDocument $projectDocument,
        ImagePreviewService $previews,
    ): StreamedResponse {
        Gate::forUser($request->user())->authorize('view', $topic);
        abort_if($request->user()->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && $projectDocument->isAwaitingOfficeClearance(), 403);
        abort_unless(Storage::disk('local')->exists($projectDocument->file_path), 404);
        $mimeType = Storage::disk('local')->mimeType($projectDocument->file_path);
        abort_unless(in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true), 404);

        if ($request->boolean('preview') && str_starts_with($mimeType, 'image/')) {
            return $previews->response($projectDocument->file_path, $projectDocument->original_filename);
        }

        return Storage::disk('local')->response(
            $projectDocument->file_path,
            $projectDocument->original_filename,
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function download(
        Request $request,
        TopicProposal $topic,
        ProjectDocument $projectDocument,
    ): StreamedResponse {
        Gate::forUser($request->user())->authorize('view', $topic);
        abort_if($request->user()->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && $projectDocument->isAwaitingOfficeClearance(), 403);
        abort_unless(Storage::disk('local')->exists($projectDocument->file_path), 404);
        $mimeType = Storage::disk('local')->mimeType($projectDocument->file_path);
        if ($mimeType === 'application/zip' && $projectDocument->mime_type === ProjectDocument::MIME_DOCX
            && $projectDocument->category === ProjectDocument::CATEGORY_SUPPORTING_FILES) {
            $mimeType = ProjectDocument::MIME_DOCX;
        }
        abort_unless(in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true)
            || ($projectDocument->category === ProjectDocument::CATEGORY_SUPPORTING_FILES && $mimeType === ProjectDocument::MIME_DOCX), 404);

        return Storage::disk('local')->download(
            $projectDocument->file_path,
            $projectDocument->original_filename,
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
