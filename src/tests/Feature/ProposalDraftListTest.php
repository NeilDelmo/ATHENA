<?php

use App\Models\ProposalDraftMember;
use App\Models\User;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();
    Role::firstOrCreate(['name' => 'faculty']);
    $this->faculty = User::factory()->create(['name' => 'Avery Santos']);
    $this->leader = User::factory()->create(['name' => 'Robin Reyes']);
    $this->faculty->assignRole('faculty');
    $this->leader->assignRole('faculty');
    $this->mine = $this->faculty->proposalDrafts()->create(['project_title' => 'Mangrove restoration']);
    $this->shared = $this->leader->proposalDrafts()->create(['project_title' => 'Water survey']);
    $this->private = $this->leader->proposalDrafts()->create(['project_title' => 'Private survey']);
    ProposalDraftMember::factory()->for($this->shared, 'draft')->for($this->faculty, 'user')->create(['accepted_at' => now()]);
    ProposalDraftMember::factory()->for($this->private, 'draft')->for($this->faculty, 'user')->create(['accepted_at' => null]);
    $this->actingAs($this->faculty);
});

test('draft search respects accepted membership and role filters', function (array $filters, array $titles) {
    $this->get(route('faculty.proposal-drafts.index', $filters))->assertOk()
        ->assertViewHas('proposalDrafts', fn ($drafts): bool => $drafts->pluck('project_title')->all() === $titles);
})->with([
    'titles' => [['q' => 'survey'], ['Water survey']],
    'leader name' => [['q' => ' Reyes '], ['Water survey']],
    'mine' => [['scope' => 'mine'], ['Mangrove restoration']],
    'shared' => [['scope' => 'shared'], ['Water survey']],
    'combined' => [['scope' => 'mine', 'q' => 'survey'], []],
    'literal wildcard' => [['q' => '%'], []],
]);

test('drafts show the leader only on shared projects and expand the remaining papers', function () {
    $this->mine->update(['project_leader' => 'Recorded lead']);
    $this->get(route('faculty.proposal-drafts.index'))
        ->assertOk()->assertSee('Project leader: Robin Reyes')->assertDontSee('Project leader: Avery Santos')
        ->assertSee('data-draft-readiness', false)->assertSee('GAD Generic Checklist')->assertSee('Not started');
    $this->get(route('faculty.proposal-drafts.index', ['q' => 'Recorded lead']))
        ->assertOk()->assertSee('Mangrove restoration')->assertDontSee('Water survey');
    $this->get(route('faculty.proposal-drafts.index', ['q' => 'nonexistent']))
        ->assertOk()->assertSee('No matching drafts')->assertSee('Clear filters');
});

test('draft ordering is global and pagination retains the selected filters', function () {
    $this->mine->forceFill(['updated_at' => now()->subWeek()])->save();
    foreach (range(1, 12) as $number) {
        $this->faculty->proposalDrafts()->create(['project_title' => 'Survey '.$number]);
    }
    $this->get(route('faculty.proposal-drafts.index', ['scope' => 'mine']))
        ->assertOk()->assertDontSee('Mangrove restoration');
    $this->get(route('faculty.proposal-drafts.index', ['sort' => 'title', 'scope' => 'mine']))
        ->assertOk()->assertViewHas('proposalDrafts', fn ($drafts): bool => $drafts->first()->is($this->mine)
            && str_contains($drafts->nextPageUrl(), 'sort=title') && str_contains($drafts->nextPageUrl(), 'scope=mine'));

    $this->mine->update([
        'duration_months' => 2,
        'project_leader' => 'Avery Santos',
        'planned_start' => today(),
        'planned_end' => today()->addMonths(2),
    ]);
    $this->mine->forceFill(['updated_at' => now()->subWeek()])->save();
    $filters = ['sort' => 'completion', 'scope' => 'mine'];
    $response = $this->get(route('faculty.proposal-drafts.index', $filters))->assertOk()
        ->assertViewHas('proposalDrafts', fn ($drafts): bool => $drafts->first()->is($this->mine) && $drafts->total() === 13)
        ->assertSee('Papers, 1 of 7 complete');
    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $remaining = (new DOMXPath($document))->query('(//article[@data-proposal-draft])[1]//details//li');
    expect($remaining)->toHaveCount(6)
        ->and($remaining->item(0)->parentNode->textContent)->not->toContain('Initial Screening Form');
    $this->get(route('faculty.proposal-drafts.index', $filters + ['page' => 2]))->assertOk()
        ->assertSee('data-project-row-number>13.</span>', false)->assertDontSee('Mangrove restoration');

    $leastComplete = $this->faculty->proposalDrafts()->where('project_title', 'Survey 1')->firstOrFail();
    $this->put(route('faculty.proposal-drafts.pin', [$leastComplete, ...$filters]))->assertRedirect();
    $this->get(route('faculty.proposal-drafts.index', $filters))->assertOk()
        ->assertViewHas('proposalDrafts', fn ($drafts): bool => $drafts->first()->is($leastComplete)
            && $drafts->getCollection()->get(1)->is($this->mine));
});

test('a pin is private, idempotent and independent of draft edits', function () {
    $url = route('faculty.proposal-drafts.pin', [$this->shared, 'sort' => 'title']);
    $this->put($url)->assertRedirect(route('faculty.proposal-drafts.index', ['sort' => 'title']));
    $this->put($url)->assertRedirect();
    expect($this->shared->pinnedBy()->count())->toBe(1)
        ->and($this->shared->fresh()->updated_at->equalTo($this->shared->updated_at))->toBeTrue();
    $this->get(route('faculty.proposal-drafts.index', ['sort' => 'title']))
        ->assertOk()->assertSeeInOrder(['Water survey', 'Mangrove restoration'])
        ->assertSee('Unpin Water survey');
    $this->actingAs($this->leader)->get(route('faculty.proposal-drafts.index', ['sort' => 'title']))
        ->assertOk()->assertSeeInOrder(['Private survey', 'Water survey'])->assertDontSee('Unpin Water survey');
    $this->actingAs($this->faculty)->delete(route('faculty.proposal-drafts.unpin', $this->shared))->assertRedirect();
    expect($this->shared->pinnedBy()->exists())->toBeFalse();
});

test('pending invitations and deleted drafts cannot be pinned', function () {
    $this->put(route('faculty.proposal-drafts.pin', $this->private))->assertForbidden();
    $this->delete(route('faculty.proposal-drafts.unpin', $this->private))->assertForbidden();
    $this->mine->delete();
    $this->put(route('faculty.proposal-drafts.pin', $this->mine))->assertNotFound();
});

test('archive filters and pins stay separate from the active list', function () {
    $this->mine->forceFill(['archived_at' => now()])->save();
    $filters = ['q' => 'Mangrove', 'scope' => 'mine', 'view' => 'archived'];
    $this->put(route('faculty.proposal-drafts.pin', [$this->mine, ...$filters]))
        ->assertRedirect(route('faculty.proposal-drafts.index', $filters));
    $this->get(route('faculty.proposal-drafts.index', $filters))->assertOk()
        ->assertSee('Unpin Mangrove restoration')->assertDontSee('Water survey');
    $this->get(route('faculty.proposal-drafts.index'))->assertOk()->assertDontSee('Mangrove restoration');
});
