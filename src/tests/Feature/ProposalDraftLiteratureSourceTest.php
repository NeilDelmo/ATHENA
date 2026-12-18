<?php

use App\Models\LiteratureCollection;
use App\Models\LiteratureSource;
use App\Models\ProposalDraft;
use App\Models\ResearchCall;
use App\Models\User;
use App\Services\LiteratureFullTextPreviewService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'faculty']);
    Role::firstOrCreate(['name' => 'faculty_researcher']);

    $this->faculty = User::factory()->create(['name' => 'Source Library Owner']);
    $this->faculty->assignRole('faculty');
    $this->researchCall = ResearchCall::create([
        'title' => 'Literature Source Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'status' => 'open',
    ]);
    $this->draft = ProposalDraft::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'project_title' => 'Community Mangrove Monitoring',
        'duration_months' => 12,
        'planned_start' => now()->addMonth()->toDateString(),
        'planned_end' => now()->addMonths(13)->toDateString(),
        'project_leader' => $this->faculty->name,
    ]);
    $this->sourcePayload = [
        'title' => 'Community Participation in Mangrove Monitoring',
        'description' => 'Community participation improved the continuity of local monitoring activities.',
        'authors' => 'Maria Santos, Luis Cruz',
        'year' => 2024,
        'venue' => 'Journal of Coastal Research',
        'doi' => '10.1234/mangrove.2024',
        'url' => 'https://doi.org/10.1234/mangrove.2024',
        'source' => 'OpenAlex',
        'citation_count' => 18,
        'is_open_access' => true,
        'type' => 'article',
    ];

    $this->withoutVite();
});

function mockReadableLiteraturePaper(string $introduction): void
{
    test()->mock(LiteratureFullTextPreviewService::class)->shouldReceive('preview')->once()->with('test-paper')->andReturn([
        'preview_text' => $introduction.' METHODS AND RESULTS: '.str_repeat('Researchers surveyed coastal communities and compared regular monitoring logs, noting the limits of self-reported participation. ', 10),
        'coverage' => ['total_pages' => 1, 'extracted_pages' => 1, 'complete' => true, 'limited' => false,
            'partial_or_unknown' => false, 'truncated' => false, 'unreadable_pages' => []],
        'notice' => 'All PDF pages were processed.',
    ]);
}

test('proposal literature bookmarks can be unsaved and saved without losing source evidence or citations', function () {
    $saved = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()->json('source.id');
    $linkId = $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $saved]))
        ->assertCreated()->json('source.id');
    $link = $this->draft->literatureSources()->findOrFail($linkId);
    $document = ['path' => 'literature/source.pdf', 'name' => 'source.pdf'];
    $passages = [['id' => '7c9ae400-6fde-4f0e-9af0-934c22005a41', 'note' => 'Keep this reading note.']];
    $link->update(['evidence_document' => $document, 'evidence_passages' => $passages, 'rrl_note' => 'A reviewed paper-based paragraph.']);
    $otherDraft = $this->draft->replicate();
    $otherDraft->save();
    $otherLinkId = $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$otherDraft, $saved]))
        ->assertCreated()->json('source.id');
    $proposalContent = ['literature_citations' => json_encode([['source_link_id' => $linkId]], JSON_THROW_ON_ERROR)];
    $paper = $this->draft->documents()->create([
        'document_type' => config('proposal_papers.detailed-proposal.document_type'),
        'source_data' => $proposalContent,
    ]);

    foreach ([false, false, true, true] as $isSaved) {
        $this->patchJson(route('faculty.proposal-drafts.literature-bookmarks.update', [$this->draft, $link]), ['is_saved' => $isSaved])
            ->assertOk()->assertJsonPath('source.is_saved', $isSaved);
        expect($link->fresh()->is_saved)->toBe($isSaved)
            ->and($link->fresh()->evidence_document)->toEqual($document)
            ->and($link->fresh()->evidence_passages)->toEqual($passages)
            ->and($link->fresh()->rrl_note)->toBe('A reviewed paper-based paragraph.')
            ->and($paper->fresh()->source_data)->toBe($proposalContent);
    }
    $this->assertModelExists(LiteratureSource::query()->findOrFail($saved));
    $link->update(['is_saved' => false]);
    $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $saved]))
        ->assertOk()->assertJsonPath('source.id', $linkId)->assertJsonPath('source.is_saved', true);
    expect($this->draft->literatureSources()->count())->toBe(1);
    expect($otherDraft->literatureSources()->findOrFail($otherLinkId)->is_saved)->toBeTrue();
});

test('proposal literature bookmarks reject another proposal source and unauthorized users', function () {
    $saved = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()->json('source.id');
    $linkId = $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $saved]))
        ->assertCreated()->json('source.id');
    $otherFaculty = User::factory()->create();
    $otherFaculty->assignRole('faculty');
    $otherDraft = $this->draft->replicate();
    $otherDraft->save();

    $this->patchJson(route('faculty.proposal-drafts.literature-bookmarks.update', [$otherDraft, $linkId]), ['is_saved' => false])
        ->assertForbidden();
    $this->actingAs($otherFaculty)
        ->patchJson(route('faculty.proposal-drafts.literature-bookmarks.update', [$this->draft, $linkId]), ['is_saved' => false])
        ->assertForbidden();
    expect($this->draft->literatureSources()->findOrFail($linkId)->is_saved)->toBeTrue();
});

test('proposal literature bookmarks require a boolean saved state', function () {
    $saved = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()->json('source.id');
    $linkId = $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $saved]))
        ->assertCreated()->json('source.id');
    $url = route('faculty.proposal-drafts.literature-bookmarks.update', [$this->draft, $linkId]);
    foreach ([[], ['is_saved' => 'unsave'], ['is_saved' => null]] as $payload) {
        $this->patchJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('is_saved');
    }
    expect($this->draft->literatureSources()->findOrFail($linkId)->is_saved)->toBeTrue();
});

test('manual publication details are preserved in the IEEE reference and proposal link', function () {
    $saved = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            ...$this->sourcePayload,
            'source' => 'External: Other',
            'volume' => '12',
            'issue' => '3',
            'pages' => '15-24',
            'publisher' => 'Coastal Press',
        ])
        ->assertCreated()
        ->assertJsonPath('source.volume', '12')
        ->assertJsonPath('source.issue', '3')
        ->assertJsonPath('source.pages', '15-24')
        ->assertJsonPath('source.publisher', 'Coastal Press')
        ->json('source');

    expect($saved['reference'])
        ->toContain('M. Santos and L. Cruz,', 'vol. 12,', 'no. 3,', 'pp. 15-24,', 'Coastal Press,', '2024.', 'doi: 10.1234/mangrove.2024.');

    $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $saved['id']]))
        ->assertCreated()
        ->assertJsonPath('source.reference', $saved['reference']);
});

test('reviewed notes can be saved and confirmed only from paper text', function (string $basis) {
    $saved = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()->json('source.id');
    $link = $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $saved]))
        ->assertCreated()->json('source.id');
    $route = route('faculty.proposal-drafts.literature-drafts.update', [$this->draft, $link]);
    $notes = [
        'rrl_note' => 'The paper describes community involvement in monitoring and discusses its methods, findings, and limitations.',
        'rrl_evidence_basis' => $basis,
        'rrl_draft_status' => 'draft',
    ];

    if ($basis === 'abstract') {
        $this->putJson($route, $notes)->assertUnprocessable()->assertJsonValidationErrors('rrl_evidence_basis');
        $this->putJson($route, [...$notes, 'rrl_draft_status' => 'confirmed'])->assertUnprocessable()->assertJsonValidationErrors('rrl_evidence_basis');
        expect($this->draft->literatureSources()->findOrFail($link)->rrl_note)->toBeNull();

        return;
    }

    $this->putJson($route, $notes)->assertOk();
    $this->putJson($route, [...$notes, 'rrl_draft_status' => 'confirmed'])
        ->assertOk()
        ->assertJsonPath('source.rrl_evidence_basis', $basis)
        ->assertJsonPath('source.rrl_draft_status', 'confirmed')
        ->assertJsonPath('source.rrl_note', $notes['rrl_note']);

    expect($this->draft->literatureSources()->findOrFail($link)->rrl_evidence_basis)->toBe($basis);
})->with(['abstract', 'full_text']);

test('faculty share one canonical literature record instead of creating duplicate papers', function (string $doi) {
    $route = route('research-support.literature-library.store');

    $this->actingAs($this->faculty)
        ->postJson($route, $this->sourcePayload)
        ->assertCreated()
        ->assertJsonPath('already_saved', false)
        ->assertJsonPath('source.title', 'Community Participation in Mangrove Monitoring')
        ->assertJsonPath('source.added_by_name', 'Source Library Owner');

    $otherFaculty = User::factory()->create(['name' => 'Second Faculty']);
    $otherFaculty->assignRole('faculty');

    $this->actingAs($otherFaculty)
        ->postJson($route, [
            ...$this->sourcePayload,
            'doi' => $doi,
            'description' => null,
            'citation_count' => 21,
        ])
        ->assertOk()
        ->assertJsonPath('already_saved', true)
        ->assertJsonPath('source.doi', '10.1234/mangrove.2024')
        ->assertJsonPath('source.added_by_name', 'Source Library Owner');

    expect(LiteratureSource::query()->count())->toBe(1)
        ->and(LiteratureSource::query()->sole()->citation_count)->toBe(21)
        ->and(LiteratureSource::query()->sole()->abstract)
        ->toBe('Community participation improved the continuity of local monitoring activities.');
})->with([
    'https://doi.org/10.1234/MANGROVE.2024',
    'http://dx.doi.org/10.1234/MANGROVE.2024',
    'https://dx.doi.org/10.1234/MANGROVE.2024',
    'DOI: https://doi.org/10.1234/MANGROVE.2024',
]);

test('faculty can search canonical shared literature records before linking one to a proposal', function () {
    $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated();

    $this->actingAs($this->faculty)
        ->getJson(route('research-support.literature-library.index', ['query' => 'mangrove']))
        ->assertOk()
        ->assertJsonCount(1, 'sources')
        ->assertJsonPath('sources.0.title', 'Community Participation in Mangrove Monitoring');
});

test('an externally found source is saved as a verifiable library record before it is used in a proposal', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            'title' => 'Library Automation Adoption in Higher Education',
            'authors' => 'Ada Reyes, Ben Cruz',
            'year' => 2025,
            'venue' => 'Journal of Computing Education',
            'doi' => '10.5555/library.automation.2025',
            'url' => 'https://doi.org/10.5555/library.automation.2025',
            'source' => 'External: Google Scholar',
            'type' => 'external record',
        ])
        ->assertCreated()
        ->assertJsonPath('source.source', 'External: Google Scholar')
        ->json('source.id');

    $source = LiteratureSource::query()->findOrFail($sourceId);

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated()
        ->assertJsonPath('source.rrl_draft_status', 'none');

    expect($this->draft->literatureSources()->sole()->rrl_note)->toBeNull();
});

test('shared collection validation remains JSON for ordinary form requests', function () {
    $this->actingAs($this->faculty)
        ->post(route('research-support.literature-collections.store'), ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('name');
});

test('shared collections act like collaborative playlists', function () {
    $collectionId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-collections.store'), [
            'name' => 'Environment',
        ])
        ->assertCreated()
        ->assertJsonPath('already_exists', false)
        ->json('collection.id');

    $otherFaculty = User::factory()->create(['name' => 'Collection Collaborator']);
    $otherFaculty->assignRole('faculty');

    $this->actingAs($otherFaculty)
        ->postJson(route('research-support.literature-collections.store'), [
            'name' => 'environment',
        ])
        ->assertOk()
        ->assertJsonPath('already_exists', true);

    $this->actingAs($otherFaculty)
        ->postJson(route('research-support.literature-library.store'), [
            ...$this->sourcePayload,
            'collection_id' => $collectionId,
        ])
        ->assertCreated()
        ->assertJsonPath('source.collections.0.name', 'Environment');

    expect(LiteratureCollection::query()->count())->toBe(1)
        ->and(LiteratureCollection::query()->sole()->sources()->count())->toBe(1);

    $this->postJson(route('research-support.literature-collections.store'), ['name' => 'Environment'])
        ->assertOk()
        ->assertJsonPath('already_exists', true)
        ->assertJsonPath('collection.sources_count', 1);
});

test('the same shared paper has distinct links in separate proposal drafts', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $secondDraft = ProposalDraft::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $this->researchCall->id,
        'project_title' => 'A Separate Environmental Proposal',
        'duration_months' => 10,
        'planned_start' => now()->addMonths(2)->toDateString(),
        'planned_end' => now()->addYear()->toDateString(),
        'project_leader' => $this->faculty->name,
    ]);

    $firstLinkId = $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated()
        ->assertJsonPath('already_linked', false)
        ->json('source.id');
    $secondLinkId = $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$secondDraft, $source]))
        ->assertCreated()
        ->json('source.id');

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertOk()
        ->assertJsonPath('already_linked', true);

    $firstLink = $this->draft->literatureSources()->findOrFail($firstLinkId);
    $secondLink = $secondDraft->literatureSources()->findOrFail($secondLinkId);
    $firstLink->update(['rrl_note' => 'Draft-specific synthesis for the first proposal.']);

    expect(LiteratureSource::query()->count())->toBe(1)
        ->and($this->draft->literatureSources()->count())->toBe(1)
        ->and($secondDraft->literatureSources()->count())->toBe(1)
        ->and($firstLink->id)->not->toBe($secondLink->id)
        ->and($firstLink->literature_source_id)->toBe($secondLink->literature_source_id)
        ->and($secondLink->fresh()->rrl_note)->not->toBe('Draft-specific synthesis for the first proposal.');
});

test('proposal literature links retain the proposal context that led to the paper', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]), [
            'research_context' => ['Project title', 'Specific objectives'],
        ])
        ->assertCreated()
        ->assertJsonPath('source.research_context', ['Project title', 'Specific objectives']);

    expect($this->draft->literatureSources()->sole()->research_context)
        ->toBe(['Project title', 'Specific objectives']);
});

test('a reviewed rrl paragraph is stored only on its proposal link', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $reviewedParagraph = 'Santos and Cruz (2024) examined community participation in mangrove monitoring and found that sustained local involvement supported more continuous monitoring activities. Their findings indicate that involving community members may strengthen the consistency of environmental observation programs.';

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]), [
            'rrl_note' => $reviewedParagraph,
            'rrl_evidence_basis' => 'full_text',
        ])
        ->assertCreated()
        ->assertJsonPath('source.rrl_note', $reviewedParagraph);

    expect($this->draft->literatureSources()->sole()->rrl_note)->toBe($reviewedParagraph)
        ->and($source->fresh()->rrlNoteDraft())->toBe('');
});

test('faculty can generate an RRL draft from a complete source paper', function () {
    config([
        'services.gemini.key' => 'test-key',
        'services.gemini.model' => 'gemini-test-model',
        'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'services.gemini.rrl_reasoning_effort' => 'low',
        'services.gemini.rrl_max_completion_tokens' => 2048,
        'services.gemini.rrl_retry_max_completion_tokens' => 4096,
    ]);

    $completeParagraph = 'Santos and Cruz examined how community participation influenced the continuity of mangrove monitoring activities. The study focused on local involvement in environmental observation and considered whether sustained participation helped monitoring efforts continue over time. The reported results showed that consistent community engagement was associated with more regular observation activities and stronger local stewardship. These findings suggest that monitoring programs may benefit when residents have continuing roles in collecting and maintaining environmental information. For a project concerned with community based resource management, the study provides relevant evidence that participation can support operational continuity and shared responsibility. However, the evidence describes an association rather than proving that participation alone caused the improved monitoring outcomes. The source therefore supports cautious consideration of participatory approaches when designing local monitoring processes, assigning responsibilities, and planning activities intended to remain active beyond initial implementation.';

    $providerResponse = json_encode([
        'relationship' => 'supports',
        'transition' => 'Similarly,',
        'synthesis' => "Draft: {$completeParagraph} DOI: 10.1234/paywalled-record https://example.test/full-paper",
    ], JSON_THROW_ON_ERROR);

    Http::fake([
        'generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::response([
            'choices' => [[
                'message' => [
                    'content' => $providerResponse,
                ],
                'finish_reason' => 'stop',
            ]],
        ]),
    ]);

    $abstract = 'This study examined how community participation influenced the continuity of mangrove monitoring activities. Results showed that sustained local involvement supported more consistent environmental observation and strengthened local stewardship.';
    mockReadableLiteraturePaper($abstract);
    $precedingContext = 'Earlier monitoring studies emphasized regular sensor observations but did not examine how sustained local participation affected continuity.';

    $response = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-synthesis'), [
            'title' => 'Community Participation in Mangrove Monitoring',
            'authors' => 'Maria Santos, Luis Cruz',
            'year' => 2024,
            'abstract' => $abstract,
            'evidence_basis' => 'full_text',
            'full_text_token' => 'test-paper',
            'is_open_access' => false,
            'proposal_title' => 'Community Mangrove Monitoring',
            'preceding_rrl_context' => $precedingContext,
            'connection_mode' => 'auto',
        ])
        ->assertOk()
        ->assertJsonPath('basis', 'full_text')
        ->assertJsonPath('relationship', 'supports')
        ->assertJsonPath('transition', 'Similarly,')
        ->assertJsonPath('coverage.complete', true)
        ->assertJsonMissingPath('doi')
        ->assertJsonMissingPath('url')
        ->assertJson(fn ($json) => $json
            ->whereType('synthesis', 'string')
            ->where('basis', 'full_text')
            ->etc());

    $synthesis = $response->json('synthesis');

    expect($synthesis)
        ->not->toContain('Draft:')
        ->not->toContain('10.1234')
        ->not->toContain('http');

    $sourceId = $this->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()->json('source.id');
    $linkId = $this->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $sourceId]))
        ->assertCreated()->json('source.id');
    $this->putJson(route('faculty.proposal-drafts.literature-drafts.update', [$this->draft, $linkId]), [
        'rrl_note' => $synthesis,
        'rrl_evidence_basis' => 'full_text',
        'rrl_draft_status' => 'confirmed',
    ])->assertOk()
        ->assertJsonPath('source.rrl_note', $synthesis)
        ->assertJsonPath('source.rrl_draft_status', 'confirmed');

    Http::assertSent(fn ($request) => $request->url() === 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions'
        && $request['model'] === 'gemini-test-model'
        && $request['reasoning_effort'] === 'low'
        && $request['max_completion_tokens'] === 2048
        && ! isset($request['temperature'])
        && str_contains($request['messages'][0]['content'], 'Use only claims explicitly supported by the supplied evidence')
        && str_contains($request['messages'][0]['content'], 'Return only valid JSON')
        && str_contains($request['messages'][1]['content'], $abstract)
        && str_contains($request['messages'][1]['content'], $precedingContext)
        && str_contains($request['messages'][1]['content'], 'Community Mangrove Monitoring'));
    Http::assertSentCount(1);
});

test('rrl synthesis retries a token limited response with a larger completion budget', function () {
    config([
        'services.gemini.key' => 'test-key',
        'services.gemini.model' => 'gemini-3.5-flash',
        'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
        'services.gemini.rrl_reasoning_effort' => 'low',
        'services.gemini.rrl_max_completion_tokens' => 2048,
        'services.gemini.rrl_retry_max_completion_tokens' => 4096,
    ]);

    $completeParagraph = 'Santos and Cruz examined how community participation influenced the continuity of mangrove monitoring activities. The study focused on local involvement in environmental observation and considered whether sustained participation helped monitoring efforts continue over time. The reported results showed that consistent community engagement was associated with more regular observation activities and stronger local stewardship. These findings suggest that monitoring programs may benefit when residents have continuing roles in collecting and maintaining environmental information. For a project concerned with community based resource management, the study provides relevant evidence that participation can support operational continuity and shared responsibility. However, the evidence describes an association rather than proving that participation alone caused the improved monitoring outcomes. The source therefore supports cautious consideration of participatory approaches when designing local monitoring processes, assigning responsibilities, and planning activities intended to remain active beyond initial implementation.';

    Http::fake([
        'generativelanguage.googleapis.com/v1beta/openai/chat/completions' => Http::sequence()
            ->push([
                'choices' => [[
                    'message' => ['content' => 'Community participation was associated with stronger local monitoring continuity, but the response ended before completing its explanation'],
                    'finish_reason' => 'length',
                ]],
            ])
            ->push([
                'choices' => [[
                    'message' => ['content' => $completeParagraph],
                    'finish_reason' => 'stop',
                ]],
            ]),
    ]);

    $abstract = 'This study examined how community participation influenced the continuity of mangrove monitoring activities. Results showed that sustained local involvement supported more consistent environmental observation and strengthened local stewardship.';
    mockReadableLiteraturePaper($abstract);

    $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-synthesis'), [
            'title' => 'Community Participation in Mangrove Monitoring',
            'authors' => 'Maria Santos, Luis Cruz',
            'year' => 2024,
            'abstract' => $abstract,
            'evidence_basis' => 'full_text',
            'full_text_token' => 'test-paper',
            'is_open_access' => false,
        ])
        ->assertOk()
        ->assertJsonPath('synthesis', $completeParagraph)
        ->assertJsonPath('basis', 'full_text');

    $requests = Http::recorded()->map(fn (array $recording) => $recording[0]);

    expect($requests)->toHaveCount(2)
        ->and($requests[0]['reasoning_effort'])->toBe('low')
        ->and($requests[0]['max_completion_tokens'])->toBe(2048)
        ->and($requests[1]['reasoning_effort'])->toBe('low')
        ->and($requests[1]['max_completion_tokens'])->toBe(4096)
        ->and($requests[1]['messages'][1]['content'])->toContain('This is a retry. Return valid JSON and ensure the synthesis paragraph is complete');
});

test('rrl synthesis refuses abstract generation regardless of abstract length', function () {
    Http::fake();

    $response = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-synthesis'), [
            'title' => 'Metadata Only Paper',
            'authors' => 'A. Researcher',
            'year' => 2025,
            'abstract' => 'No abstract available.',
            'evidence_basis' => 'abstract',
            'is_open_access' => false,
        ]);

    $response
        ->assertUnprocessable()
        ->assertJsonValidationErrors('evidence_basis');

    Http::assertNothingSent();
});

test('rrl synthesis rejects malformed evidence fields before contacting a provider', function (string $field) {
    Http::fake();

    $this->actingAs($this->faculty)->postJson(route('research-support.literature-synthesis'), [
        'title' => 'Malformed evidence',
        'abstract' => str_repeat('Community monitoring evidence. ', 5),
        'evidence_basis' => 'abstract',
        $field => ['unexpected'],
    ])->assertUnprocessable()->assertJsonValidationErrors($field);

    Http::assertNothingSent();
})->with(['abstract', 'evidence_basis']);

test('proposal collaborators can link shared papers but unrelated faculty cannot', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $collaborator = User::factory()->create();
    $collaborator->assignRole('faculty');
    $this->draft->members()->create([
        'user_id' => $collaborator->id,
        'name' => $collaborator->name,
        'email' => $collaborator->email,
        'accepted_at' => now(),
    ]);

    $this->actingAs($collaborator)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated();

    $unrelatedFaculty = User::factory()->create();
    $unrelatedFaculty->assignRole('faculty');

    $this->actingAs($unrelatedFaculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertForbidden();
});

test('the research support page exposes shared papers collections and optional proposal linking', function () {
    $proposalTitle = 'Mobile Nutrition Tracking App for Pregnant and Lactating Mothers in Rural Coastal Communities';
    $this->draft->update(['project_title' => $proposalTitle]);

    $collectionId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-collections.store'), ['name' => 'Environment'])
        ->assertCreated()
        ->json('collection.id');
    $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            ...$this->sourcePayload,
            'collection_id' => $collectionId,
        ])
        ->assertCreated();

    $this->actingAs($this->faculty)
        ->get(route('research-support.index'))
        ->assertOk()
        ->assertSee('Organize shared papers')
        ->assertSee('Saved literature')
        ->assertSee('Community Participation in Mangrove Monitoring')
        ->assertSee('Environment')
        ->assertSee($proposalTitle)
        ->assertSee('Collections group shared papers by topic.')
        ->assertSee('Search titles or owners')
        ->assertDontSee('for="literature-proposal-draft"', false)
        ->assertSee('Create collection')
        ->assertSee('Review your RRL draft')
        ->assertSee('Needs paper review')
        ->assertSee('Read paper and generate')
        ->assertDontSee('Use abstract instead')
        ->assertDontSee('Use abstracts instead')
        ->assertDontSee('Draft from abstract only')
        ->assertSee('Editable research notes')
        ->assertSee('data-literature-synthesis-url', false)
        ->assertSee('Add to proposal')
        ->assertSee('Draft RRL')
        ->assertDontSee('Create research notes')
        ->assertDontSee('requires full-paper evidence')
        ->assertSee('data-literature-library-save-url', false)
        ->assertSee('data-literature-attach-url-template', false)
        ->assertDontSee('Proposal literature library')
        ->assertDontSee('Conference Finder');
});

test('only papers linked to a proposal appear in that detailed proposal', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertDontSee('Community Participation in Mangrove Monitoring');

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated();

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('Find sources')
        ->assertSee('id="proposal-source-dialog-heading"', false)
        ->assertViewHas('literatureSources', fn (Collection $sources): bool => $sources->contains(
            fn (array $link): bool => $link['literature_source_id'] === $sourceId && $link['is_saved'],
        ))
        ->assertSee('Online publications')
        ->assertSee('Bookmarked proposal sources')
        ->assertSee('Add source')
        ->assertSee('Insert citation')
        ->assertDontSee('x-text="initialLiteratureNotice"', false)
        ->assertSee('Community Participation in Mangrove Monitoring')
        ->assertSee('Saved excerpts &amp; notes', false)
        ->assertSee('Draft from selected evidence')
        ->assertDontSee('Add to Section XVI')
        ->assertDontSee('Reference options')
        ->assertDontSee('Use both');
});

test('linking a shared paper does not reserve an IEEE reference number', function () {
    $firstSourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $secondSourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            ...$this->sourcePayload,
            'title' => 'Library Systems and Student Access',
            'doi' => '10.1234/library.access.2025',
            'url' => 'https://doi.org/10.1234/library.access.2025',
        ])
        ->assertCreated()
        ->json('source.id');

    $firstSource = LiteratureSource::query()->findOrFail($firstSourceId);
    $secondSource = LiteratureSource::query()->findOrFail($secondSourceId);

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $firstSource]))
        ->assertCreated()
        ->assertJsonPath('source.reference_number', null)
        ->assertJsonPath('source.rrl_citation', null);

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $secondSource]))
        ->assertCreated()
        ->assertJsonPath('source.reference_number', null)
        ->assertJsonPath('source.rrl_citation', null);

    $response = $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk();

    $literatureSources = $response->viewData('literatureSources');

    expect($literatureSources)
        ->toHaveCount(2)
        ->and($literatureSources->pluck('reference_number')->all())->toBe([null, null])
        ->and($literatureSources->pluck('rrl_citation')->all())->toBe([null, null]);
});

test('a shared paper can be staged directly in the selected detailed proposal', function (string $action) {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), $this->sourcePayload)
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $proposalLinkId = $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated()
        ->json('source.id');

    $url = route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft).'?'.http_build_query([
        'literature_source' => $proposalLinkId,
        'apply_to' => $action,
    ]);

    $response = $this->actingAs($this->faculty)
        ->get($url)
        ->assertOk()
        ->assertViewHas('initialLiteratureSourceId', $proposalLinkId)
        ->assertViewHas('initialLiteratureAction', $action)
        ->assertSeeInOrder(['for="related-literature"', 'x-text="initialLiteratureNotice"', 'id="related-literature"'], false)
        ->assertSee('Community Participation in Mangrove Monitoring');

    expect($response->viewData('literatureSources'))->toHaveCount(1);
})->with(['reference', 'both']);

test('staged literature actions focus the matching detailed proposal field', function () {
    $editorJavaScript = file_get_contents(resource_path('js/detailed-proposal-editor.js'));

    expect($editorJavaScript)
        ->toContain("this.focusLiteratureDestination(action === 'reference' ? 'rrl' : action);")
        ->toContain("const fieldId = action === 'reference' ? 'references' : 'related-literature';")
        ->toContain('const focusTarget = field._semanticEditor instanceof HTMLElement ? field._semanticEditor : field;')
        ->toContain("const destination = focusTarget.closest('section') || focusTarget;")
        ->toContain('const destinationTop = destination.getBoundingClientRect().top + window.scrollY - 144;')
        ->toContain("window.scrollTo({ top: Math.max(0, destinationTop), behavior: 'smooth' });")
        ->toContain('focusTarget.focus({ preventScroll: true });');
});
