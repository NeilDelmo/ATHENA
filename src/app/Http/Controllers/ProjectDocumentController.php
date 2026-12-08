<?php

namespace App\Http\Controllers;

use App\Actions\StoreProjectDocuments;
use App\Http\Requests\ReviewFinalProjectDocumentRequest;
use App\Http\Requests\StoreFinalProjectDocumentRequest;
use App\Models\ProjectDocument;
use App\Models\TopicProposal;
use App\Services\ImagePreviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProjectDocumentController extends Controller
{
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

                if ($latest && $latest->review_status !== ProjectDocument::REVIEW_CORRECTIONS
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

        return redirect()->route('topics.show', $topic)->withFragment('final-deliverables')
            ->with('success', 'Final deliverable sent for review.');
    }

    public function reviewFinalDeliverable(
        ReviewFinalProjectDocumentRequest $request,
        TopicProposal $topic,
        ProjectDocument $projectDocument,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $topic, $projectDocument): void {
            $project = TopicProposal::query()->lockForUpdate()->findOrFail($topic->id);
            Gate::authorize('reviewFinalDeliverables', $project);
            abort_unless($projectDocument->category === ProjectDocument::CATEGORY_FINAL_DELIVERABLES
                && isset(ProjectDocument::FINAL_DELIVERABLE_TYPES[$projectDocument->deliverable_type]), 404);

            $latest = $project->projectDocuments()
                ->where('category', ProjectDocument::CATEGORY_FINAL_DELIVERABLES)
                ->where('deliverable_type', $projectDocument->deliverable_type)
                ->latest('id')->firstOrFail();

            if (! $latest->is($projectDocument) || $latest->review_status !== ProjectDocument::REVIEW_PENDING
                || ! Storage::disk('local')->exists($latest->file_path)) {
                throw ValidationException::withMessages(['review_status' => 'This file is no longer awaiting review. Reload the project for the current version.'])
                    ->errorBag('finalDeliverables')->redirectTo(route('topics.show', $project).'#final-deliverables');
            }

            $latest->update([
                ...$request->validated(),
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        return redirect()->route('topics.show', $topic)->withFragment('final-deliverables')
            ->with('success', 'Final deliverable review recorded.');
    }

    public function view(
        Request $request,
        TopicProposal $topic,
        ProjectDocument $projectDocument,
        ImagePreviewService $previews,
    ): StreamedResponse {
        Gate::forUser($request->user())->authorize('view', $topic);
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
        abort_unless(Storage::disk('local')->exists($projectDocument->file_path), 404);
        $mimeType = Storage::disk('local')->mimeType($projectDocument->file_path);
        abort_unless(in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true), 404);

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
