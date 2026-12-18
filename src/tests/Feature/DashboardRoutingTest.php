<?php

use App\Models\ProposalDraft;
use App\Models\ProposalVersionFile;
use App\Models\ResearchCall;
use App\Models\TopicProposal;
use App\Models\User;
use App\Support\ProposalBudgetConsistency;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['faculty', 'faculty_researcher', 'research_head', 'research_coordinator', 'research_office_secretary', 'vcrdes'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }
});

test('each account role is sent to its own dashboard', function (string $role, string $route) {
    $user = User::factory()->create();
    $user->assignRole($role);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route($route));
})->with([
    'faculty' => ['faculty', 'faculty.dashboard'],
    'faculty researcher' => ['faculty_researcher', 'faculty.dashboard'],
    'research head' => ['research_head', 'research_head.dashboard'],
    'research coordinator' => ['research_coordinator', 'research_coordinator.dashboard'],
    'research secretary' => ['research_office_secretary', 'research_secretary.dashboard'],
    'VCRDES' => ['vcrdes', 'vcrdes.dashboard'],
]);

test('the home page links straight to a known workspace and preserves role selection', function () {
    $this->withoutVite();
    $user = User::factory()->create();
    $user->assignRole('faculty');

    $this->get('/')->assertOk()->assertDontSee('href="'.route('faculty.dashboard').'"', false)
        ->assertDontSee('rel="prefetch"', false);
    $response = $this->actingAs($user)->get('/')->assertOk()->assertSee('rel="prefetch" as="script"', false);
    expect(substr_count($response->getContent(), 'href="'.route('faculty.dashboard').'"'))->toBe(4);

    $user->assignRole('research_coordinator');
    $this->get('/')->assertSee('href="'.route('dashboard').'"', false);
    $this->get(route('dashboard'))->assertRedirectToRoute('role-selection.show');

    $this->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_OFFICE])
        ->get('/')->assertSee('href="'.route('research_coordinator.dashboard').'"', false);

    $this->flushSession();
    $this->withSession([User::WORKSPACE_RECOVERY_SESSION_KEY => $user->id])
        ->get('/')->assertSee('href="'.route('dashboard').'"', false);
    $this->get(route('dashboard'))->assertRedirectToRoute('workspace.select');
});

test('role dashboards share the research head layout and render their own primary action as a button', function (string $role, string $route, string $action, string $destination) {
    $this->withoutVite();
    $user = User::factory()->create(['college' => 'CICS']);
    $user->assignRole($role);

    $response = $this->actingAs($user)->get(route($route))->assertOk()
        ->assertSeeHtml('data-page-header-variant="hero"')
        ->assertSeeHtml('data-dashboard-palette="maroon-slate-white"')
        ->assertSeeHtml('data-dashboard-metrics');

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $control = (new DOMXPath($document))->query('//*[@data-workspace-header-banner]//a[normalize-space(.)="'.$action.'"]')->item(0);

    expect($control)->toBeInstanceOf(DOMElement::class)
        ->and($control->getAttribute('class'))->toContain('dashboard-action')
        ->and($control->getAttribute('href'))->toBe(str_starts_with($destination, '#') ? $destination : route($destination));
})->with([
    'faculty' => ['faculty', 'faculty.dashboard', 'New proposal', 'faculty.proposal-drafts.create'],
    'faculty researcher' => ['faculty_researcher', 'faculty.dashboard', 'Projects', 'research.index'],
    'research head' => ['research_head', 'research_head.dashboard', 'Research targets', '#research-targets'],
    'research coordinator' => ['research_coordinator', 'research_coordinator.dashboard', 'Open quarterly reporting', 'research_coordinator.reports.index'],
    'research secretary' => ['research_office_secretary', 'research_secretary.dashboard', 'Review reports', 'research_secretary.reports.index'],
    'VCRDES' => ['vcrdes', 'vcrdes.dashboard', 'View research projects', '#projects'],
]);

test('the shared faculty dashboard uses the correct workspace identity for each role', function () {
    $this->withoutVite();

    $faculty = User::factory()->create(['name' => 'Regular Faculty']);
    $faculty->assignRole('faculty');

    $facultyResearcher = User::factory()->create(['name' => 'Faculty Researcher']);
    $facultyResearcher->assignRole('faculty_researcher');

    $this->actingAs($faculty)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('data-workspace-header-banner', false)
        ->assertSee('Faculty')
        ->assertDontSee('Faculty research')
        ->assertDontSee('Your proposals and next actions.')
        ->assertDontSee('Faculty workspace')
        ->assertSee('data-dashboard-palette="maroon-slate-white"', false)
        ->assertSee('Proposal overview')
        ->assertDontSee('A quick view of your research pipeline.')
        ->assertDontSee('Faculty Researcher Workspace')
        ->assertDontSee('Manage and track your institutional research submissions.');

    $this->actingAs($facultyResearcher)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('data-workspace-header-banner', false)
        ->assertDontSee('Your projects and reports.')
        ->assertSee('data-dashboard-layout="research-overview"', false)
        ->assertSee('Project summary')
        ->assertSee('Needs attention')
        ->assertDontSee('Portfolio pulse')
        ->assertDontSee('A compact view of current execution')
        ->assertSee('Calendar')
        ->assertSee(route('research.index'), false)
        ->assertDontSee('data-dashboard-layout="project-list"', false)
        ->assertDontSee('Research Proposal Workspace');
});

test('the faculty dashboard shows recent accessible proposal drafts', function () {
    $this->withoutVite();

    $head = User::factory()->create();
    $head->assignRole('research_head');
    $faculty = User::factory()->create(['name' => 'Dashboard Faculty']);
    $faculty->assignRole('faculty');
    $owner = User::factory()->create(['name' => 'Sharing Faculty']);
    $owner->assignRole('faculty');

    $researchCall = ResearchCall::create([
        'title' => 'Dashboard Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 100000,
        'status' => 'open',
        'created_by' => $head->id,
    ]);

    $ownedDraft = ProposalDraft::create([
        'user_id' => $faculty->id,
        'research_call_id' => $researchCall->id,
        'project_title' => 'My Visible Dashboard Draft',
    ]);
    $sharedDraft = ProposalDraft::create([
        'user_id' => $owner->id,
        'research_call_id' => $researchCall->id,
        'project_title' => 'Our Shared Dashboard Draft',
    ]);
    $sharedDraft->members()->create([
        'user_id' => $faculty->id,
        'name' => $faculty->name,
        'email' => $faculty->email,
    ]);
    ProposalDraft::create([
        'user_id' => $owner->id,
        'research_call_id' => $researchCall->id,
        'project_title' => 'Private Draft That Must Stay Hidden',
    ]);

    $this->actingAs($faculty)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Resume one of your recent drafts.')
        ->assertSee('View all drafts')
        ->assertDontSee('proposal packages')
        ->assertSee($ownedDraft->project_title)
        ->assertSee($sharedDraft->project_title)
        ->assertSee('Shared by Sharing Faculty')
        ->assertSee(route('faculty.proposal-drafts.show', $ownedDraft))
        ->assertDontSee('Private Draft That Must Stay Hidden');
});

test('the dashboard reuses unchanged draft progress but checks edits and uploaded files immediately', function () {
    $this->withoutVite();
    $this->freezeTime();
    Storage::fake('local');
    $faculty = User::factory()->create();
    $faculty->assignRole('faculty');
    $draft = $faculty->proposalDrafts()->create(['project_title' => 'Research in progress']);
    $cv = $draft->documents()->create([
        'document_type' => ProposalVersionFile::TYPE_CURRICULUM_VITAE,
        'source_data' => ['people' => [['name' => 'Project leader']]],
        'completed_at' => now(),
    ]);
    Storage::disk('local')->put('drafts/checklist.pdf', 'checklist');
    $draft->documents()->create([
        'document_type' => ProposalVersionFile::TYPE_GAD_CHECKLIST,
        'file_path' => 'drafts/checklist.pdf',
        'original_filename' => 'checklist.pdf',
        'completed_at' => now(),
    ]);

    $budget = $this->partialMock(ProposalBudgetConsistency::class);
    $budget->shouldReceive('compare')->passthru();
    $this->actingAs($faculty);
    $ready = fn (): int => $this->get(route('faculty.dashboard'))->assertOk()
        ->viewData('proposalDraftProgress')[$draft->id]['completed'];
    expect($ready())->toBe(2);
    expect($ready())->toBe(2);
    Storage::disk('local')->delete('drafts/checklist.pdf');
    expect($ready())->toBe(1);
    $budget->shouldHaveReceived('compare')->once();

    $cv->update(['source_data' => ['people' => []]]);
    expect($ready())->toBe(0);
    $draft->update([
        'project_leader' => 'Project leader', 'duration_months' => 2,
        'planned_start' => '2027-01-01', 'planned_end' => '2027-02-28',
    ]);
    expect($ready())->toBe(1);
});

test('the faculty dashboard prioritizes revisions and links to dedicated submissions', function () {
    $this->withoutVite();

    $head = User::factory()->create(['name' => 'Research Head']);
    $head->assignRole('research_head');
    $faculty = User::factory()->create(['name' => 'Revision Faculty']);
    $faculty->assignRole('faculty');

    $researchCall = ResearchCall::create([
        'title' => 'Revision Dashboard Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 100000,
        'status' => 'open',
        'created_by' => $head->id,
    ]);

    $topic = TopicProposal::create([
        'user_id' => $faculty->id,
        'research_call_id' => $researchCall->id,
        'title' => 'Proposal Requiring Revision',
        'estimated_budget' => 50000,
        'estimated_duration_months' => 12,
        'status' => 'revision_requested',
    ]);
    $topic->reviews()->create([
        'reviewer_id' => $head->id,
        'decision' => 'revision_requested',
        'comment' => 'Outdated feedback.',
    ]);
    $topic->reviews()->create([
        'reviewer_id' => $head->id,
        'decision' => 'revision_requested',
        'comment' => 'Clarify the sampling plan before resubmitting.',
    ]);

    $this->actingAs($faculty)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSeeInOrder([
            'Proposal overview',
            'data-dashboard-columns',
            'Revisions to address',
            'Resume one of your recent drafts.',
        ])
        ->assertSee('data-revision-worklist', false)
        ->assertSee('Reviewer feedback')
        ->assertSee('Changes requested')
        ->assertDontSee('Action required')
        ->assertSee('Clarify the sampling plan before resubmitting.')
        ->assertViewHas('topics', fn ($topics): bool => $topics->first()->reviews->count() === 1
            && ! array_key_exists('description', $topics->first()->getAttributes()))
        ->assertDontSee('Outdated feedback.')
        ->assertSee('Revise and resubmit proposal')
        ->assertSee(route('faculty.topics.revision', $topic), false)
        ->assertSee(route('faculty.submissions'), false)
        ->assertDontSee('submitted-proposals-heading', false)
        ->assertDontSee('Proposal version history')
        ->assertDontSee('Download latest');
});

test('the faculty researcher dashboard is an overview instead of a duplicate project inventory', function () {
    $this->withoutVite();

    $head = User::factory()->create();
    $head->assignRole('research_head');
    $researcher = User::factory()->create(['name' => 'Approved Researcher']);
    $researcher->assignRole('faculty_researcher');

    $researchCall = ResearchCall::create([
        'title' => 'Researcher Dashboard Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 100000,
        'status' => 'open',
        'created_by' => $head->id,
    ]);

    TopicProposal::create([
        'user_id' => $researcher->id,
        'research_call_id' => $researchCall->id,
        'title' => 'Approved Community Research',
        'estimated_budget' => 50000,
        'estimated_duration_months' => 12,
        'status' => 'approved',
        'project_status' => TopicProposal::PROJECT_STATUS_ONGOING,
        'notice_to_proceed_issued_by' => $head->id,
        'notice_to_proceed_issued_at' => now(),
    ]);
    $pendingTopic = TopicProposal::create([
        'user_id' => $researcher->id,
        'research_call_id' => $researchCall->id,
        'title' => 'Pending Research Proposal',
        'estimated_budget' => 30000,
        'estimated_duration_months' => 9,
        'status' => 'pending',
    ]);
    ProposalDraft::create([
        'user_id' => $researcher->id,
        'research_call_id' => $researchCall->id,
        'project_title' => 'Hidden Researcher Draft',
    ]);

    $this->actingAs($researcher)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('Faculty Researcher Dashboard')
        ->assertDontSee('Your projects and reports.')
        ->assertSee('data-dashboard-layout="research-overview"', false)
        ->assertSee('Project summary')
        ->assertSee('Needs attention')
        ->assertDontSee('Portfolio pulse')
        ->assertDontSee('A compact view of current execution')
        ->assertSee('No actions currently flagged')
        ->assertViewHas('activeProjects', fn ($projects): bool => $projects->count() === 1)
        ->assertSee('Calendar')
        ->assertSee('Projects')
        ->assertDontSee('My projects')
        ->assertSee(route('research.index'), false)
        ->assertDontSee('data-dashboard-layout="project-list"', false)
        ->assertDontSee('All projects')
        ->assertDontSee('Search approved projects')
        ->assertDontSee('Research Proposal Workspace')
        ->assertDontSee('Proposal overview')
        ->assertDontSee('Recent proposal drafts')
        ->assertDontSee('New proposal')
        ->assertDontSee('Research calls')
        ->assertDontSee(route('topics.show', $pendingTopic))
        ->assertDontSee('Hidden Researcher Draft');

    $this->actingAs($researcher)
        ->get(route('research.index'))
        ->assertOk()
        ->assertSee('Projects')
        ->assertSee('data-dashboard-layout="project-list"', false)
        ->assertSee('<span>All</span>', false)
        ->assertDontSee('data-dashboard-layout="research-overview"', false);
});

test('the faculty dashboard shows uploaded research call posters in a carousel', function () {
    $this->withoutVite();
    Storage::fake('local');

    $head = User::factory()->create();
    $head->assignRole('research_head');
    $faculty = User::factory()->create();
    $faculty->assignRole('faculty');

    Storage::disk('local')->put('research-calls/first-poster.jpg', 'poster');
    Storage::disk('local')->put('research-calls/second-poster.jpg', 'poster');
    Storage::disk('local')->put('research-calls/closed-poster.jpg', 'closed poster');
    Storage::disk('local')->put('research-calls/expired-poster.jpg', 'expired poster');

    foreach ([
        ['title' => 'First Uploaded Research Call', 'reference_image_path' => 'research-calls/first-poster.jpg'],
        ['title' => 'Second Uploaded Research Call', 'reference_image_path' => 'research-calls/second-poster.jpg'],
    ] as $callData) {
        ResearchCall::create([
            ...$callData,
            'academic_year' => '2026-2027',
            'opens_at' => now()->subDay(),
            'closes_at' => now()->addMonth(),
            'max_active_research_per_faculty' => 2,
            'maximum_budget' => 100000,
            'status' => 'open',
            'created_by' => $head->id,
        ]);
    }

    ResearchCall::create([
        'title' => 'Closed Research Call With Poster',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'reference_image_path' => 'research-calls/closed-poster.jpg',
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 100000,
        'status' => 'closed',
        'created_by' => $head->id,
    ]);

    ResearchCall::create([
        'title' => 'Expired Research Call With Poster',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subMonth(),
        'closes_at' => now()->subDay(),
        'reference_image_path' => 'research-calls/expired-poster.jpg',
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 100000,
        'status' => 'open',
        'created_by' => $head->id,
    ]);

    $firstCall = ResearchCall::query()->where('title', 'First Uploaded Research Call')->firstOrFail();

    $this->actingAs($faculty)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertSee('data-research-call-carousel', false)
        ->assertSee('data-research-call-single-slide', false)
        ->assertSee('data-research-call-lightbox', false)
        ->assertSee('data-research-call-lightbox-close', false)
        ->assertSee('data-research-call-preview', false)
        ->assertSee('data-research-call-counter', false)
        ->assertDontSee('data-research-call-submit-overlay', false)
        ->assertSee('data-announcement-layout="banner"', false)
        ->assertSee('data-research-call-backdrop', false)
        ->assertDontSee('View full poster')
        ->assertDontSee('xl:grid-cols-[minmax(0,1fr)_340px]', false)
        ->assertSeeInOrder(['data-research-call-carousel', 'Proposal overview'], false)
        ->assertSee('First Uploaded Research Call')
        ->assertSee('Second Uploaded Research Call')
        ->assertSee('Start a proposal')
        ->assertSee(route('research-calls.reference-image', $firstCall), false)
        ->assertSee(route('faculty.proposal-drafts.create'), false)
        ->assertSee('data-research-call-previous', false)
        ->assertSee('data-research-call-next', false)
        ->assertDontSee('Open research calls')
        ->assertDontSee('Click to view full screen')
        ->assertSee(route('faculty.proposal-drafts.create'), false)
        ->assertSee('id="recent-drafts"', false)
        ->assertDontSee('Closed Research Call With Poster')
        ->assertDontSee(route(
            'research-calls.reference-image',
            ResearchCall::query()->where('title', 'Closed Research Call With Poster')->firstOrFail(),
        ), false)
        ->assertDontSee('Expired Research Call With Poster')
        ->assertDontSee(route(
            'research-calls.reference-image',
            ResearchCall::query()->where('title', 'Expired Research Call With Poster')->firstOrFail(),
        ), false);

    $this->actingAs($faculty)
        ->get(route('faculty.proposal-drafts.create'))
        ->assertOk()
        ->assertSee('name="project_title"', false)
        ->assertSee('Create draft and continue');
});

test('the forbidden response uses the friendly error page', function () {
    $faculty = User::factory()->create();
    $faculty->assignRole('faculty');

    $this->actingAs($faculty)
        ->get(route('research_head.dashboard'))
        ->assertForbidden()
        ->assertSee("This page isn't for your account.")
        ->assertSee('Go to my dashboard');
});

test('missing pages use the friendly error design', function () {
    $this->get('/this-page-does-not-exist')
        ->assertNotFound()
        ->assertSee('We could not find that page.')
        ->assertSee('Return home');
});

test('common error views share the ATHENA design', function (string $code, string $heading) {
    $this->view("errors.{$code}")
        ->assertSee("Error {$code}")
        ->assertSee($heading)
        ->assertSee('ATHENA');
})->with([
    'expired session' => ['419', 'Your session has expired.'],
    'too many requests' => ['429', 'Please slow down for a moment.'],
    'server error' => ['500', 'Something went wrong on our side.'],
    'maintenance' => ['503', 'ATHENA is taking a short break.'],
]);

test('an account without a role is signed out instead of being sent to a forbidden page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('google');

    $this->assertGuest();
});
