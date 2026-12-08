<?php

use App\Models\ProposalVersion;
use App\Models\ProposalVersionFile;
use App\Models\ResearchCall;
use App\Models\TopicProposal;
use App\Models\User;
use App\Notifications\ProposalActivityNotification;
use App\Services\ProposalSignatureWorkflow;
use App\Support\InitialScreeningSubmissionOrder;
use App\Support\ProposalPaperCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();

    Role::firstOrCreate(['name' => 'faculty']);
    Role::firstOrCreate(['name' => 'research_head']);

    $this->researchHead = User::factory()->create();
    $this->researchHead->assignRole('research_head');
    $this->faculty = User::factory()->create([
        'name' => 'Dr. Elena Santos',
        'email' => 'elena.santos@g.batstate-u.edu.ph',
    ]);
    $this->faculty->assignRole('faculty');
    $this->researchCall = ResearchCall::create([
        'title' => 'Sustainable Communities Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subMonth(),
        'closes_at' => now()->addMonth(),
        'status' => 'open',
    ]);
});

test('research heads can view every initial proposal submission and revision', function () {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Community Flood Resilience',
        'estimated_budget' => 35000,
        'estimated_duration_months' => 12,
        'status' => 'resubmitted',
    ]);

    $initialSubmission = createProposalSubmission($topic, $this->faculty, [
        'version_number' => 1,
        'submission_type' => 'initial',
        'title' => 'Community Flood Resilience',
    ]);
    $revision = createProposalSubmission($topic, $this->faculty, [
        'version_number' => 2,
        'submission_type' => 'revision',
        'title' => 'Community Flood Resilience',
        'change_summary' => 'Expanded the implementation schedule and revised the budget.',
    ]);

    $initialSubmission->files()->create([
        'document_type' => 'detailed_proposal',
        'position' => 0,
        'file_path' => 'packages/proposal-v1.pdf',
        'original_filename' => 'proposal-v1.pdf',
        'file_size' => 100,
        'is_carried_forward' => false,
    ]);
    foreach (['detailed_proposal', 'work_plan'] as $position => $documentType) {
        $revision->files()->create([
            'document_type' => $documentType,
            'position' => $position,
            'file_path' => "packages/{$documentType}-v2.pdf",
            'original_filename' => "{$documentType}-v2.pdf",
            'file_size' => 100,
            'is_carried_forward' => false,
        ]);
    }
    $this->researchHead->notify(new ProposalActivityNotification(
        title: 'Proposal revision submitted',
        message: 'A revised proposal is ready for review.',
        url: route('topics.show', $topic),
        topicId: $topic->id,
        workspace: User::WORKSPACE_RESEARCH_HEAD,
        sidebarArea: ProposalActivityNotification::SIDEBAR_AREA_PROPOSAL_SUBMISSIONS,
    ));

    $response = $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('Proposal reviews')
        ->assertDontSee('Manage signatory names')
        ->assertSee('Active proposal queue')
        ->assertSee('All active review stages')
        ->assertSee('Final signing')
        ->assertDontSee('value="approved"', false)
        ->assertDontSee('value="rejected"', false)
        ->assertSee('data-proposal-status-label="New revision"', false)
        ->assertSee('data-proposal-history-status-label="New revision"', false)
        ->assertSee('New submissions are marked in red.')
        ->assertSee('data-proposal-state="new"', false)
        ->assertSee('Revised submission · Version 2')
        ->assertSee('Review: Community Flood Resilience')
        ->assertDontSee('Open for review')
        ->assertSee('inline-flex min-h-11 w-48 whitespace-nowrap', false)
        ->assertSee('Submission history')
        ->assertSee('Initial submission')
        ->assertSee('Revision')
        ->assertSee('Version 1')
        ->assertSee('Version 2')
        ->assertSee('Expanded the implementation schedule and revised the budget.')
        ->assertSee('Dr. Elena Santos')
        ->assertSee('Sustainable Communities Research Call')
        ->assertSee('1 document')
        ->assertSee('2 documents')
        ->assertSee(route('topics.show', $topic).'#version-history', false)
        ->assertSeeInOrder([
            'aria-label="Overview"',
            'aria-label="Dashboard"',
            'aria-label="Calendar"',
            'aria-label="Research workflow"',
            'aria-label="Research calls"',
            'aria-label="Received submissions"',
            'aria-label="Proposal reviews"',
            'aria-label="Report reviews"',
            'aria-label="Projects"',
            'aria-label="Research projects"',
            'aria-label="Completed projects"',
            'aria-label="Planning &amp; reports"',
            'aria-label="Research targets"',
            'aria-label="College reports"',
            'aria-label="RMS quarterly reports"',
            'aria-label="Analytics"',
            'aria-label="Resources"',
            'aria-label="User directory"',
            'aria-label="Research manual"',
            'aria-label="Signatories"',
        ], false)
        ->assertDontSee('Similarity Checks')
        ->assertDontSee('aria-label="Templates"', false)
        ->assertDontSee('aria-label="Knowledge base"', false)
        ->assertDontSee('aria-label="Administration"', false)
        ->assertDontSee('aria-label="Proposal Templates"', false)
        ->assertDontSee('aria-label="Athena Knowledge"', false);

    if (getenv('ATHENA_EXPORT_PROPOSAL_CONSISTENCY') === '1') {
        $directory = storage_path('framework/testing');
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($directory.'/proposal-consistency-review.html', $response->getContent());
    }
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//dl[@data-submission-summary]/div')->length)->toBe(5)
        ->and($xpath->query('//*[@data-proposal-queue-layout="rows"]//article')->length)->toBe(1)
        ->and($xpath->query('//details[@data-submission-history and not(@open)]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//article')->length)->toBe(2)
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//details[not(@open)]')->length)->toBe(2)
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//summary[contains(@class, "list-none")]')->length)->toBe(2)
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//a[contains(@href, "#version-history")]')->length)->toBe(2);
    expect($xpath->query('//*[@data-proposal-queue-layout="rows"]//*[@data-document-file-icon and @aria-hidden="true"]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//*[@data-document-file-icon and @aria-hidden="true"]')->length)->toBe(2);

    $review = $topic->reviews()->create([
        'reviewer_id' => $this->researchHead->id,
        'decision' => 'revision_requested',
    ]);
    $returnedFile = $revision->files()->where('document_type', 'work_plan')->first();
    $review->fileRevisions()->create([
        'proposal_version_file_id' => $initialSubmission->files()->first()->id,
        'resolved_by_version_file_id' => $returnedFile->id,
        'document_type' => 'work_plan',
        'original_filename' => 'work-plan-v1.pdf',
        'resolution_type' => 'file_revised',
        'resolved_at' => now(),
        'faculty_response' => 'Updated the schedule as requested.',
    ]);

    $page = $this->get(route('topics.show', $topic));
    $page->assertOk()
        ->assertSeeInOrder([
            'Review submitted papers',
            'Papers returned for review',
            'Updated the schedule as requested.',
            'Show other submitted papers',
            'Record the Research Head decision',
        ])
        ->assertSee('form="research-head-decision-form"', false);
    $document = new DOMDocument;
    @$document->loadHTML($page->getContent());
    $xpath = new DOMXPath($document);
    $otherPapers = $xpath->query('//*[@id="proposal-review-tab"]//*[@data-other-submitted-papers]');
    expect($otherPapers->length)->toBeGreaterThanOrEqual(1)
        ->and($xpath->query('./div[@x-cloak]', $otherPapers->item(0))->length)->toBe(1);

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('Needs review')
        ->assertSee('data-proposal-status-label="Needs review"', false)
        ->assertSee('data-proposal-history-status-label="Needs review"', false)
        ->assertSee('data-proposal-state="opened"', false)
        ->assertDontSee('data-proposal-status-label="New revision"', false);
});

test('one shared workflow reference explains queue labels while review keeps proposal progress', function (string $status, string $reviewStage, bool $gadPassed, string $label, string $routeStage) {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Queue Workflow Reference',
        'status' => $status,
        'review_stage' => $reviewStage,
    ]);
    $version = createProposalSubmission($topic, $this->faculty, [
        'submission_type' => $status === 'resubmitted' ? 'revision' : 'initial',
    ]);

    if ($gadPassed) {
        $gadChecklist = $version->files()->create([
            'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
            'position' => 1,
            'file_path' => 'packages/workflow-gad-checklist.pdf',
            'original_filename' => 'workflow-gad-checklist.pdf',
            'file_size' => 100,
            'is_carried_forward' => false,
        ]);
        $version->files()->create([
            'source_version_file_id' => $gadChecklist->id,
            'document_type' => ProposalVersionFile::TYPE_HEAD_UPLOAD,
            'position' => 90,
            'file_path' => 'head-uploads/workflow-gad-assessment.pdf',
            'original_filename' => 'workflow-gad-assessment.pdf',
            'file_size' => 100,
            'is_carried_forward' => false,
            'source_data' => [
                'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT,
                'target_document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
                'gad_outcome' => 'passed',
                'gad_signature_confirmed' => true,
            ],
        ]);
    }

    $response = $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('The named reviewer requested corrections.')
        ->assertSee('The faculty must revise and resubmit to that same stage.');

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    $workflow = $xpath->query('//*[@data-workflow-reference]');
    $toggle = $xpath->query('//button[@data-submission-workflow-toggle and @aria-controls="submission-workflow-guide" and @aria-expanded="false"]');

    expect($toggle->length)->toBe(1)
        ->and($workflow->length)->toBe(1)
        ->and($xpath->query('.//*[@data-route-step]', $workflow->item(0))->length)->toBe(5)
        ->and($xpath->query('.//*[@aria-current="step"]', $workflow->item(0))->length)->toBe(0)
        ->and($xpath->query('.//*[@data-workflow-label-key]/div', $workflow->item(0))->length)->toBe(6)
        ->and($workflow->item(0)->parentNode->hasAttribute('x-cloak'))->toBeTrue()
        ->and($xpath->query('//table[@data-proposal-queue-layout]//*[@data-proposal-route]')->length)->toBe(0)
        ->and($xpath->query('//span[@data-proposal-status-label="'.$label.'"]')->length)->toBe(1)
        ->and($xpath->query('//button[@data-proposal-status-label]')->length)->toBe(0)
        ->and($topic->fresh()->research_head_viewed_version_id)->toBeNull();

    $reviewDocument = new DOMDocument;
    @$reviewDocument->loadHTML(view('components.proposal-workflow', ['topic' => $topic->fresh(), 'version' => $version->fresh(), 'id' => 'review-test-workflow'])->render());
    $reviewXpath = new DOMXPath($reviewDocument);

    expect($reviewXpath->query('//*[@data-current-route-stage="'.$routeStage.'"]')->length)->toBe(1)
        ->and($reviewXpath->query('//*[@aria-current="step"]')->length)->toBe(1);

    if ($status === 'revision_requested') {
        expect($reviewXpath->query('//*[@aria-current="step" and @data-route-state="revision-requested"]')->length)->toBe(1);
    }
})->with([
    'unopened initial package' => ['pending', 'initial', false, 'New submission', 'research-head-review'],
    'unopened faculty revision' => ['resubmitted', 'initial', false, 'New revision', 'research-head-review'],
    'review decision pending' => ['expert_review', 'initial', false, 'Needs review', 'research-head-review'],
    'GAD assessment' => ['gad_review', 'gad', false, 'GAD assessment', 'gad-office-review'],
    'co-evaluator review after GAD passes' => ['gad_review', 'gad', true, 'Co-evaluator review', 'co-evaluator-review'],
    'awaiting presentation' => ['lrec_queued', 'lrec', true, 'Awaiting LREC presentation', 'lrec-review'],
    'LREC committee review' => ['lrec_review', 'lrec', true, 'LREC review', 'lrec-review'],
    'Research Head corrections' => ['revision_requested', 'initial', false, 'Research Head revision requested', 'research-head-review'],
    'GAD corrections' => ['revision_requested', 'gad', false, 'GAD revision requested', 'gad-office-review'],
    'co-evaluator corrections' => ['revision_requested', 'gad', true, 'Co-evaluator revision requested', 'co-evaluator-review'],
    'LREC corrections' => ['revision_requested', 'lrec', true, 'LREC revision requested', 'lrec-review'],
    'final signing' => ['ready_for_signature', 'lrec', true, 'Final signing', 'signing-and-release'],
]);

test('submission history stays expanded when filtering or navigating history pages', function (array $query) {
    $response = $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index', $query))
        ->assertOk();

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);

    expect($xpath->query('//details[@data-submission-history and @open]')->length)->toBe(1);
})->with([
    'search' => [['search' => 'Mangrove']],
    'package type' => [['type' => 'revision']],
    'review stage' => [['status' => 'pending']],
    'next history page' => [['page' => 2]],
    'return to first history page' => [['page' => 1]],
]);

test('an unopened initial package becomes needs review after the Research Head opens it', function () {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'New Mangrove Study',
        'status' => 'pending',
    ]);
    $version = createProposalSubmission($topic, $this->faculty);

    $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('data-proposal-status-label="New submission"', false)
        ->assertSee('data-proposal-state="new"', false)
        ->assertDontSee('Under expert review')
        ->assertDontSee('Awaiting decision')
        ->assertDontSee('GAD and central evaluation');

    $this->get(route('topics.show', $topic))->assertOk();

    expect($topic->fresh()->research_head_viewed_version_id)->toBe($version->id);

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('Needs review')
        ->assertSee('data-proposal-status-label="Needs review"', false)
        ->assertSee('data-proposal-state="opened"', false)
        ->assertDontSee('data-proposal-status-label="New submission"', false);
});

test('proposal submissions can be searched and filtered by type and status', function () {
    $initialTopic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Initial Coastal Survey',
        'status' => 'pending',
    ]);
    createProposalSubmission($initialTopic, $this->faculty, [
        'version_number' => 1,
        'submission_type' => 'initial',
        'title' => 'Initial Coastal Survey',
    ]);

    $revisedTopic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Revised Mangrove Mapping',
        'status' => 'resubmitted',
    ]);
    createProposalSubmission($revisedTopic, $this->faculty, [
        'version_number' => 2,
        'submission_type' => 'revision',
        'title' => 'Revised Mangrove Mapping',
    ]);

    $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index', [
            'search' => 'Mangrove',
            'type' => 'revision',
            'status' => 'resubmitted',
        ]))
        ->assertOk()
        ->assertSee('Revised Mangrove Mapping')
        ->assertSee('Revision')
        ->assertSee('data-proposal-id="'.$revisedTopic->id.'"', false)
        ->assertDontSee('data-proposal-id="'.$initialTopic->id.'"', false);
});

test('terminal outcomes stay out of the active review queue', function () {
    $monitoringTopic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Released Monitoring Project',
        'status' => 'approved',
        'project_status' => TopicProposal::PROJECT_STATUS_ONGOING,
        'notice_to_proceed_issued_at' => now(),
    ]);
    createProposalSubmission($monitoringTopic, $this->faculty);

    $closedTopic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Closed Proposal Record',
        'status' => 'rejected',
    ]);
    createProposalSubmission($closedTopic, $this->faculty);

    $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertDontSee('data-proposal-id="'.$monitoringTopic->id.'"', false)
        ->assertDontSee('data-proposal-id="'.$closedTopic->id.'"', false)
        ->assertSee('Project monitoring')
        ->assertSee('Closed')
        ->assertDontSee('value="approved"', false)
        ->assertDontSee('value="rejected"', false);
});

test('the queue separates GAD assessment from co-evaluator review', function () {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Sequential Initial Review',
        'status' => TopicProposal::STATUS_GAD_REVIEW,
        'review_stage' => 'gad',
    ]);
    $version = createProposalSubmission($topic, $this->faculty);
    $gadChecklist = $version->files()->create([
        'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
        'position' => 1,
        'file_path' => 'packages/gad-checklist.pdf',
        'original_filename' => 'gad-checklist.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('b', 64),
        'is_carried_forward' => false,
    ]);
    $version->files()->create([
        'document_type' => ProposalVersionFile::TYPE_INITIAL_SCREENING_FORM,
        'position' => 2,
        'file_path' => 'packages/initial-screening.pdf',
        'original_filename' => 'initial-screening.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('c', 64),
        'is_carried_forward' => false,
    ]);

    $this->actingAs($this->researchHead)
        ->get(route('research_head.proposal-submissions.index', ['status' => 'gad_assessment']))
        ->assertOk()
        ->assertSee('GAD assessment')
        ->assertSee('data-proposal-status-label="GAD assessment"', false)
        ->assertDontSee('Gender-sensitive')
        ->assertDontSee('/ 20')
        ->assertDontSee('GAD and central evaluation');

    $version->files()->create([
        'source_version_file_id' => $gadChecklist->id,
        'document_type' => ProposalVersionFile::TYPE_HEAD_UPLOAD,
        'position' => 90,
        'file_path' => 'head-uploads/completed-gad.pdf',
        'original_filename' => 'completed-gad.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('d', 64),
        'uploaded_by' => $this->researchHead->id,
        'source_data' => [
            'target_document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
            'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT,
            'gad_score' => 9.25,
            'gad_outcome' => 'passed',
            'gad_signature_confirmed' => true,
        ],
    ]);

    $this->get(route('research_head.proposal-submissions.index', ['status' => 'co_evaluator_review']))
        ->assertOk()
        ->assertSee('Co-evaluator review')
        ->assertSee('data-proposal-status-label="Co-evaluator review"', false)
        ->assertDontSee('Gender-sensitive')
        ->assertDontSee('/ 20')
        ->assertDontSee('GAD and central evaluation');
});

test('proposal submission lists preserve GAD labels and package counts without loading paper contents', function () {
    $expectedLabels = [];
    foreach (['passed', 'commended', 'conditional_pass', 'unsigned'] as $outcome) {
        $topic = TopicProposal::create([
            'user_id' => $this->faculty->id,
            'research_call_id' => $this->researchCall->id,
            'title' => 'GAD package '.$outcome,
            'status' => TopicProposal::STATUS_GAD_REVIEW,
            'review_stage' => 'gad',
        ]);
        $version = createProposalSubmission($topic, $this->faculty, [
            'description' => str_repeat('Full proposal description. ', 500),
        ]);
        $gad = $version->files()->create([
            'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
            'file_path' => 'packages/gad.pdf',
            'original_filename' => 'gad.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
        ]);
        $version->files()->create([
            'document_type' => ProposalVersionFile::TYPE_HEAD_UPLOAD,
            'file_path' => 'packages/assessment.pdf',
            'original_filename' => 'assessment.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'source_version_file_id' => $gad->id,
            'source_data' => [
                'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT,
                'target_document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
                'gad_signature_confirmed' => $outcome !== 'unsigned',
                'gad_score' => 15,
                'gad_outcome' => $outcome === 'unsigned' ? 'passed' : $outcome,
            ],
        ]);
        $version->files()->create([
            'document_type' => ProposalVersionFile::TYPE_DETAILED_PROPOSAL,
            'file_path' => 'packages/detailed.pdf',
            'original_filename' => 'detailed.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'source_data' => ['rationale' => str_repeat('Full detailed proposal narrative. ', 10000)],
        ]);
        $expectedLabels[$topic->id] = in_array($outcome, ['passed', 'commended'], true) ? 'Co-evaluator review' : 'GAD assessment';
    }
    $this->actingAs($this->researchHead);

    foreach (['research_head.proposal-submissions.index', 'research_head.received-submissions.index'] as $route) {
        $response = $this->get(route($route))->assertOk()->assertSee('2 documents');
        $topics = $response->viewData('submissions')->map(function (ProposalVersion $submission): TopicProposal {
            expect($submission->package_files_count)->toBe(2);

            return $submission->topic;
        });
        if ($route === 'research_head.proposal-submissions.index') {
            $topics = $topics->merge($response->viewData('activeProposals')->items());
        }

        foreach ($topics as $topic) {
            $version = $topic->latestVersion;
            expect($version->getAttributes())->not->toHaveKey('description')
                ->and($version->files->pluck('document_type')->all())->toEqualCanonicalizing([
                    ProposalVersionFile::TYPE_GAD_CHECKLIST,
                    ProposalVersionFile::TYPE_HEAD_UPLOAD,
                ])
                ->and($topic->researchHeadQueueStatusLabel($version))->toBe($expectedLabels[$topic->id]);
        }
    }
});

test('proposal submissions are restricted to research heads', function () {
    $faculty = User::factory()->create();
    $faculty->assignRole('faculty');

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertRedirect(route('login'));

    $this->actingAs($faculty)
        ->get(route('research_head.proposal-submissions.index'))
        ->assertForbidden();
});

test('signing automatically requires five papers and exempts CV and expense breakdown', function (bool $sendOldSelection) {
    Process::fake();
    Notification::fake();
    Storage::fake('local');
    Role::firstOrCreate(['name' => 'research_office_secretary']);
    $staff = User::factory()->create(['college' => 'CICS']);
    $staff->assignRole('research_office_secretary');
    $this->faculty->update(['college' => 'CICS']);
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'title' => 'Fixed signature requirements',
        'status' => TopicProposal::STATUS_LREC_REVIEW,
        'review_stage' => 'lrec',
    ]);
    $version = createProposalSubmission($topic, $this->faculty);
    foreach (app(ProposalPaperCatalog::class)->all() as $paper) {
        $path = 'signature-tests/'.$paper['document_type'].'.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 original');
        $version->files()->create([
            'document_type' => $paper['document_type'], 'position' => 0,
            'file_path' => $path, 'original_filename' => basename($path),
            'mime_type' => 'application/pdf', 'file_size' => 20,
        ]);
    }
    recordApprovedProposalAssessments($version);
    $exemptFiles = $version->files()->whereIn('document_type', ['curriculum_vitae', 'expense_breakdown'])->get();
    $payload = ['status' => TopicProposal::STATUS_READY_FOR_SIGNATURE, 'lrec_clearance_confirmed' => '1'];
    if ($sendOldSelection) {
        $payload['signature_file_ids'] = $exemptFiles->pluck('id')->all();
    }
    $this->actingAs($this->researchHead)->get(route('topics.show', $topic))
        ->assertOk()->assertDontSee('name="signature_file_ids[]"', false);
    $this->patch(route('research_head.topics.updateStatus', $topic), $payload)
        ->assertSessionHasNoErrors()->assertRedirect();

    $workflow = app(ProposalSignatureWorkflow::class);
    $required = $workflow->requiredFiles($version->fresh());
    expect($required)->toHaveCount(5)
        ->and($required->pluck('document_type')->all())->not->toContain('curriculum_vitae', 'expense_breakdown')
        ->and($topic->reviews()->latest('id')->firstOrFail()->required_signature_file_ids)->toHaveCount(5);
    Notification::assertSentTo($staff, ProposalActivityNotification::class, fn (ProposalActivityNotification $notification): bool => $notification->title === 'Notice to Proceed ready to prepare');
    $this->get(route('topics.show', $topic))->assertOk()->assertDontSee('data-signed-paper-input', false);
    $signingResponse = $this->actingAs($staff)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY])->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('Upload the required signed PDFs')
        ->assertSee('Awaiting signed copy')
        ->assertSee('data-signed-count="0"', false)
        ->assertDontSee('data-signing-continue', false);

    foreach ($required as $file) {
        if (in_array($file->document_type, [ProposalVersionFile::TYPE_GAD_CHECKLIST, ProposalVersionFile::TYPE_INITIAL_SCREENING_FORM], true)) {
            $signingResponse->assertDontSee('Signed PDF for '.$file->label());
        } else {
            $signingResponse->assertSee('Signed PDF for '.$file->label());
        }
    }

    foreach ($exemptFiles as $file) {
        $this->post(route('topics.head-uploads.store', $topic), [
            'source_file_id' => $file->id, 'purpose' => 'signed',
            'review_file' => UploadedFile::fake()->create('signed.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors('source_file_id', null, 'headUpload');
    }
    foreach ($required as $index => $file) {
        $this->actingAs($this->researchHead)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])->patch(route('research_head.topics.finalizeApproval', $topic))->assertSessionHasErrors('status');
        $this->actingAs($staff)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY]);
        $this->post(route('topics.head-uploads.store', $topic), [
            'source_file_id' => $file->id, 'purpose' => 'signed',
            'review_file' => UploadedFile::fake()->create('signed-'.$index.'.pdf', 10, 'application/pdf'),
            'signed_form_manually_confirmed' => true,
        ])->assertRedirect();
        expect($workflow->isComplete($version->fresh()))->toBe($index === 4);
    }
    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('data-signed-count="3"', false)
        ->assertSee('Replace PDF')
        ->assertSee('Preview')
        ->assertSee('Signed papers ready')
        ->assertDontSee('Prepare Notice to Proceed')
        ->assertDontSee('data-signing-continue', false);
    $this->actingAs($this->researchHead)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])->patch(route('research_head.topics.finalizeApproval', $topic))
        ->assertSessionHasNoErrors()->assertRedirect(route('topics.show', $topic).'#proposal-review');
    expect($topic->fresh()->notice_to_proceed_issued_at)->toBeNull();

    $incompleteVersion = $version->fresh('files');
    $incompleteVersion->setRelation('files', $incompleteVersion->files->where('document_type', '!=', 'initial_screening_form'));
    expect($workflow->isComplete($incompleteVersion))->toBeFalse();
})->with([false, true]);

function createProposalSubmission(TopicProposal $topic, User $submitter, array $overrides = []): ProposalVersion
{
    return $topic->versions()->create(array_merge([
        'submitted_by' => $submitter->id,
        'version_number' => 1,
        'submission_type' => 'initial',
        'file_path' => 'packages/proposal.pdf',
        'original_filename' => 'proposal.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('a', 64),
        'title' => $topic->title,
        'estimated_budget' => 10000,
        'estimated_duration_months' => 12,
    ], $overrides));
}

test('GAD uploads are blocked until the Research Head clears the proposal', function () {
    Storage::fake('local');
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Research Head Clearance Gate',
        'status' => 'resubmitted',
    ]);
    $version = createProposalSubmission($topic, $this->faculty, [
        'version_number' => 2,
        'submission_type' => 'revision',
    ]);
    $gadChecklist = $version->files()->create([
        'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
        'position' => 1,
        'file_path' => 'packages/gad-checklist.pdf',
        'original_filename' => 'gad-checklist.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('b', 64),
        'is_carried_forward' => false,
    ]);

    $this->actingAs($this->researchHead)
        ->post(route('topics.head-uploads.store', $topic), [
            'source_file_id' => $gadChecklist->id,
            'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT,
            'review_file' => UploadedFile::fake()->create('completed-gad.pdf', 100, 'application/pdf'),
            'gad_signature_confirmed' => '1',
        ])
        ->assertSessionHasErrors('review_file', null, 'headUpload');

    expect($version->files()->where('document_type', ProposalVersionFile::TYPE_HEAD_UPLOAD)->count())->toBe(0);
});

test('Research Head clearance opens GAD assessment before co-evaluator review and LREC', function () {
    Notification::fake();
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Revision Before LREC',
        'status' => 'pending',
    ]);
    createProposalSubmission($topic, $this->faculty);

    $initialPage = $this->actingAs($this->researchHead)->get(route('topics.show', $topic));

    $initialPage->assertOk()
        ->assertSeeInOrder([
            'Research Head review',
            'GAD Office review',
            'Co-evaluator review',
            'LREC review',
            'Signing and release',
        ])
        ->assertSee('data-horizontal-stepper', false)
        ->assertSee('data-route-step', false)
        ->assertSee('data-visible-proposal-workflow', false)
        ->assertDontSee('data-review-workflow-toggle', false)
        ->assertDontSee("routingDocketOpen = ! routingDocketOpen; setTopicTab('details', 'proposal-details')", false)
        ->assertSee('data-route-state="in-progress"', false)
        ->assertDontSee('Researcher. Corrected proposal package and response.')
        ->assertSee('Revision requests return to the review stage that issued them.')
        ->assertDontSee('PROPOSAL ROUTING DOCKET')
        ->assertSee('value="gad_review"', false)
        ->assertSee('value="revision_requested"', false)
        ->assertSee('value="rejected"', false)
        ->assertDontSee('value="lrec_queued"', false);

    expect(substr_count($initialPage->getContent(), 'data-route-step'))->toBe(5);

    $dom = new DOMDocument;
    @$dom->loadHTML($initialPage->getContent());
    $xpath = new DOMXPath($dom);
    expect($xpath->query('//*[@id="proposal-routing-docket"]')->length)->toBe(1)
        ->and($xpath->query('//*[@id="proposal-details-tab"]//*[@id="proposal-routing-docket"]')->length)->toBe(0);

    foreach (['pending', 'expert_review', 'for_final_decision', 'resubmitted'] as $status) {
        $topic->update(['status' => $status]);
        $this->patch(route('research_head.topics.updateStatus', $topic), [
            'status' => TopicProposal::STATUS_LREC_QUEUED,
            'initial_clearance_confirmed' => '1',
        ])->assertSessionHasErrors('status');
        expect($topic->fresh()->status)->toBe($status);
    }

    $topic->update(['status' => 'revision_requested']);
    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('data-route-state="revision-requested"', false)
        ->assertSee('data-current-route-stage="research-head-review"', false)
        ->assertSee('resubmit the corrected proposal to the review stage that requested it.');

    expect($topic->canRecordDecision(TopicProposal::STATUS_LREC_QUEUED))->toBeFalse();
    $revisionVersion = createProposalSubmission($topic, $this->faculty, [
        'version_number' => 2,
        'submission_type' => 'revision',
    ]);
    $topic->update(['status' => 'resubmitted']);
    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('value="gad_review"', false)
        ->assertDontSee('value="lrec_queued"', false);

    $this->patch(route('research_head.topics.updateStatus', $topic), [
        'status' => TopicProposal::STATUS_GAD_REVIEW,
    ])->assertSessionHasErrors('research_head_clearance_confirmed');

    $this->patch(route('research_head.topics.updateStatus', $topic), [
        'status' => TopicProposal::STATUS_GAD_REVIEW,
        'research_head_clearance_confirmed' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($topic->fresh()->status)->toBe(TopicProposal::STATUS_GAD_REVIEW)
        ->and($topic->fresh()->review_stage)->toBe('gad');
    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertDontSee('value="lrec_queued"', false)
        ->assertDontSee('value="gad_review"', false);

    $this->patch(route('research_head.topics.updateStatus', $topic), [
        'status' => TopicProposal::STATUS_LREC_QUEUED,
        'initial_clearance_confirmed' => '1',
    ])->assertSessionHasErrors('status');

    expect($topic->fresh()->status)->toBe(TopicProposal::STATUS_GAD_REVIEW);

    $gadChecklist = $revisionVersion->files()->create([
        'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
        'position' => 1,
        'file_path' => 'packages/revision-gad-checklist.pdf',
        'original_filename' => 'revision-gad-checklist.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('b', 64),
        'is_carried_forward' => false,
    ]);
    $initialScreening = $revisionVersion->files()->create([
        'document_type' => ProposalVersionFile::TYPE_INITIAL_SCREENING_FORM,
        'position' => 2,
        'file_path' => 'packages/revision-initial-screening.pdf',
        'original_filename' => 'revision-initial-screening.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('c', 64),
        'is_carried_forward' => false,
    ]);
    $gadAssessment = $revisionVersion->files()->create([
        'source_version_file_id' => $gadChecklist->id,
        'document_type' => ProposalVersionFile::TYPE_HEAD_UPLOAD,
        'position' => 90,
        'file_path' => 'head-uploads/completed-gad.pdf',
        'original_filename' => 'completed-gad.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('d', 64),
        'uploaded_by' => $this->researchHead->id,
        'source_data' => [
            'target_document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
            'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT,
            'gad_score' => 6.5,
            'gad_outcome' => 'conditional_pass',
            'gad_signature_confirmed' => true,
        ],
    ]);
    $revisionVersion->files()->create([
        'source_version_file_id' => $initialScreening->id,
        'document_type' => ProposalVersionFile::TYPE_HEAD_UPLOAD,
        'position' => 91,
        'file_path' => 'head-uploads/completed-initial-screening.pdf',
        'original_filename' => 'completed-initial-screening.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('e', 64),
        'uploaded_by' => $this->researchHead->id,
        'source_data' => [
            'target_document_type' => ProposalVersionFile::TYPE_INITIAL_SCREENING_FORM,
            'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_EVALUATION,
            'narrative_evaluation' => 'The proposal is ready for LREC presentation.',
            'recommended_action' => InitialScreeningSubmissionOrder::FOR_ENDORSEMENT,
        ],
    ]);

    $this->patch(route('research_head.topics.updateStatus', $topic), [
        'status' => TopicProposal::STATUS_LREC_QUEUED,
        'initial_clearance_confirmed' => '1',
    ])->assertSessionHasErrors('status');
    expect($topic->fresh()->status)->toBe(TopicProposal::STATUS_GAD_REVIEW);

    $gadAssessment->update(['source_data' => [
        ...$gadAssessment->source_data,
        'gad_score' => 12.32,
        'gad_outcome' => 'passed',
    ]]);

    $this->faculty->update(['college' => 'CICS']);
    Role::findOrCreate('research_office_secretary', 'web');
    Role::findOrCreate('research_coordinator', 'web');
    $secretary = User::factory()->create(['college' => User::COLLEGES['CICS']]);
    $secretary->assignRole('research_office_secretary');
    $coordinator = User::factory()->create(['college' => 'CICS']);
    $coordinator->assignRole('research_coordinator');
    $otherSecretary = User::factory()->create(['college' => 'CTE']);
    $otherSecretary->assignRole('research_office_secretary');
    $this->patch(route('research_head.topics.updateStatus', $topic), [
        'status' => TopicProposal::STATUS_LREC_QUEUED,
        'initial_clearance_confirmed' => '1',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($topic->fresh()->status)->toBe(TopicProposal::STATUS_LREC_QUEUED)
        ->and($topic->fresh()->review_stage)->toBe('lrec');
    Notification::assertSentTo($this->faculty, ProposalActivityNotification::class, fn (ProposalActivityNotification $notification): bool => $notification->title === 'Queued for LREC'
        && $notification->workspace === User::WORKSPACE_FACULTY);
    Notification::assertSentTo($secretary, ProposalActivityNotification::class, fn (ProposalActivityNotification $notification): bool => $notification->title === 'Proposal queued for LREC presentation'
        && $notification->workspace === User::WORKSPACE_RESEARCH_SECRETARY);
    Notification::assertNotSentTo($otherSecretary, ProposalActivityNotification::class);
    Notification::assertNotSentTo($coordinator, ProposalActivityNotification::class);
});

test('revision requests remain attached to the review stage that issued them', function () {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Stage-specific Revision Loop',
        'status' => 'revision_requested',
        'review_stage' => 'initial',
    ]);
    $version = createProposalSubmission($topic, $this->faculty);

    $this->actingAs($this->researchHead)
        ->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('data-current-route-stage="research-head-review"', false)
        ->assertSee('data-route-state="revision-requested"', false);

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('data-proposal-status-label="Research Head revision requested"', false)
        ->assertSee('data-proposal-history-status-label="Research Head revision requested"', false);

    $topic->update(['review_stage' => 'gad']);
    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('data-current-route-stage="gad-office-review"', false)
        ->assertSee('data-route-state="revision-requested"', false);

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('data-proposal-status-label="GAD revision requested"', false);

    $gadChecklist = $version->files()->create([
        'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
        'position' => 1,
        'file_path' => 'packages/revision-loop-gad-checklist.pdf',
        'original_filename' => 'revision-loop-gad-checklist.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('b', 64),
        'is_carried_forward' => false,
    ]);
    $version->files()->create([
        'source_version_file_id' => $gadChecklist->id,
        'document_type' => ProposalVersionFile::TYPE_HEAD_UPLOAD,
        'position' => 90,
        'file_path' => 'head-uploads/revision-loop-gad-assessment.pdf',
        'original_filename' => 'revision-loop-gad-assessment.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 100,
        'checksum' => str_repeat('c', 64),
        'uploaded_by' => $this->researchHead->id,
        'source_data' => [
            'target_document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
            'purpose' => ProposalVersionFile::HEAD_UPLOAD_PURPOSE_GAD_ASSESSMENT,
            'gad_outcome' => 'passed',
            'gad_signature_confirmed' => true,
        ],
    ]);

    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('data-current-route-stage="co-evaluator-review"', false)
        ->assertSee('data-route-state="revision-requested"', false);

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('data-proposal-status-label="Co-evaluator revision requested"', false);

    $topic->update(['review_stage' => 'lrec']);
    $this->get(route('topics.show', $topic))
        ->assertOk()
        ->assertSee('data-current-route-stage="lrec-review"', false)
        ->assertSee('data-route-state="revision-requested"', false)
        ->assertDontSee('Researcher. Corrected proposal package and response.');

    $this->get(route('research_head.proposal-submissions.index'))
        ->assertOk()
        ->assertSee('data-proposal-status-label="LREC revision requested"', false);
});

test('received submissions shows incoming submissions without duplicating the active review queue', function () {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id, 'research_call_id' => $this->researchCall->id,
        'title' => 'Incoming Coastal Research', 'estimated_budget' => 35000, 'estimated_duration_months' => 12, 'status' => 'pending',
    ]);
    createProposalSubmission($topic, $this->faculty, ['version_number' => 1, 'submission_type' => 'initial', 'title' => 'Incoming Coastal Research']);
    $response = $this->actingAs($this->researchHead)->get(route('research_head.received-submissions.index'))
        ->assertOk()->assertSee('Received submissions')->assertDontSee('Received packages')->assertSee('Incoming Coastal Research')
        ->assertDontSee('data-proposal-queue-layout', false)->assertDontSee('data-submission-workflow-reference', false)
        ->assertSee('action="'.route('research_head.received-submissions.index').'"', false);
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//section[@data-submission-history]')->length)->toBe(1)
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//article')->length)->toBe(1);
});

test('submission lists use clear labels and retain the expandable submission information', function (string $destination, string $submissionType, string $submissionLabel) {
    $topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'title' => 'Coastal Research Navigation',
        'estimated_budget' => 35000,
        'estimated_duration_months' => 12,
        'status' => 'pending',
    ]);
    createProposalSubmission($topic, $this->faculty, [
        'submission_type' => $submissionType,
        'title' => $topic->title,
        'change_summary' => 'Clarified the study timeline.',
    ]);

    $response = $this->actingAs($this->researchHead)
        ->get(route('research_head.'.$destination.'.index', ['type' => $submissionType]))
        ->assertSuccessful()
        ->assertSee('Initial submissions')
        ->assertSee('Submission updates')
        ->assertSee('Submission details')
        ->assertSee($submissionLabel.' · Version 1')
        ->assertSee('1 document')
        ->assertSee(route('topics.show', $topic).'#version-history', false);

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    $details = $xpath->query('//*[@data-submission-history-layout="rows"]//article//details')->item(0);

    expect(strtolower($xpath->query('//*[@data-proposal-submissions]')->item(0)->textContent))->not->toContain('package')
        ->and($details->textContent)->toContain($this->faculty->email, $this->researchCall->title, 'Submitted by '.$this->faculty->name, 'Clarified the study timeline.')
        ->and($details->hasAttribute('open'))->toBeFalse()
        ->and($xpath->query('//*[@data-submission-history-layout="rows"]//article')->length)->toBe(1);
})->with([
    'received initial submission' => ['received-submissions', 'initial', 'Initial submission'],
    'received revision' => ['received-submissions', 'revision', 'Revision'],
    'received submission update' => ['received-submissions', 'update', 'Submission update'],
    'review initial submission' => ['proposal-submissions', 'initial', 'Initial submission'],
    'review revision' => ['proposal-submissions', 'revision', 'Revision'],
    'review submission update' => ['proposal-submissions', 'update', 'Submission update'],
]);

test('new lifecycle pages reject faculty workspace access', function (string $destination) {
    $this->get(route('research_head.'.$destination.'.index'))->assertRedirect(route('login'));
    $this->actingAs($this->faculty)->get(route('research_head.'.$destination.'.index'))->assertForbidden();
})->with(['received-submissions', 'report-reviews', 'completed-projects']);
