<?php

namespace App\Services;

use App\Models\ProjectDocument;
use App\Models\ProjectNarrativeReport;
use App\Models\ProposalVersion;
use App\Models\ProposalVersionFile;
use App\Models\TopicProposal;
use App\Models\TopicReview;
use App\Models\User;
use App\Support\ProposalPaperCatalog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectDocumentLibrary
{
    public function __construct(
        private readonly CommentResponseFeedback $commentResponseFeedback,
        private readonly ProposalSignatureWorkflow $signatureWorkflow,
        private readonly ProjectReportEvidence $reportEvidence,
    ) {}

    public function terminalPosterUrl(ProjectNarrativeReport $report, int $photoIndex): ?string
    {
        $photo = ($report->photos ?? [])[$photoIndex] ?? null;
        $path = $photo['path'] ?? null;
        if (! $report->isSubmitted()
            || $report->report_type !== 'terminal'
            || ($photo['section'] ?? null) !== 'cover'
            || ! is_string($path)
            || $path === ''
            || ! Storage::disk('local')->exists($path)
            || ! in_array(Storage::disk('local')->mimeType($path), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }

        return route('project-narrative-reports.photos.view', [$report, $photoIndex, 'preview' => 1]);
    }

    /** @return array{categories: Collection, documents: Collection, total: int, final_deliverables: ?array} */
    public function build(TopicProposal $topic, User $viewer): array
    {
        $topic->loadMissing([
            'versions.submitter',
            'versions.files.uploadedBy',
            'projectDocuments.uploadedBy',
            'progressReports' => fn (HasMany $reports): HasMany => $reports->select([
                'id', 'topic_id', 'submitted_by', 'reporting_date', 'reporting_year', 'reporting_quarter',
                'period_start', 'period_end', 'version_number', 'supersedes_report_id', 'submission_status', 'review_stage', 'review_status',
                'work_plan', 'budget_utilization', 'official_pdf_path', 'official_pdf_filename',
                'official_pdf_size', 'submitted_at', 'created_at',
            ]),
            'progressReports.submitter',
            'narrativeReports' => fn (HasMany $reports): HasMany => $reports->select([
                'id', 'topic_id', 'monitoring_report_id', 'submitted_by', 'reviewed_by', 'report_type', 'reporting_date',
                'reporting_quarter', 'period_start', 'period_end', 'submission_date', 'submission_status',
                'review_stage', 'review_status', 'accomplishments', 'photos', 'terminal_data', 'official_pdf_path',
                'official_pdf_filename', 'official_pdf_size', 'submitted_at', 'created_at', 'updated_at',
            ]),
            'narrativeReports.submitter',
            'narrativeReports.reviewer',
            'noticeIssuer',
        ]);

        $documents = collect();
        $seenPaths = collect();
        $topic->versions
            ->sortByDesc('version_number')
            ->each(function (ProposalVersion $version) use ($topic, $viewer, $documents, $seenPaths): void {
                $signedCopies = $this->signatureWorkflow->signedCopiesBySource($version)->keyBy('id');
                $version->files
                    ->sortByDesc('created_at')
                    ->each(function (ProposalVersionFile $file) use ($topic, $viewer, $version, $documents, $seenPaths, $signedCopies): void {
                        if (! $file->canPreviewAsPdf()
                            || ! Storage::disk('local')->exists($file->file_path)
                            || $seenPaths->contains($file->file_path)
                            || ! $this->canViewVersionFile($topic, $viewer, $file)) {
                            return;
                        }

                        $seenPaths->push($file->file_path);
                        $isSignedCopy = $signedCopies->has($file->id);
                        $signedSource = $isSignedCopy ? $version->files->firstWhere('id', $file->source_version_file_id) : null;
                        $documents->push([
                            'key' => 'proposal-version-file-'.$file->id,
                            'category' => $isSignedCopy ? ProjectDocument::CATEGORY_SIGNED_PAPERS : $this->categoryForVersionFile($file),
                            'title' => $signedSource ? $signedSource->label().' — signed copy' : $this->titleForVersionFile($file),
                            'filename' => $file->original_filename,
                            'note' => $file->source_data['note'] ?? null,
                            'source' => $this->sourceForVersionFile($file, $version),
                            'uploaded_by' => $file->uploadedBy?->name ?? $version->submitter?->name,
                            'uploaded_at' => $file->created_at,
                            'file_size' => $file->file_size,
                            'view_url' => route('topics.versions.files.view', [$topic, $version, $file]),
                            'download_url' => route('topics.versions.files.download', [$topic, $version, $file]),
                            'editable_docx_url' => $file->document_type === ProposalVersionFile::TYPE_INITIAL_SCREENING_FORM
                                ? route('topics.versions.files.editable-docx', [$topic, $version, $file])
                                : null,
                            'official' => $isSignedCopy || $file->document_type !== ProposalVersionFile::TYPE_HEAD_UPLOAD
                                || ($file->source_data['purpose'] ?? null) === ProposalVersionFile::HEAD_UPLOAD_PURPOSE_SIGNED,
                        ]);
                    });
            });

        $this->appendCommentResponsePapers($topic, $viewer, $documents);
        $this->appendReleasedDocuments($topic, $documents, $seenPaths);
        foreach ($this->reportEvidence->forProject($topic, viewer: $viewer) as $proof) {
            if ($seenPaths->contains($proof['path'])) {
                continue;
            }
            $seenPaths->push($proof['path']);
            $isImage = in_array($proof['mime_type'], ['image/jpeg', 'image/png'], true);
            $documents->push([
                'key' => 'faculty-report-evidence-'.$proof['source_key'],
                'category' => ProjectDocument::CATEGORY_ACCOMPLISHMENT_EVIDENCE,
                'title' => $proof['original_filename'],
                'filename' => $proof['original_filename'],
                'note' => $proof['caption'],
                'source' => 'Faculty report · '.$proof['reporting_date'],
                'uploaded_by' => $proof['uploaded_by'],
                'uploaded_at' => $proof['uploaded_at'],
                'file_size' => $proof['file_size'],
                'view_url' => $isImage ? $proof['url'] : null,
                'download_url' => $proof['download_url'],
                'official' => false,
                ...($isImage ? ['preview_kind' => 'image', 'thumbnail_url' => $proof['url']] : []),
            ]);
        }
        if ($viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY)
            ? $topic->canReviewImplementationReports($viewer)
            : ($viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) || $topic->isAccessibleTo($viewer))) {
            $this->appendMonitoringDocuments($topic, $viewer, $documents, $seenPaths);
        }

        $topic->projectDocuments->each(function (ProjectDocument $document) use ($topic, $documents, $seenPaths, $viewer): void {
            if ($viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && $document->isAwaitingOfficeClearance()) {
                return;
            }
            if (! Storage::disk('local')->exists($document->file_path) || $seenPaths->contains($document->file_path)) {
                return;
            }

            $seenPaths->push($document->file_path);
            $isImage = in_array($document->mime_type, ['image/jpeg', 'image/png'], true);
            $documents->push([
                'key' => 'project-document-'.$document->id,
                'category' => $document->category,
                'folder_id' => $document->folder_id,
                'title' => $document->title,
                'filename' => $document->original_filename,
                'note' => $document->note,
                'source' => 'Added to project files',
                'uploaded_by' => $document->uploadedBy?->name,
                'uploaded_at' => $document->created_at,
                'file_size' => $document->file_size,
                'view_url' => $document->mime_type === ProjectDocument::MIME_DOCX
                    ? null
                    : route('topics.documents.view', [$topic, $document, ...($isImage ? ['preview' => 1] : [])]),
                'download_url' => route('topics.documents.download', [$topic, $document]),
                'official' => false,
                ...($isImage ? ['preview_kind' => 'image', 'thumbnail_url' => route('topics.documents.view', [$topic, $document, 'preview' => 1])] : []),
            ]);
        });

        $documents = $documents
            ->sortByDesc(fn (array $document): int => $document['uploaded_at']?->getTimestamp() ?? 0)
            ->values();

        $folders = DB::table('project_document_folders')->where('topic_id', $topic->id)
            ->orderBy('name')->orderBy('id')->get(['id', 'parent_id', 'name']);
        $categories = collect(ProjectDocument::categoryOptions())
            ->map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => $label,
                'description' => $this->categoryDescription($key),
                'count' => $documents->where('category', $key)->count(),
            ])
            ->filter(fn (array $category): bool => $category['count'] > 0
                || ($category['key'] === ProjectDocument::CATEGORY_SUPPORTING_FILES && $folders->isNotEmpty()))
            ->values();

        return [
            'categories' => $categories,
            'documents' => $documents,
            'folders' => $folders,
            'total' => $documents->count(),
            'final_deliverables' => $topic->hasIssuedNoticeToProceed() ? $this->finalDeliverables($topic, $documents, $viewer) : null,
        ];
    }

    /** @param Collection<int, array<string, mixed>> $documents */
    private function finalDeliverables(TopicProposal $topic, Collection $documents, User $viewer): array
    {
        $terminal = $topic->narrativeReports->where('report_type', 'terminal')->where('submission_status', ProjectNarrativeReport::SUBMISSION_STATUS_SUBMITTED)->sortByDesc('id')->first();
        $signed = $terminal ? $documents->firstWhere('key', 'signed-narrative-report-'.$terminal->id) : null;
        $terminalFile = $terminal ? $documents->firstWhere('key', 'narrative-report-'.$terminal->id) : null;
        $rows = [[
            'type' => 'terminal',
            'label' => 'Signed Terminal Report',
            'ready' => $signed !== null && $terminal?->review_status === ProjectNarrativeReport::STATUS_REVIEWED,
            'with_office' => $terminal?->isAwaitingSecretaryReview() ?? false,
            'status' => match (true) {
                $signed !== null => 'Signed',
                $terminal === null => 'Not submitted',
                $terminal->isAwaitingSecretaryReview() => 'Awaiting office review',
                default => 'Awaiting signed copy',
            },
            'document' => $signed,
            'report_url' => $terminalFile ? route('project-narrative-reports.show', $terminal) : route('topics.show', $topic).'#terminal-reports',
        ]];
        $latestUploads = $topic->projectDocuments
            ->where('category', ProjectDocument::CATEGORY_FINAL_DELIVERABLES)
            ->sortByDesc('id')
            ->groupBy('deliverable_type');

        $office = $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY);
        $canReview = $viewer->can('reviewFinalDeliverables', $topic);
        foreach (ProjectDocument::FINAL_DELIVERABLE_TYPES as $type => $label) {
            $upload = $latestUploads->get($type)?->first();
            $file = $upload ? $documents->firstWhere('key', 'project-document-'.$upload->id) : null;
            $withOffice = $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && $upload?->isAwaitingOfficeClearance();
            $accepted = $file && $upload->isAcceptedFinalDeliverable();
            $rows[] = [
                'type' => $type,
                'label' => $label,
                'ready' => $accepted,
                'status' => match ($file || $withOffice ? $upload->review_status : null) {
                    ProjectDocument::REVIEW_PENDING => 'Awaiting secretary review',
                    ProjectDocument::REVIEW_HEAD => 'Awaiting Research Head review',
                    ProjectDocument::REVIEW_ACCEPTED => $accepted ? 'Accepted' : 'File unavailable',
                    ProjectDocument::REVIEW_OFFICE_CORRECTIONS, ProjectDocument::REVIEW_CORRECTIONS => 'Corrections requested',
                    default => $upload ? 'File unavailable' : 'Not submitted',
                },
                'document' => $file,
                'similarity_percentage' => $file ? $upload->similarity_percentage : null,
                'remarks' => $file ? $upload->review_remarks : null,
                'secretary_remarks' => $file ? $upload->secretary_remarks : null,
                'can_upload' => ! $withOffice && (! $file || $upload->needsCorrections()),
                'review_url' => $file && $canReview && $viewer->id !== $upload->secretary_reviewed_by
                    && $upload->review_status === ($office ? ProjectDocument::REVIEW_PENDING : ProjectDocument::REVIEW_HEAD)
                    ? route('topics.final-deliverables.review', [$topic, $upload])
                    : null,
            ];
        }

        return $rows;
    }

    /** @param Collection<int, array<string, mixed>> $documents */
    private function appendCommentResponsePapers(TopicProposal $topic, User $viewer, Collection $documents): void
    {
        if (! $viewer->can('generateCommentResponseForm', $topic)) {
            return;
        }

        $topic->loadMissing([
            'reviews.reviewer',
            'reviews.fileRevisions.file',
            'reviews.fileRevisions.annotations.reviewer',
        ]);
        $routePrefix = match (true) {
            $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) => 'research_head',
            $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_OFFICE) => 'research_coordinator',
            $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY) => 'research_secretary',
            default => 'faculty',
        };

        foreach ($topic->reviews->where('decision', 'revision_requested') as $review) {
            $version = $this->commentResponseFeedback->reviewedVersion($review);

            foreach ([CommentResponseFeedback::FORM_RESEARCH_HEAD, CommentResponseFeedback::FORM_CO_EVALUATOR] as $source) {
                $rows = $this->commentResponseFeedback->rowsForSource($review, $source);
                if ($rows !== []) {
                    $documents->push($this->commentResponsePaper($topic, $version, $routePrefix, $source, $rows, $review));
                }
            }
        }

        if ($routePrefix !== 'research_head'
            || ! in_array($topic->status, ['pending', 'expert_review', 'resubmitted', 'for_final_decision', TopicProposal::STATUS_GAD_REVIEW, TopicProposal::STATUS_LREC_REVIEW], true)) {
            return;
        }

        $version = $topic->versions->sortByDesc('version_number')->first();
        if ($version !== null) {
            $rows = $this->commentResponseFeedback->draftRows($version);
            if ($rows !== []) {
                $documents->push($this->commentResponsePaper($topic, $version, $routePrefix, CommentResponseFeedback::FORM_RESEARCH_HEAD, $rows));
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function commentResponsePaper(TopicProposal $topic, ?ProposalVersion $version, string $routePrefix, string $source, array $rows, ?TopicReview $review = null): array
    {
        $query = ['topic' => $topic, 'source' => $source, ...($review ? ['review' => $review->id] : ['draft_version' => $version->id])];
        $stages = $this->commentResponseFeedback->stagesForRows($rows);
        $stageLabels = array_map(fn (string $stage): string => CommentResponseFeedback::STAGE_LABELS[$stage], $stages);
        $url = route($routePrefix.'.topics.comment-response-form.pdf', $query);
        $versionLabel = $version ? 'Version '.$version->version_number : 'Version not recorded';

        return [
            'key' => 'comment-response-'.($review ? 'review-'.$review->id : 'draft-'.$version->id).'-'.$source,
            'category' => ProjectDocument::CATEGORY_REVIEWS_RESPONSES,
            'title' => ($source === CommentResponseFeedback::FORM_CO_EVALUATOR ? 'Co-Evaluator' : ($review?->review_stage === 'lrec' ? 'LREC' : 'Research Head')).' Comment Response Paper',
            'filename' => (Str::slug($version?->title ?? $topic->title) ?: 'proposal').'-'.($version ? 'v'.$version->version_number : 'review-'.$review->id).'-'.$source.'-comment-response.pdf',
            'note' => $review ? 'Generated from this review’s saved comments and submitted Faculty responses.' : 'Private draft from saved highlights. Sending a revision request shares the selected papers’ comments with Faculty.',
            'source' => $versionLabel.' · '.implode(' / ', $stageLabels),
            'uploaded_by' => $review?->reviewer?->name,
            'uploaded_at' => $review?->created_at ?? $version?->created_at,
            'file_size' => null,
            'view_url' => $url,
            'download_url' => $url,
            'official' => false,
            'generated_comment_response' => true,
            'draft' => $review === null,
        ];
    }

    private function canViewVersionFile(
        TopicProposal $topic,
        User $viewer,
        ProposalVersionFile $file,
    ): bool {
        if ($viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) || $viewer->can('viewSigningDocuments', $topic)) {
            return true;
        }

        return ! ($file->document_type === ProposalVersionFile::TYPE_HEAD_UPLOAD
            && ($file->source_data['purpose'] ?? null) === ProposalVersionFile::HEAD_UPLOAD_PURPOSE_SIGNED
            && (! $topic->hasIssuedNoticeToProceed() || $file->isSuperseded()));
    }

    private function categoryForVersionFile(ProposalVersionFile $file): string
    {
        if ($file->document_type === ProposalVersionFile::TYPE_COMMENT_RESPONSE) {
            return ProjectDocument::CATEGORY_REVIEWS_RESPONSES;
        }

        if ($file->isGeneratedAssessmentForm()) {
            return ProjectDocument::CATEGORY_ASSESSMENT_FORMS;
        }

        if ($file->document_type !== ProposalVersionFile::TYPE_HEAD_UPLOAD) {
            return ProjectDocument::CATEGORY_PROPOSAL_PAPERS;
        }

        return match ($file->source_data['purpose'] ?? null) {
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_SIGNED => ProjectDocument::CATEGORY_SIGNED_PAPERS,
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_EVALUATION,
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT => ProjectDocument::CATEGORY_REVIEWS_RESPONSES,
            default => ProjectDocument::CATEGORY_SUPPORTING_FILES,
        };
    }

    private function titleForVersionFile(ProposalVersionFile $file): string
    {
        if ($file->document_type !== ProposalVersionFile::TYPE_HEAD_UPLOAD) {
            return $file->label();
        }

        $documentTitle = $file->source_data['document_title'] ?? null;

        if (filled($documentTitle)) {
            return (string) $documentTitle;
        }

        $targetLabel = app(ProposalPaperCatalog::class)
            ->label($file->source_data['target_document_type'] ?? '');

        return match ($file->source_data['purpose'] ?? null) {
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_SIGNED => ($targetLabel ?: 'Proposal paper').' — signed copy',
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT => 'GAD assessment',
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_EVALUATION => 'Co-evaluator review',
            default => 'Supporting project paper',
        };
    }

    private function sourceForVersionFile(ProposalVersionFile $file, ProposalVersion $version): string
    {
        if ($file->document_type !== ProposalVersionFile::TYPE_HEAD_UPLOAD) {
            return 'Project · Version '.$version->version_number;
        }

        return match ($file->source_data['purpose'] ?? null) {
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_SIGNED => 'Signing record',
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT => 'GAD assessment',
            ProposalVersionFile::HEAD_UPLOAD_PURPOSE_EVALUATION => 'Co-evaluator review',
            default => 'Project supporting file',
        };
    }

    /** @param Collection<int, array<string, mixed>> $documents */
    private function appendReleasedDocuments(
        TopicProposal $topic,
        Collection $documents,
        Collection $seenPaths,
    ): void {
        if (filled($topic->signed_approval_path)
            && Storage::disk('local')->exists($topic->signed_approval_path)
            && ! $seenPaths->contains($topic->signed_approval_path)) {
            $seenPaths->push($topic->signed_approval_path);
            $documents->push([
                'key' => 'signed-approval-'.$topic->id,
                'category' => ProjectDocument::CATEGORY_SIGNED_PAPERS,
                'title' => 'Signed approval',
                'filename' => 'signed-approval-'.$topic->id.'.pdf',
                'note' => null,
                'source' => 'Signing record',
                'uploaded_by' => null,
                'uploaded_at' => $topic->updated_at,
                'file_size' => Storage::disk('local')->size($topic->signed_approval_path),
                'view_url' => null,
                'download_url' => route('topics.approval', $topic),
                'official' => true,
            ]);
        }

        if ($topic->hasIssuedNoticeToProceed()
            && filled($topic->notice_to_proceed_path)
            && Storage::disk('local')->exists($topic->notice_to_proceed_path)
            && ! $seenPaths->contains($topic->notice_to_proceed_path)) {
            $seenPaths->push($topic->notice_to_proceed_path);
            $documents->push([
                'key' => 'notice-to-proceed-'.$topic->id,
                'category' => ProjectDocument::CATEGORY_NOTICE_TO_PROCEED,
                'title' => 'Notice to Proceed',
                'filename' => $topic->notice_to_proceed_original_filename ?: 'notice-to-proceed-'.$topic->id.'.pdf',
                'note' => null,
                'source' => 'Official release',
                'uploaded_by' => $topic->noticeIssuer?->name,
                'uploaded_at' => $topic->notice_to_proceed_issued_at,
                'file_size' => Storage::disk('local')->size($topic->notice_to_proceed_path),
                'view_url' => null,
                'download_url' => route('topics.notice-to-proceed.download', $topic),
                'official' => true,
            ]);
        }
    }

    /** @param Collection<int, array<string, mixed>> $documents */
    private function appendMonitoringDocuments(
        TopicProposal $topic,
        User $viewer,
        Collection $documents,
        Collection $seenPaths,
    ): void {
        $supersededReportIds = $topic->progressReports->filter->isSubmitted()->pluck('supersedes_report_id')->filter();
        $topic->progressReports->each(function ($report) use ($viewer, $documents, $seenPaths, $supersededReportIds): void {
            if ($viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && ! $report->isAvailableToResearchHead()) {
                return;
            }

            $hasStoredPdf = filled($report->official_pdf_path);
            if (($hasStoredPdf && (! Storage::disk('local')->exists($report->official_pdf_path)
                || $seenPaths->contains($report->official_pdf_path)))
                || (! $hasStoredPdf && (! is_array($report->work_plan) || ! is_array($report->budget_utilization)))) {
                return;
            }

            if ($hasStoredPdf) {
                $seenPaths->push($report->official_pdf_path);
            }
            $documents->push([
                'key' => 'monitoring-report-'.$report->id,
                'needs_attention' => $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && $report->review_status === 'pending' && ! $supersededReportIds->contains($report->id),
                'category' => ProjectDocument::CATEGORY_MONITORING_REPORTS,
                'title' => 'Monitoring Tool · '.$report->quarter_label.' '.$report->reporting_year,
                'filename' => $report->official_pdf_filename ?: 'monitoring-tool-'.$report->id.'.pdf',
                'note' => null,
                'source' => $report->reporting_period_label,
                'uploaded_by' => $report->submitter?->name,
                'uploaded_at' => $report->submitted_at ?? $report->created_at,
                'file_size' => $hasStoredPdf ? $report->official_pdf_size : null,
                'view_url' => route('project-progress.monitoring-tool.view', $report),
                'download_url' => route('project-progress.monitoring-tool', $report),
                'official' => true,
            ]);
        });

        $pendingNarrativeReportIds = $viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD)
            ? $topic->narrativeReports()->visibleToResearchHead()->latestSubmittedVersion()->where('review_status', ProjectNarrativeReport::STATUS_PENDING)->pluck('id')
            : collect();
        $topic->narrativeReports->each(function ($report) use ($viewer, $documents, $seenPaths, $pendingNarrativeReportIds): void {
            if (! $report->isSubmitted()
                || ($viewer->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) && ! $report->isAvailableToResearchHead())) {
                return;
            }

            if ($report->report_type === 'terminal') {
                foreach ($report->photos ?? [] as $index => $photo) {
                    $previewUrl = $this->terminalPosterUrl($report, $index);
                    $path = $photo['path'] ?? '';
                    if ($previewUrl === null || $seenPaths->contains($path)) {
                        continue;
                    }

                    $seenPaths->push($path);
                    $documents->push([
                        'key' => 'terminal-report-poster-'.$report->id.'-'.$index,
                        'category' => ProjectDocument::CATEGORY_MONITORING_REPORTS,
                        'title' => 'Terminal report poster',
                        'filename' => $photo['original_name'] ?? basename($path),
                        'note' => $photo['caption'] ?? null,
                        'source' => 'Terminal report · '.$report->submission_date?->format('M j, Y'),
                        'uploaded_by' => $report->submitter?->name,
                        'uploaded_at' => $report->submitted_at ?? $report->created_at,
                        'file_size' => $photo['size'] ?? Storage::disk('local')->size($path),
                        'view_url' => $previewUrl,
                        'download_url' => route('project-narrative-reports.photos.download', [$report, $index]),
                        'thumbnail_url' => $previewUrl,
                        'preview_kind' => 'image',
                        'official' => true,
                    ]);
                }
            }

            $signedCopy = $report->signedCopy();
            $sharedSignedPdf = $report->report_type === 'terminal' && $signedCopy !== null
                && $report->official_pdf_path === $signedCopy['path'];
            $hasStoredPdf = filled($report->official_pdf_path);
            if (($hasStoredPdf && ! $sharedSignedPdf && Storage::disk('local')->exists($report->official_pdf_path)
                && ! $seenPaths->contains($report->official_pdf_path))
                || (! $hasStoredPdf && $report->report_type === 'progress')) {
                if ($hasStoredPdf) {
                    $seenPaths->push($report->official_pdf_path);
                }
                $documents->push([
                    'key' => 'narrative-report-'.$report->id,
                    'needs_attention' => $pendingNarrativeReportIds->contains($report->id),
                    'category' => ProjectDocument::CATEGORY_MONITORING_REPORTS,
                    'title' => $report->report_label,
                    'filename' => $report->official_pdf_filename ?: 'project-report-'.$report->id.'.pdf',
                    'note' => null,
                    'source' => $report->submission_date?->format('M j, Y'),
                    'uploaded_by' => $report->submitter?->name,
                    'uploaded_at' => $report->submitted_at ?? $report->created_at,
                    'file_size' => $hasStoredPdf ? $report->official_pdf_size : null,
                    'view_url' => route('project-narrative-reports.view', $report),
                    'download_url' => route('project-narrative-reports.download', $report),
                    'official' => true,
                ]);
            }

            if ($signedCopy === null
                || ! Storage::disk('local')->exists($signedCopy['path'])
                || $seenPaths->contains($signedCopy['path'])) {
                return;
            }

            $seenPaths->push($signedCopy['path']);
            $documents->push([
                'key' => 'signed-narrative-report-'.$report->id,
                'category' => ProjectDocument::CATEGORY_SIGNED_PAPERS,
                'title' => $report->report_label.' — signed copy',
                'filename' => $signedCopy['original_filename'],
                'note' => null,
                'source' => 'Project reporting',
                'uploaded_by' => $report->reviewer?->name,
                'uploaded_at' => filled($signedCopy['uploaded_at'] ?? null) ? Carbon::parse($signedCopy['uploaded_at']) : $report->updated_at,
                'file_size' => $signedCopy['size'] ?? null,
                'view_url' => null,
                'download_url' => route('project-narrative-reports.signed-copy.download', $report),
                'official' => true,
            ]);
        });
    }

    private function categoryDescription(string $category): string
    {
        return match ($category) {
            ProjectDocument::CATEGORY_PROPOSAL_PAPERS => 'Submitted proposal papers across versions.',
            ProjectDocument::CATEGORY_ASSESSMENT_FORMS => 'Submitted GAD checklists and screening forms.',
            ProjectDocument::CATEGORY_SIGNED_PAPERS => 'Signed proposal documents and signed Terminal Reports.',
            ProjectDocument::CATEGORY_REVIEWS_RESPONSES => 'Assessments, evaluations, and comment-response papers.',
            ProjectDocument::CATEGORY_NOTICE_TO_PROCEED => 'The project’s official authority to begin.',
            ProjectDocument::CATEGORY_MONITORING_REPORTS => 'Monitoring Tools, Progress Reports, and terminal reports, with their project posters.',
            ProjectDocument::CATEGORY_SUPPORTING_FILES => 'References and attachments kept with the project.',
            ProjectDocument::CATEGORY_ACCOMPLISHMENT_EVIDENCE => 'Proof submitted with faculty reports and college quarterly accomplishment activities.',
            ProjectDocument::CATEGORY_FINAL_DELIVERABLES => 'Final reports and manuscripts for project closeout.',
            default => 'Additional PDFs kept for the project record.',
        };
    }
}
