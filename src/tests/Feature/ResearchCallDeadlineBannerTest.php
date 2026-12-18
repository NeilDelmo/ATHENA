<?php

use App\Models\ResearchCall;
use App\Models\TopicProposal;
use App\Models\User;
use App\Support\ResearchCallDeadlineNotice;
use Carbon\CarbonImmutable;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach ([User::WORKSPACE_FACULTY, User::WORKSPACE_RESEARCH_HEAD] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2026-08-25 09:00:00', 'Asia/Manila'));
});

test('research call date inputs are saved in the exact Manila date and time selected', function () {
    $researchHead = User::factory()->create();
    $researchHead->assignRole(User::WORKSPACE_RESEARCH_HEAD);

    $this->actingAs($researchHead)
        ->post(route('research-calls.store'), [
            'title' => 'Local Date Input Call',
            'academic_year' => '2026-2027',
            'opens_at' => '2026-09-01T08:15',
            'closes_at' => '2026-09-05T17:45',
            'initial_evaluation_start_date' => '2026-09-06',
            'initial_evaluation_end_date' => '2026-09-08',
            'max_active_research_per_faculty' => 2,
            'status' => 'draft',
        ])
        ->assertRedirect(route('research-calls.index'));

    $researchCall = ResearchCall::query()
        ->where('title', 'Local Date Input Call')
        ->firstOrFail();

    expect($researchCall->opens_at->format('Y-m-d\\TH:i'))->toBe('2026-09-01T08:15')
        ->and($researchCall->closes_at->format('Y-m-d\\TH:i'))->toBe('2026-09-05T17:45')
        ->and($researchCall->initial_evaluation_start_date->toDateString())->toBe('2026-09-06')
        ->and($researchCall->initial_evaluation_end_date->toDateString())->toBe('2026-09-08');

    $this->actingAs($researchHead)
        ->get(route('research-calls.index'))
        ->assertOk()
        ->assertSee('2026-09-01T08:15')
        ->assertSee('2026-09-05T17:45');
});

test('the Research Head banner shows the nearest research call deadline within seven days', function () {
    $head = User::factory()->create();
    $head->assignRole(User::WORKSPACE_RESEARCH_HEAD);

    ResearchCall::create([
        'title' => 'Later Closing Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDays(6),
        'status' => 'open',
    ]);
    $nearestCall = ResearchCall::create([
        'title' => 'Priority Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDays(2)->setTime(17, 30),
        'status' => 'open',
    ]);

    $this->actingAs($head)
        ->get(route('research-calls.index'))
        ->assertOk()
        ->assertSee('data-research-call-deadline-banner', false)
        ->assertSee($nearestCall->title)
        ->assertSee('Aug 27, 2026 at 5:30 PM PHT')
        ->assertSee(route('research-calls.index'), false);

    expect(app(ResearchCallDeadlineNotice::class)->forUser($head)->id)->toBe($nearestCall->id);
});

test('the deadline banner stays hidden when no open call is due within seven days', function () {
    $head = User::factory()->create();
    $head->assignRole(User::WORKSPACE_RESEARCH_HEAD);

    ResearchCall::create([
        'title' => 'Future Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDays(8),
        'status' => 'open',
    ]);
    ResearchCall::create([
        'title' => 'Draft Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addDay(),
        'status' => 'draft',
    ]);

    $this->actingAs($head)
        ->get(route('research-calls.index'))
        ->assertOk()
        ->assertDontSee('data-research-call-deadline-banner', false);
});

test('faculty can open the draft form after a call ends without seeing the Research Head banner', function () {
    $faculty = User::factory()->create();
    $faculty->assignRole(User::WORKSPACE_FACULTY);

    $endedCall = ResearchCall::create([
        'title' => 'Ended Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subMonth(),
        'closes_at' => now()->subDay()->setTime(17, 30),
        'status' => 'open',
    ]);

    $this->view('components.research-call-deadline-banner', ['researchCall' => $endedCall])
        ->assertSeeText('Faculty can still create and submit independent proposals.');

    $this->actingAs($faculty)
        ->get(route('research-calls.index'))
        ->assertOk()
        ->assertSeeText('You can still create and submit an independent proposal.');

    $this->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertDontSee('data-research-call-deadline-banner', false)
        ->assertDontSee('Start next-call draft');

    $this->actingAs($faculty)
        ->get(route('faculty.proposal-drafts.create'))
        ->assertOk()
        ->assertSee('Create draft and continue');
});

test('faculty who submitted do not see an ended-call message', function () {
    $faculty = User::factory()->create();
    $faculty->assignRole(User::WORKSPACE_FACULTY);

    $endedCall = ResearchCall::create([
        'title' => 'Submitted Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subMonth(),
        'closes_at' => now()->subDay(),
        'status' => 'open',
    ]);

    TopicProposal::create([
        'user_id' => $faculty->id,
        'research_call_id' => $endedCall->id,
        'title' => 'Submitted Faculty Proposal',
        'status' => 'pending',
    ]);

    $this->actingAs($faculty)
        ->get(route('faculty.dashboard'))
        ->assertOk()
        ->assertDontSee('data-research-call-deadline-banner', false)
        ->assertDontSee('Submission period ended');
});
