<?php

use App\Models\ProjectProgressReport;
use App\Models\ProposalDraft;
use App\Models\ResearchCall;
use App\Models\TopicProposal;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['faculty', 'faculty_researcher', 'research_head'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $this->head = User::factory()->create();
    $this->head->assignRole('research_head');
    $this->researcher = User::factory()->create();
    $this->researcher->assignRole(['faculty', 'faculty_researcher']);
    $this->call = ResearchCall::create([
        'title' => 'Faculty-only Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'status' => 'open',
        'created_by' => $this->head->id,
    ]);
});

test('faculty researcher workspace cannot access faculty proposal or research call functionality', function () {
    $draft = ProposalDraft::create([
        'user_id' => $this->researcher->id,
        'research_call_id' => $this->call->id,
        'project_title' => 'Existing faculty draft',
    ]);
    $pending = TopicProposal::create([
        'user_id' => $this->researcher->id,
        'research_call_id' => $this->call->id,
        'title' => 'Pending faculty proposal',
        'status' => 'pending',
    ]);
    $queuedForLrec = TopicProposal::create([
        'user_id' => $this->researcher->id,
        'research_call_id' => $this->call->id,
        'title' => 'Faculty proposal awaiting LREC',
        'status' => TopicProposal::STATUS_LREC_QUEUED,
        'review_stage' => 'lrec',
    ]);
    $researcherSession = [User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER];

    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->get(route('faculty.proposal-drafts.index'))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->get(route('faculty.proposal-drafts.show', $draft))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->post(route('faculty.proposal-drafts.submit', $draft))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->post(route('faculty.topics'))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->get(route('research-calls.index'))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->get(route('research-calls.reference-image', $this->call))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->get(route('topics.show', $pending))
        ->assertForbidden();
    $this->withSession($researcherSession)->actingAs($this->researcher)
        ->get(route('topics.show', $queuedForLrec))
        ->assertForbidden();

    $facultySession = [User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY];
    $this->withSession($facultySession)->actingAs($this->researcher)
        ->get(route('faculty.proposal-drafts.show', $draft))
        ->assertOk();
    $this->withSession($facultySession)->actingAs($this->researcher)
        ->get(route('research-calls.index'))
        ->assertOk();
    $this->withSession($facultySession)->actingAs($this->researcher)
        ->get(route('topics.show', $queuedForLrec))
        ->assertOk()
        ->assertSee('Awaiting LREC presentation');
});

test('faculty researcher projects include only issued active and completed projects', function () {
    $this->withoutVite();
    $createProject = fn (string $title, string $status, ?string $projectStatus = null, bool $hasNotice = false): TopicProposal => TopicProposal::create([
        'user_id' => $this->researcher->id,
        'research_call_id' => $this->call->id,
        'title' => $title,
        'status' => $status,
        'project_status' => $projectStatus,
        'notice_to_proceed_issued_by' => $hasNotice ? $this->head->id : null,
        'notice_to_proceed_issued_at' => $hasNotice ? now() : null,
    ]);

    $awaiting = $createProject('Approved awaiting NTP project', 'approved');
    $active = $createProject('Active NTP project', 'approved', TopicProposal::PROJECT_STATUS_ONGOING, true);
    $active->update(['estimated_budget' => 50000]);
    $delayed = $createProject('Delayed NTP project', 'approved', TopicProposal::PROJECT_STATUS_DELAYED, true);
    $completed = $createProject('Completed archive project', 'approved', TopicProposal::PROJECT_STATUS_COMPLETED, true);
    $pending = $createProject('Hidden pending proposal', 'pending');
    $unreleasedCompleted = $createProject('Completed without an issued NTP', 'approved', TopicProposal::PROJECT_STATUS_COMPLETED);
    $approvedWithNoticeWithoutExecutionStatus = $createProject('Hidden inactive NTP project', 'approved', null, true);
    ProjectProgressReport::create([
        'topic_id' => $active->id,
        'submitted_by' => $this->researcher->id,
        'reporting_date' => now(),
        'progress_percentage' => 64,
        'accomplishments' => 'Dashboard progress check.',
    ]);

    $response = $this->withSession([
        User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER,
    ])->actingAs($this->researcher)->get(route('research.index'));

    $response->assertOk()
        ->assertSee('data-dashboard-layout="project-list"', false)
        ->assertSee('Projects')
        ->assertSee('<span>All</span>', false)
        ->assertDontSee('<span>Waiting</span>', false)
        ->assertDontSee('My Projects')
        ->assertDontSee('Awaiting release')
        ->assertSee('Active')
        ->assertSee('Completed')
        ->assertSee($active->title)
        ->assertSee($delayed->title)
        ->assertDontSee($awaiting->title)
        ->assertSee($completed->title)
        ->assertDontSee('64% monitored')
        ->assertSeeHtml('mx-auto max-w-6xl')
        ->assertSeeInOrder(['Project #'.$active->id, 'Ongoing monitoring', 'A.Y. 2026-2027', 'PHP', $active->title, 'Latest monitoring report is available.', '64%', 'Reported project completion', 'View milestones'])
        ->assertSeeHtml('bg-gray-900 text-white shadow-sm')
        ->assertSeeHtml('data-project-metadata class="flex flex-wrap items-center gap-x-3 gap-y-3"')
        ->assertSeeHtml('data-project-progress-summary class="flex items-start justify-between gap-3"')
        ->assertSeeHtml('data-project-progress class="w-full overflow-hidden')
        ->assertSeeHtml('data-project-progress-percent')
        ->assertSeeHtml('aria-valuenow="64"')
        ->assertSeeHtml('h-2.5 rounded-full bg-brand dark:bg-slate-300')
        ->assertSeeHtml('style="width: 64%"')
        ->assertSeeHtml('data-project-action class="flex shrink-0 items-center justify-center')
        ->assertSeeHtml('border-[#7A0019] bg-[#7A0019] px-4 py-2.5 text-sm font-bold text-white')
        ->assertSee('View milestones')
        ->assertSee('View archive')
        ->assertViewMissing('awaitingProjects')
        ->assertViewHas('completedProjects', fn ($projects): bool => $projects->modelKeys() === [$completed->id])
        ->assertDontSee($unreleasedCompleted->title)
        ->assertDontSee($pending->title)
        ->assertDontSee($approvedWithNoticeWithoutExecutionStatus->title);

    expect(TopicProposal::query()->accessibleTo($this->researcher)->visibleInResearcherWorkspace()->pluck('id')->all())
        ->toEqualCanonicalizing([$active->id, $delayed->id, $completed->id]);
    foreach ([$awaiting, $pending, $unreleasedCompleted, $approvedWithNoticeWithoutExecutionStatus] as $hidden) {
        expect($hidden->isVisibleInResearcherWorkspace())->toBeFalse();
    }
    foreach ([$active, $delayed, $completed] as $visible) {
        expect($visible->isVisibleInResearcherWorkspace())->toBeTrue();
    }

    $this->get(route('faculty.dashboard'))->assertOk()->assertViewMissing('awaitingProjects')
        ->assertDontSee('My projects')->assertDontSee('Awaiting release');
    $this->get(route('topics.show', $awaiting))->assertForbidden();
    $this->get(route('research.show', $unreleasedCompleted))->assertForbidden();
    $this->withSession([
        User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER,
    ])->actingAs($this->researcher)->get(route('research.show', $awaiting))->assertForbidden();
    $this->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY])
        ->get(route('topics.show', $awaiting))->assertOk();
});

test('monitoring is blocked before NTP and after project completion', function () {
    $awaiting = TopicProposal::create([
        'user_id' => $this->researcher->id,
        'research_call_id' => $this->call->id,
        'title' => 'Awaiting NTP',
        'status' => 'approved',
    ]);
    $completed = TopicProposal::create([
        'user_id' => $this->researcher->id,
        'research_call_id' => $this->call->id,
        'title' => 'Completed project',
        'status' => 'approved',
        'project_status' => TopicProposal::PROJECT_STATUS_COMPLETED,
        'notice_to_proceed_issued_by' => $this->head->id,
        'notice_to_proceed_issued_at' => now(),
    ]);
    $researcherSession = [User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER];

    foreach ([$awaiting, $completed] as $topic) {
        $this->withSession($researcherSession)->actingAs($this->researcher)
            ->post(route('project-progress.store', $topic))
            ->assertForbidden();
        $this->withSession($researcherSession)->actingAs($this->researcher)
            ->post(route('project-narrative-reports.store', $topic))
            ->assertForbidden();
    }
});
