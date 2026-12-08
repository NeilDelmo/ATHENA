<?php

use App\Models\TopicProposal;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(now()->setDate(2026, 10, 27)->setTime(9, 0));
    foreach (['research_coordinator', 'research_office_secretary', 'faculty'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }
    $this->coordinator = User::factory()->create(['name' => 'Andrea Reyes', 'college' => 'CICS']);
    $this->coordinator->assignRole('research_coordinator');
    $this->secretary = User::factory()->create(['college' => 'CICS']);
    $this->secretary->assignRole('research_office_secretary');
    $this->owner = User::factory()->create(['name' => 'Gabriel Santos', 'college' => 'CICS']);
    foreach ([
        ['Community health information systems', TopicProposal::STATUS_LREC_REVIEW],
        ['Coastal resource monitoring', TopicProposal::STATUS_LREC_QUEUED],
        ['Community resilience mapping', 'revision_requested'],
    ] as $index => [$title, $status]) {
        $proposal = TopicProposal::create(['user_id' => $this->owner->id, 'title' => $title, 'status' => $status, 'review_stage' => 'lrec']);
        $proposal->forceFill(['status_started_at' => now()->subDays(5 - $index)])->saveQuietly();
    }
    $release = TopicProposal::create(['user_id' => $this->owner->id, 'title' => 'Sustainable campus water systems', 'status' => TopicProposal::STATUS_READY_FOR_SIGNATURE]);
    $release->forceFill(['status_started_at' => now()->subDays(2)])->saveQuietly();
    $this->actingAs($this->coordinator)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_OFFICE]);
});

test('coordinator dashboard and focused work pages share the office design and navigation', function () {
    foreach (['dashboard', 'targets.index', 'members.index'] as $page) {
        $response = $this->get(route('research_coordinator.'.$page))->assertOk()
            ->assertSee('data-coordinator-workspace', false)->assertSee('data-research-office-navigation', false)
            ->assertSee('athena-sidebar-hexagons', false)->assertSee('data-sidebar-account', false)
            ->assertSee('aria-label="Planning &amp; reports"', false)
            ->assertDontSee(route('research_coordinator.notices.index'), false)
            ->assertDontSee('Prepare Notice to Proceed')->assertDontSee('Document releases')
            ->assertDontSee('secretary-page-index')->assertDontSee('secretary-page-intro');
        foreach (['dashboard', 'targets.index', 'members.index', 'reports.index'] as $destination) {
            $response->assertSee(route('research_coordinator.'.$destination), false);
        }
        if (getenv('ATHENA_EXPORT_COORDINATOR_WORKSPACE') === '1') {
            File::ensureDirectoryExists(storage_path('framework/testing'));
            File::put(storage_path('framework/testing/coordinator-'.str_replace('.index', '', $page).'.html'), $response->getContent());
        }
    }
    $this->get(route('research_coordinator.dashboard'))->assertOk()->assertSeeText('Coordinator dashboard')
        ->assertViewHas('memberCount', 2)->assertDontSeeText('LREC proposals')
        ->assertDontSee('data-research-target-board', false)->assertDontSee('data-notice-to-proceed-queue', false);
    $this->get('/research-coordinator/proposals')->assertNotFound();
    $this->get(route('research_coordinator.notices.index'))->assertRedirect(route('research_coordinator.dashboard'));
});

test('secretary review filters retain college access and the coordinator directory remains searchable', function () {
    $outsider = User::factory()->create(['name' => 'Private outside faculty', 'college' => 'CTE']);
    TopicProposal::create(['user_id' => $outsider->id, 'title' => 'Private outside proposal', 'status' => TopicProposal::STATUS_LREC_REVIEW, 'review_stage' => 'lrec']);
    $this->actingAs($this->secretary)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY]);
    $this->get(route('research_secretary.proposals.index', ['status' => 'review', 'q' => 'Community']))->assertOk()
        ->assertViewHas('lrecProposals', fn ($proposals): bool => $proposals->total() === 1)
        ->assertSeeText('Community health information systems')->assertDontSeeText('Private outside proposal')
        ->assertDontSeeText('Community resilience mapping');
    $this->getJson(route('research_secretary.proposals.index', ['status' => 'invalid']))->assertUnprocessable();
    $this->actingAs($this->coordinator)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_OFFICE]);
    $this->get(route('research_coordinator.members.index', ['q' => 'Gabriel']))->assertOk()->assertSeeText('Gabriel Santos')->assertDontSeeText($outsider->name);
    $this->get(route('research_coordinator.members.index', ['q' => 'No matching faculty']))->assertOk()->assertSeeText('No members match your search.');
    $this->getJson(route('research_coordinator.members.index', ['q' => ['invalid']]))->assertUnprocessable();
});

test('secretary can browse every LREC proposal while the dashboard shows a short list', function () {
    foreach (range(1, 14) as $index) {
        TopicProposal::create(['user_id' => $this->owner->id, 'title' => 'Additional college review '.$index,
            'status' => TopicProposal::STATUS_LREC_REVIEW, 'review_stage' => 'lrec']);
    }
    $this->actingAs($this->secretary)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY]);
    $response = $this->get(route('research_secretary.dashboard'))->assertOk();
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    expect((new DOMXPath($document))->query('//*[@data-secretary-lrec-queue]//article')->length)->toBe(4);
    $proposals = $this->get(route('research_secretary.proposals.index', ['status' => 'review', 'q' => 'Additional']))
        ->assertOk()->viewData('lrecProposals');
    expect($proposals->total())->toBe(14)
        ->and($proposals->nextPageUrl())->toContain('q=Additional', 'status=review', 'page=2');
});

test('workspace pages stay private and secretaries without a college see an empty queue', function () {
    $this->secretary->update(['college' => null]);
    $this->actingAs($this->secretary)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY]);
    $this->get(route('research_secretary.proposals.index'))->assertOk()->assertDontSeeText('Community health information systems')
        ->assertSeeText('Your account needs an assigned college');
    $faculty = User::factory()->create();
    $faculty->assignRole('faculty');
    $this->actingAs($faculty)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY]);
    foreach (['dashboard', 'notices.index', 'targets.index', 'members.index'] as $page) {
        $this->getJson(route('research_coordinator.'.$page))->assertForbidden();
    }
    $this->getJson(route('research_secretary.proposals.index'))->assertForbidden();
});
