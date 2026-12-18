<?php

namespace App\Http\Controllers;

use App\Http\Requests\BeginProjectLibraryUploadRequest;
use App\Http\Requests\StageProjectLibraryFilesRequest;
use App\Models\TopicProposal;
use App\Services\ProjectDocumentLibrary;
use App\Services\ProjectLibraryUploads;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ProjectLibraryUploadController extends Controller
{
    public function begin(BeginProjectLibraryUploadRequest $request, TopicProposal $topic, string $upload, ProjectLibraryUploads $uploads): JsonResponse
    {
        return response()->json($uploads->begin($topic, $request->user(), $upload, $request->validated()));
    }

    public function stage(StageProjectLibraryFilesRequest $request, TopicProposal $topic, string $upload, ProjectLibraryUploads $uploads): Response
    {
        $uploads->stage($topic, $request->user(), $upload, $request->validated('documents'));

        return response()->noContent();
    }

    public function complete(Request $request, TopicProposal $topic, string $upload, ProjectLibraryUploads $uploads, ProjectDocumentLibrary $library): JsonResponse
    {
        Gate::authorize('uploadSupportingFiles', $topic);
        $uploads->complete($topic, $request->user(), $upload);

        return response()->json($library->build($topic, $request->user()));
    }

    public function cancel(Request $request, TopicProposal $topic, string $upload, ProjectLibraryUploads $uploads): Response
    {
        Gate::authorize('uploadSupportingFiles', $topic);
        $uploads->cancel($topic, $request->user(), $upload);

        return response()->noContent();
    }
}
