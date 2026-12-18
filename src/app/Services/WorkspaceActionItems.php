<?php

namespace App\Services;

use App\Models\ProjectNarrativeReport;
use App\Models\ProjectProgressReport;
use App\Models\ProposalDraft;
use App\Models\ProposalDraftMember;
use App\Models\ProposalInvitationEmail;
use App\Models\ProposalVersionFile;
use App\Models\TopicProposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Gate;

class WorkspaceActionItems
{
    /** @return list<array{key: string, label: string, title: string, url: string}> */
    public function for(User $user): array
    {
        $items = [];
        $workspace = $user->activeWorkspace();

        if ($workspace === User::WORKSPACE_FACULTY) {
            foreach (ProposalDraftMember::query()->whereBelongsTo($user)->whereNull('accepted_at')
                ->whereHas('draft', fn (Builder $query): Builder => $query->where('status', ProposalDraft::STATUS_DRAFT))
                ->with('draft')->oldest()->get() as $membership) {
                if (Gate::forUser($user)->allows('accept', $membership)) {
                    $items[] = $this->item('invitation:'.$membership->id, 'Review project staff invitation', $membership->draft->project_title, route('notifications.proposal-invitations.show', $membership));
                }
            }
            $submittedInvitations = ProposalInvitationEmail::query()->whereNull('draft_member_id')
                ->whereHas('collaborator', fn (Builder $query): Builder => $query->whereNull('accepted_at')->invitedUser($user))
                ->with('collaborator.topic:id,title')->oldest('id')->get()->unique('topic_collaborator_id');
            foreach ($submittedInvitations as $invitation) {
                $items[] = $this->item('invitation:'.$invitation->id, 'Review project staff invitation', $invitation->collaborator->topic->title, route('notifications.proposal-invitations.show', $invitation->id));
            }
            $topics = TopicProposal::query()->whereBelongsTo($user)
                ->whereIn('status', ['revision_requested', TopicProposal::STATUS_READY_FOR_SIGNATURE])
                ->oldest('status_started_at')->get();
            $topics->where('status', TopicProposal::STATUS_READY_FOR_SIGNATURE)->loadMissing(['latestVersion.files', 'reviews']);
            $signatures = app(ProposalSignatureWorkflow::class);
            foreach ($topics as $topic) {
                if ($topic->status === 'revision_requested') {
                    $items[] = $this->item('proposal:'.$topic->id, 'Address proposal revisions', $topic->title, route('faculty.topics.revision', $topic));
                } elseif ($topic->latestVersion && $signatures->hasApprovedAssessments($topic->latestVersion)
                    && $signatures->clearedPapers($topic, $topic->latestVersion)->isNotEmpty()
                    && ! $signatures->isComplete($topic->latestVersion)) {
                    $items[] = $this->item('proposal:'.$topic->id, 'Collect signatures on the cleared papers', $topic->title, route('topics.show', $topic).'#papers-for-signing');
                }
            }
        }

        if ($workspace === User::WORKSPACE_RESEARCH_HEAD) {
            $topics = TopicProposal::query()->whereIn('status', ['pending', 'resubmitted', 'expert_review', 'for_final_decision', TopicProposal::STATUS_GAD_REVIEW, TopicProposal::STATUS_READY_FOR_SIGNATURE])
                ->with(['latestVersion' => fn (HasOne $relation): HasOne => $relation->select(
                    $relation->getRelated()->qualifyColumns(['id', 'topic_id']),
                )])->oldest('status_started_at')->get(['id', 'title', 'status']);
            $topics->where('status', TopicProposal::STATUS_READY_FOR_SIGNATURE)->loadMissing('latestVersion.files');
            foreach ($topics as $topic) {
                if ($topic->latestVersion === null || ($topic->status === TopicProposal::STATUS_READY_FOR_SIGNATURE && ! app(ProposalSignatureWorkflow::class)->isComplete($topic->latestVersion))) {
                    continue;
                }
                $label = match ($topic->status) {
                    TopicProposal::STATUS_GAD_REVIEW => 'Record or review assessment results',
                    TopicProposal::STATUS_READY_FOR_SIGNATURE => 'Review completed signed papers',
                    default => 'Review submitted proposal',
                };
                $items[] = $this->item('proposal:'.$topic->id, $label, $topic->title, route('topics.show', $topic).'#proposal-review');
            }
        }

        if ($workspace === User::WORKSPACE_RESEARCH_SECRETARY) {
            $topics = TopicProposal::query()->where(function (Builder $query) use ($user): void {
                $query->accessibleForDocumentRelease($user)->awaitingDocumentRelease();
                $query->orWhere(fn (Builder $lrec): Builder => $lrec->forLrecCollege($user->college)
                    ->whereIn('status', [TopicProposal::STATUS_LREC_QUEUED, TopicProposal::STATUS_LREC_REVIEW]));
            })->withProjectCollege()->with('user')->oldest('status_started_at')->get();
            foreach ($topics as $topic) {
                [$label, $anchor] = match (true) {
                    Gate::forUser($user)->allows('startLrecReview', $topic) => ['Start the queued LREC review', '#proposal-review'],
                    Gate::forUser($user)->allows('recordLrecFeedback', $topic) => ['Record LREC feedback', '#proposal-review'],
                    Gate::forUser($user)->allows('manageNoticeToProceed', $topic) => ['Verify signed papers and prepare the Notice to Proceed', '#notice-to-proceed'],
                    default => [null, null],
                };
                if ($label !== null) {
                    $items[] = $this->item('proposal:'.$topic->id, $label, $topic->title, route('topics.show', $topic).$anchor);
                }
            }
        }

        if (in_array($workspace, [User::WORKSPACE_FACULTY_RESEARCHER, User::WORKSPACE_RESEARCH_HEAD, User::WORKSPACE_RESEARCH_SECRETARY], true)) {
            foreach ([ProjectProgressReport::class, ProjectNarrativeReport::class] as $model) {
                $query = $model::query()->whereHas('topic', fn (Builder $topic): Builder => $topic->monitoringAvailable())
                    ->where(fn (Builder $report): Builder => $report->where('submission_status', 'prepared')->orWhereIn('review_status', ['pending', 'revision_requested']))
                    ->with('topic:id,title')->oldest();
                $query->select(['id', 'topic_id', 'reporting_date', 'submission_status', 'review_stage', 'review_status']);
                if ($model === ProjectNarrativeReport::class) {
                    $query->addSelect('report_type');
                } else {
                    $query->addSelect('supersedes_report_id');
                }
                $query->latestSubmittedVersion();
                if ($workspace === User::WORKSPACE_FACULTY_RESEARCHER) {
                    $query->whereHas('topic', fn (Builder $topic): Builder => $topic->whereBelongsTo($user));
                } elseif ($workspace === User::WORKSPACE_RESEARCH_SECRETARY) {
                    $query->whereHas('topic', fn (Builder $topic): Builder => $topic->forImplementationReportReview($user));
                }

                foreach ($query->get() as $report) {
                    $label = match (true) {
                        $workspace === User::WORKSPACE_FACULTY_RESEARCHER && $report->isPrepared() => 'Review and submit prepared report',
                        $workspace === User::WORKSPACE_FACULTY_RESEARCHER && $report->review_status === 'revision_requested' => 'Correct the returned report',
                        $workspace === User::WORKSPACE_RESEARCH_SECRETARY && $report->isAwaitingSecretaryReview() => 'Check report before forwarding',
                        $workspace === User::WORKSPACE_RESEARCH_HEAD && $report->isSubmitted() && $report->review_status === 'pending' && $report->isAvailableToResearchHead() => 'Review the submitted report',
                        default => null,
                    };
                    if ($label === null) {
                        continue;
                    }
                    $isMonitoring = $report instanceof ProjectProgressReport;
                    $parameters = ['topic' => $report->topic_id, 'reporting_date' => $report->reporting_date?->toDateString()];
                    if ($isMonitoring && ($report->supersedes_report_id || $report->review_status === 'revision_requested')) {
                        $parameters['revise_monitoring_report'] = $report->supersedes_report_id ?? $report->id;
                    }
                    if (! $isMonitoring) {
                        $parameters['report_type'] = $report->report_type;
                    }
                    $url = $workspace === User::WORKSPACE_FACULTY_RESEARCHER
                        ? route($isMonitoring ? 'project-progress.create' : 'project-narrative-reports.create', $parameters)
                        : ($isMonitoring
                            ? route('topics.show', $report->topic_id).'#monitoring-tool-'.$report->id
                            : route('project-narrative-reports.show', $report));
                    $items[] = $this->item(($isMonitoring ? 'monitoring:' : 'narrative:').$report->id, $label, $report->topic->title.' · '.($isMonitoring ? 'Monitoring Tool' : $report->report_label), $url);
                }
            }
        }

        if (in_array($workspace, [User::WORKSPACE_FACULTY_RESEARCHER, User::WORKSPACE_RESEARCH_HEAD], true)) {
            $topics = TopicProposal::query()->monitoringAvailable()
                ->when($workspace === User::WORKSPACE_FACULTY_RESEARCHER, fn (Builder $query): Builder => $query->whereBelongsTo($user))
                ->with([
                    'latestVersion' => fn (HasOne $relation): HasOne => $relation->select(
                        $relation->getRelated()->qualifyColumns(['id', 'topic_id']),
                    ),
                    'latestVersion.files' => fn (HasMany $query): HasMany => $query->where('document_type', ProposalVersionFile::TYPE_WORK_PLAN)
                        ->select('id', 'proposal_version_id', 'document_type', 'source_data'),
                    'progressReports' => fn (HasMany $query): HasMany => $query->select('id', 'topic_id', 'reporting_date', 'period_start', 'version_number', 'submission_status', 'work_plan'),
                ])->oldest()->get([
                    'id', 'title', 'status', 'project_status', 'notice_to_proceed_issued_at',
                    'notice_to_proceed_data', 'estimated_duration_months', 'created_at',
                ]);
            foreach ($topics as $topic) {
                foreach (app(ApprovedWorkPlanMonitoringService::class)->overdueActivities($topic) as $activity) {
                    $items[] = $this->item('overdue:'.$topic->id.':'.$activity['source_work_plan_index'].':'.$activity['target_completion_date'],
                        $workspace === User::WORKSPACE_RESEARCH_HEAD ? 'Review overdue Work Plan target' : 'Address overdue Work Plan target',
                        $topic->title.' · '.$activity['objective'], route('topics.show', $topic).'#project-monitoring');
                }
            }
        }

        return $items;
    }

    /** @return array{key: string, label: string, title: string, url: string} */
    private function item(string $key, string $label, string $title, string $url): array
    {
        return compact('key', 'label', 'title', 'url');
    }
}
