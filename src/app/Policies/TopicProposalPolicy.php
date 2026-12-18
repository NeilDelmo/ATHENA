<?php

namespace App\Policies;

use App\Models\ProposalVersion;
use App\Models\TopicProposal;
use App\Models\User;

class TopicProposalPolicy
{
    public function uploadSupportingFiles(User $user, TopicProposal $topic): bool
    {
        if ($user->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD)) {
            return $topic->hasIssuedNoticeToProceed();
        }

        return $topic->user_id === $user->id
            && $user->isUsingWorkspace([User::WORKSPACE_FACULTY, User::WORKSPACE_FACULTY_RESEARCHER])
            && $this->view($user, $topic);
    }

    public function submitFinalDeliverables(User $user, TopicProposal $topic): bool
    {
        return $topic->hasIssuedNoticeToProceed()
            && $topic->user_id === $user->id
            && $user->isUsingWorkspace(User::WORKSPACE_FACULTY_RESEARCHER);
    }

    public function reviewFinalDeliverables(User $user, TopicProposal $topic): bool
    {
        return $topic->hasIssuedNoticeToProceed() && $topic->user_id !== $user->id
            && ($this->viewAny($user) || $topic->canReviewImplementationReports($user));
    }

    public function updatePackage(User $user, TopicProposal $topicProposal): bool
    {
        return $user->isUsingWorkspace(User::WORKSPACE_FACULTY)
            && $topicProposal->user_id === $user->id
            && $topicProposal->canUpdateBeforeReview();
    }

    public function fillInitialScreeningForm(User $user, TopicProposal $topicProposal, ProposalVersion $version): bool
    {
        return $user->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD)
            && $version->topic_id === $topicProposal->id
            && $topicProposal->latestVersion()->whereKey($version->id)->exists()
            && in_array($topicProposal->status, ['pending', 'resubmitted', 'expert_review', 'for_final_decision', TopicProposal::STATUS_GAD_REVIEW, TopicProposal::STATUS_LREC_REVIEW], true);
    }

    public function viewAny(User $user): bool
    {
        return $user->isUsingWorkspace('research_head');
    }

    public function view(User $user, TopicProposal $topicProposal): bool
    {
        if ($user->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD)) {
            return true;
        }

        if ($topicProposal->hasIssuedNoticeToProceed() && $topicProposal->canReviewImplementationReports($user)) {
            return true;
        }

        if ($this->viewLrecProposal($user, $topicProposal)) {
            return true;
        }

        if ($this->viewSigningDocuments($user, $topicProposal)) {
            return true;
        }

        if (! $topicProposal->isAccessibleTo($user)) {
            return false;
        }

        return $user->isUsingWorkspace(User::WORKSPACE_FACULTY)
            || ($user->isUsingWorkspace(User::WORKSPACE_FACULTY_RESEARCHER)
                && $topicProposal->isVisibleInResearcherWorkspace());
    }

    public function generateCommentResponseForm(User $user, TopicProposal $topicProposal): bool
    {
        if ($this->viewLrecProposal($user, $topicProposal) || $this->viewSigningDocuments($user, $topicProposal)) {
            return true;
        }

        return $this->view($user, $topicProposal)
            && ($user->isUsingWorkspace(User::WORKSPACE_RESEARCH_HEAD) || $topicProposal->user_id === $user->id);
    }

    public function recordLrecFeedback(User $user, TopicProposal $topicProposal): bool
    {
        return $this->viewLrecProposal($user, $topicProposal)
            && $topicProposal->status === TopicProposal::STATUS_LREC_REVIEW;
    }

    public function downloadSigningPapers(User $user, TopicProposal $topicProposal): bool
    {
        return $topicProposal->status === TopicProposal::STATUS_READY_FOR_SIGNATURE
            && $topicProposal->notice_to_proceed_issued_at === null
            && $user->isUsingWorkspace(User::WORKSPACE_FACULTY)
            && $topicProposal->isAccessibleTo($user);
    }

    public function viewSigningDocuments(User $user, TopicProposal $topicProposal): bool
    {
        return in_array($topicProposal->status, [TopicProposal::STATUS_READY_FOR_SIGNATURE, 'approved'], true)
            && $topicProposal->isAccessibleForDocumentRelease($user);
    }

    public function manageNoticeToProceed(User $user, TopicProposal $topicProposal): bool
    {
        return $user->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY)
            && $this->viewSigningDocuments($user, $topicProposal)
            && ! $topicProposal->hasIssuedNoticeToProceed()
            && ! $topicProposal->isCompletedProject();
    }

    public function startLrecReview(User $user, TopicProposal $topicProposal): bool
    {
        return $this->viewLrecProposal($user, $topicProposal)
            && $topicProposal->status === TopicProposal::STATUS_LREC_QUEUED;
    }

    public function viewLrecProposal(User $user, TopicProposal $topicProposal): bool
    {
        return $user->isUsingWorkspace(User::WORKSPACE_RESEARCH_SECRETARY)
            && $topicProposal->belongsToCollege($user->college)
            && $topicProposal->review_stage === 'lrec'
            && in_array($topicProposal->status, TopicProposal::LREC_COLLEGE_STATUSES, true);
    }
}
