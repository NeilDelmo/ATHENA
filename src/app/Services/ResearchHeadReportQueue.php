<?php

namespace App\Services;

use App\Models\ProjectDocument;
use App\Models\ProjectNarrativeReport;
use App\Models\ProjectProgressReport;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ResearchHeadReportQueue
{
    public const TYPES = ['quarterly' => 'Quarterly monitoring', 'progress' => 'Progress report', 'terminal' => 'Terminal report', 'final' => 'Final deliverables'];

    public const STATUSES = ['pending' => 'Awaiting review', 'revision_requested' => 'Corrections requested', 'reviewed' => 'Reviewed'];

    public function query(string $type = '', string $status = '', string $search = ''): Builder
    {
        $quarterly = ProjectProgressReport::submitted()->visibleToResearchHead()
            ->whereHas('topic', fn ($query) => $query->withIssuedNotice())
            ->latestSubmittedVersion()
            ->join('topics', 'topics.id', '=', 'project_progress_reports.topic_id')
            ->join('users', 'users.id', '=', 'topics.user_id')
            ->selectRaw("project_progress_reports.id, topics.id as topic_id, topics.title, users.name as faculty_name, 'quarterly' as report_type, project_progress_reports.review_status, COALESCE(project_progress_reports.forwarded_at, project_progress_reports.submitted_at, project_progress_reports.created_at) as received_at, project_progress_reports.reporting_date as report_date, NULL as deliverable_type");

        $narratives = ProjectNarrativeReport::submitted()->visibleToResearchHead()
            ->whereIn('report_type', ['progress', 'terminal'])
            ->whereHas('topic', fn ($query) => $query->withIssuedNotice())
            ->latestSubmittedVersion()
            ->join('topics', 'topics.id', '=', 'project_narrative_reports.topic_id')
            ->join('users', 'users.id', '=', 'topics.user_id')
            ->selectRaw('project_narrative_reports.id, topics.id as topic_id, topics.title, users.name as faculty_name, project_narrative_reports.report_type, project_narrative_reports.review_status, COALESCE(project_narrative_reports.forwarded_at, project_narrative_reports.submitted_at, project_narrative_reports.created_at) as received_at, project_narrative_reports.submission_date as report_date, NULL as deliverable_type');

        $final = ProjectDocument::query()->latestFinalDeliverables()
            ->whereHas('topic', fn ($query) => $query->withIssuedNotice())
            ->whereIn('project_documents.review_status', [ProjectDocument::REVIEW_HEAD, ProjectDocument::REVIEW_ACCEPTED, ProjectDocument::REVIEW_CORRECTIONS])
            ->join('topics', 'topics.id', '=', 'project_documents.topic_id')
            ->join('users', 'users.id', '=', 'topics.user_id')
            ->selectRaw("project_documents.id, topics.id as topic_id, topics.title, users.name as faculty_name, 'final' as report_type,
                CASE project_documents.review_status WHEN ? THEN 'pending' WHEN ? THEN 'reviewed' ELSE 'revision_requested' END as review_status,
                COALESCE(project_documents.secretary_reviewed_at, project_documents.created_at) as received_at,
                project_documents.created_at as report_date, project_documents.deliverable_type",
                [ProjectDocument::REVIEW_HEAD, ProjectDocument::REVIEW_ACCEPTED]);

        return DB::query()->fromSub($quarterly->toBase()->unionAll($narratives->toBase())->unionAll($final->toBase()), 'reports')
            ->when($type !== '', fn (Builder $query) => $query->where('report_type', $type))
            ->when($status !== '', fn (Builder $query) => $query->where('review_status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                $query->where('title', 'like', "%{$search}%")->orWhere('faculty_name', 'like', "%{$search}%");
            }));
    }

    public function pendingCount(): int
    {
        return $this->query(status: 'pending')->count();
    }
}
