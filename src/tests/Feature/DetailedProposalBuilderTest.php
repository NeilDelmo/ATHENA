<?php

use App\Contracts\DocumentPdfConverter;
use App\Models\LiteratureSource;
use App\Models\ProposalDraft;
use App\Models\ProposalVersionFile;
use App\Models\ResearchCall;
use App\Models\User;
use App\Services\CommentResponseFeedback;
use App\Support\DetailedProposalData;
use App\Support\ProposalRevisionSectionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (['faculty', 'research_head'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $head = User::factory()->create();
    $head->assignRole('research_head');
    $this->faculty = User::factory()->create([
        'name' => 'Faculty Project Leader',
        'email' => 'leader@g.batstate-u.edu.ph',
        'college' => 'College of Informatics and Computing Sciences',
    ]);
    $this->faculty->assignRole('faculty');
    $call = ResearchCall::create([
        'title' => 'Open Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 100000,
        'status' => 'open',
        'created_by' => $head->id,
    ]);
    $this->draft = ProposalDraft::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $call->id,
        'project_title' => 'Community Coastal Research',
        'duration_months' => 12,
        'planned_start' => '2026-08-01',
        'planned_end' => '2027-07-31',
        'project_leader' => 'Faculty Project Leader',
    ]);
    $this->payload = fn (array $overrides = []): array => [
        'document_version' => 0,
        'research_agenda' => 'Environment, Natural Resources, and Climate Change',
        'sdgs' => [1, 10, 17],
        'leader_title' => 'Asst Prof.',
        'leader_email' => 'leader@g.batstate-u.edu.ph',
        'leader_contact' => '09171234567',
        'staff' => [[
            'title' => 'Dr.',
            'name' => 'Research Staff Member',
            'email' => 'staff@g.batstate-u.edu.ph',
            'contact' => '09187654321',
        ]],
        'proponent_department' => 'Department of Computing Sciences',
        'proponent_college' => 'College of Informatics and Computing Sciences',
        'proponent_campus' => 'ARASOF-Nasugbu',
        'cooperating_agency' => 'Municipality of Nasugbu',
        'executive_brief' => "This project develops a community-led coastal monitoring system.\nIt combines field observation and local knowledge.",
        'rationale' => 'Coastal communities require timely, reliable environmental information for local decisions.',
        'objectives' => "1. Establish a baseline coastal profile.\n2. Develop and validate the monitoring workflow.",
        'expected_outputs' => [
            'publication' => 'One peer-reviewed journal article',
            'patent' => '',
            'product' => 'Coastal monitoring dashboard',
            'people_service' => 'Training for community monitors',
            'place_partnership' => 'University-LGU partnership',
            'policy' => 'Local monitoring protocol',
            'social_impact' => 'Improved community participation',
            'economic_impact' => 'Reduced monitoring costs',
        ],
        'introduction' => 'Community coastal monitoring benefits from an integrated local research approach.',
        'related_literature' => 'Recent coastal monitoring studies demonstrate the value of participatory data collection.',
        'methodology' => [
            'research_design' => 'The study uses a sequential mixed-method research design.',
            'specific_methods' => 'Researchers will conduct surveys, interviews, and coastal transect observations.',
            'data_analysis' => 'Quantitative results will use descriptive statistics and qualitative data will use thematic analysis.',
        ],
        'responsibilities' => [
            ['name' => 'Faculty Project Leader', 'percentage' => 60, 'duties' => 'Leads the project, assures research quality, and coordinates reporting.'],
            ['name' => 'Research Staff Member', 'percentage' => 40, 'duties' => 'Coordinates field data collection and prepares the validated dataset.'],
        ],
        'checked_verified_by_name' => 'Juan Dela Cruz',
        'recommending_approval_name' => 'Maria Santos',
        'approved_by_name' => 'Pedro Reyes',
        'references' => "Author, A. (2025). Participatory coastal monitoring. Research Journal, 1(1), 1-10.\nAuthor, B. (2024). Community environmental data. Coastal Studies, 2(1), 20-30.",
        ...$overrides,
    ];

    Storage::fake('local');
    $this->withoutVite();
});

test('new detailed proposals reuse the leader profile while another team member edits', function () {
    $this->faculty->forceFill([
        'professional_title' => 'Asst Prof.',
        'department' => 'Department of Computing Sciences',
        'contact_number' => '09170000011',
    ])->save();
    $collaborator = User::factory()->create([
        'name' => 'Collaborating Faculty',
        'email' => 'collaborator@g.batstate-u.edu.ph',
        'college' => User::COLLEGES['CTE'],
        'contact_number' => '09170000022',
    ]);
    $collaborator->forceFill([
        'professional_title' => 'Dr.',
        'department' => 'Department of Education',
    ])->save();
    $collaborator->assignRole('faculty');
    $this->draft->members()->create([
        'user_id' => $collaborator->id,
        'name' => $collaborator->name,
        'email' => $collaborator->email,
        'accepted_at' => now(),
    ]);

    $response = $this->actingAs($collaborator)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk();
    $source = $response->viewData('sourceData');
    $member = collect($response->viewData('workspacePeople'))->firstWhere('email', $collaborator->email);

    expect($source['leader_title'])->toBe('Asst Prof.')
        ->and($source['responsibilities'][0]['percentage_fixed'])->toBe('0')
        ->and($source['proponent_department'])->toBe('Department of Computing Sciences')
        ->and($source['proponent_college'])->toBe(User::COLLEGES['CICS'])
        ->and($source['leader_contact'])->toBe('09170000011')
        ->and($member['title'])->toBe('Dr.')
        ->and($member['department'])->toBe('Department of Education')
        ->and($member['contact'])->toBe('09170000022')
        ->and($member)->not->toHaveKey('cv_defaults');

    $payload = ($this->payload)([
        'leader_email' => '',
        'leader_contact' => '',
        'proponent_college' => '',
    ]);
    unset($payload['leader_title'], $payload['proponent_department']);
    $this->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertSessionHasNoErrors();
    $saved = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole()->source_data;

    expect($saved['leader_title'])->toBe('Asst Prof.')
        ->and($saved['leader_email'])->toBe($this->faculty->email)
        ->and($saved['leader_contact'])->toBe('09170000011')
        ->and($saved['proponent_department'])->toBe('Department of Computing Sciences')
        ->and($saved['proponent_college'])->toBe(User::COLLEGES['CICS']);
});

test('profile title and department can be cleared before the first detailed proposal save', function () {
    $this->faculty->forceFill([
        'professional_title' => 'Dr.',
        'department' => 'Department of Computing Sciences',
    ])->save();

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'leader_title' => '',
            'proponent_department' => '',
        ]))->assertSessionHasNoErrors();
    $source = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole()->source_data;

    expect($source['leader_title'])->toBeEmpty()
        ->and($source['proponent_department'])->toBeEmpty();
});

test('external project leaders never inherit the owner personal profile defaults', function () {
    $this->faculty->forceFill([
        'professional_title' => 'Dr.',
        'department' => 'Owner Department',
        'contact_number' => '09170000011',
    ])->save();
    $this->draft->update(['project_leader' => 'External Project Leader']);

    $source = $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->viewData('sourceData');

    expect($source['leader_title'])->toBe('')
        ->and($source['leader_email'])->toBe('')
        ->and($source['leader_contact'])->toBe('')
        ->and($source['proponent_department'])->toBe('')
        ->and($source['proponent_college'])->toBe('');

    $this->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
        'project_leader' => 'External Project Leader',
        'leader_title' => '',
        'leader_email' => '',
        'leader_contact' => '',
        'proponent_department' => '',
        'proponent_college' => '',
        'save_as_draft' => true,
    ]))->assertSessionHasNoErrors();
    $saved = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole()->source_data;

    expect($saved['leader_email'])->toBeEmpty()
        ->and($saved['leader_contact'])->toBeEmpty()
        ->and($saved['proponent_college'])->toBeEmpty();
});

test('saved detailed proposals preserve their own profile values and deliberately blank fields', function () {
    $this->faculty->forceFill([
        'professional_title' => 'Dr.',
        'department' => 'Updated Profile Department',
        'contact_number' => '09170000011',
    ])->save();
    $this->draft->documents()->create([
        'document_type' => ProposalVersionFile::TYPE_DETAILED_PROPOSAL,
        'position' => 0,
        'source_data' => [
            'leader_title' => '',
            'proponent_department' => 'Saved Proposal Department',
            'proponent_college' => 'Saved Proposal College',
            'leader_contact' => '',
        ],
    ]);

    $source = $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->viewData('sourceData');

    expect($source['leader_title'])->toBe('')
        ->and($source['proponent_department'])->toBe('Saved Proposal Department')
        ->and($source['proponent_college'])->toBe('Saved Proposal College')
        ->and($source['leader_contact'])->toBe('');
});

test('the detailed proposal editor uses the official sections and account defaults', function () {
    $response = $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('BatStateU-FO-RES-02 Rev. 04')
        ->assertSee('proposal-preview-workspace', false)
        ->assertSee('proposal-edit-pane', false)
        ->assertSee('data-proposal-official-form-source', false)
        ->assertSee('data-detailed-proposal-workspace', false)
        ->assertSee('data-proposal-writing-toolbar', false)
        ->assertSee('detailed-proposal-writing-toolbar', false)
        ->assertSee('proposal-writing-icon', false)
        ->assertSee('aria-label="Text style"', false)
        ->assertSee('aria-label="Lists"', false)
        ->assertSee('aria-label="History"', false)
        ->assertSee('data-writing-menu-toggle', false)
        ->assertSee('data-writing-image', false)
        ->assertSee('data-writing-table', false)
        ->assertSee('proposal-preview-dock', false)
        ->assertSee('id="proposal-preview-panel"', false)
        ->assertSee('Enlarge the paper preview')
        ->assertSee('Collapse preview')
        ->assertSee('Preview paper')
        ->assertDontSee('Refresh preview')
        ->assertSee('Retry preview')
        ->assertSee('x-show="previewError || validationMessage"', false)
        ->assertSee('@click="expandProposalPaperPreview()"', false)
        ->assertSee('Document zoom controls')
        ->assertSee('Zoom out')
        ->assertSee('Zoom in')
        ->assertDontSee('aria-label="Preview zoom"', false)
        ->assertSee('leader@g.batstate-u.edu.ph')
        ->assertSee('x-ref="introductionSection"', false)
        ->assertDontSee('Sources for this proposal')
        ->assertSee("openSourceWorkspace('search')", false)
        ->assertSee('Use AI')
        ->assertSee("requestRrlRevision('draft')", false)
        ->assertSee("requestRrlRevision('revise')", false)
        ->assertDontSee('Previously saved introduction text is retained here')
        ->assertSee('data-source-workspace', false)
        ->assertSee('role="dialog"', false)
        ->assertSee('id="proposal-source-dialog-heading"', false)
        ->assertSee('openSourceWorkspace', false)
        ->assertSee('Insert citation')
        ->assertSee('data-writing-cite', false)
        ->assertSee('Choose source')
        ->assertSee('Back to proposal sources')
        ->assertSee('Proposal sources')
        ->assertSee('Find sources')
        ->assertSee('Search filters')
        ->assertSee('Search in')
        ->assertDontSee('aria-label="Source collections"', false)
        ->assertSee('Loading sources')
        ->assertSee('All papers')
        ->assertSee('Open access')
        ->assertSee('View details')
        ->assertSee('Abstract or description')
        ->assertSee('Open publication website')
        ->assertSee('Add to proposal')
        ->assertDontSee('To cite your own text')
        ->assertSee('Include at least ten relevant studies or literature sources.')
        ->assertDontSee('Literature Assistant')
        ->assertDontSee('Proposal-aware search')
        ->assertSee('aria-label="Add Publication output"', false)
        ->assertDontSee('+ Add output')
        ->assertDontSee('Quantity and unit are optional.')
        ->assertDontSee('Quantity is optional for qualitative outcomes such as social and economic impact.')
        ->assertSee('College of Informatics and Computing Sciences')
        ->assertSee('BatStateU The NEU ARASOF-Nasugbu Campus')
        ->assertSee('From your profile')
        ->assertSee('Leave blank if not applicable')
        ->assertDontSeeText('The Proponent Agency line is intentionally left blank on the official form.')
        ->assertSee('III. Sustainable Development Goal')
        ->assertSee('SDG17:')
        ->assertSee('XIII. Duties and Responsibilities of each member:')
        ->assertDontSee('Choose images')
        ->assertSee('Add figures to any methodology part')
        ->assertSee('data-proposal-figure-section="rationale"', false)
        ->assertSee('data-proposal-figure-section="data_analysis"', false)
        ->assertSee('specific-methods-grid', false)
        ->assertSee('Method heading')
        ->assertSee('Add heading')
        ->assertSee('Add method')
        ->assertSee('XI. Review of Related Literature:')
        ->assertSee('Responsibility %')
        ->assertSee('Search project team')
        ->assertSee('No available project team member matches your search.')
        ->assertSee('Add from the project team')
        ->assertSee('Members already on the project staff list are hidden.')
        ->assertSee('External project staff')
        ->assertSee('No project staff added yet.')
        ->assertDontSeeText('Names follow the official uppercase format.')
        ->assertSeeText('Add a professional title such as Asst Prof. or Dr. when applicable.')
        ->assertSee('Leave blank when no professional title applies.')
        ->assertSee('Changes also update Project Details and the prepared-by name.')
        ->assertSee('Asst Prof.')
        ->assertSee('Enter the external staff member&rsquo;s optional professional title, name, email, and 11-digit contact number manually.', false)
        ->assertSee('Signature names')
        ->assertSee('data-revision-section="section-signatories"', false)
        ->assertSee('Names are filled automatically from defaults managed by the Research Head or Research Office Secretary.')
        ->assertDontSee('Preview content')
        ->assertDontSee('Download exact Word file')
        ->assertDontSee('Ctrl + S')
        ->assertSee('Changes save automatically.')
        ->assertSee('data-detailed-proposal-autosave="true"', false)
        ->assertSee('data-detailed-proposal-autosave-form', false)
        ->assertSee('data-detailed-proposal-completion-status', false);

    expect($response->getContent())
        ->and(substr_count($response->getContent(), 'id="detailed-proposal-tools-controls"'))->toBe(1)
        ->and($response->getContent())
        ->toContain('recheckCompletion: false')
        ->toContain('detailedProposalStarted: false')
        ->toContain('detailedProposalComplete: false');

    expect($response->getContent())
        ->toContain('id="proponent-department" name="proponent_department" type="text" maxlength="255"')
        ->not->toContain('id="proponent-department" name="proponent_department" type="text" required')
        ->toContain('id="proponent-college" name="proponent_college" type="text" required')
        ->not->toContain('id="checked-verified-by-name" name="checked_verified_by_name" type="text" maxlength="255"')
        ->not->toContain('id="recommending-approval-name" name="recommending_approval_name" type="text" maxlength="255"')
        ->not->toContain('id="approved-by-name" name="approved_by_name" type="text" maxlength="255"')
        ->toContain('id="leader-title" name="leader_title" type="text" maxlength="50"')
        ->toContain('id="leader-name" name="project_leader" type="text" required maxlength="120"')
        ->toContain('x-model="projectLeader" x-on:change="syncProjectLeader()"')
        ->not->toContain('id="leader-name" type="text" value="Faculty Project Leader" readonly')
        ->toContain('block h-11 w-full')
        ->toContain(':name="`staff[${index}][title]`"')
        ->toContain('method="POST" enctype="multipart/form-data"')
        ->toContain('id="leader-contact" name="leader_contact" type="tel" required maxlength="11" inputmode="numeric" pattern="[0-9]{11}"')
        ->toContain('placeholder="09XXXXXXXXX"');
});

test('detailed proposal citations link selected RRL text to one proposal library source and synchronize its reference', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            'title' => 'Participatory Coastal Monitoring',
            'authors' => 'Maria Santos',
            'description' => 'This study examines how local participation can strengthen the continuity of coastal monitoring activities.',
            'year' => 2025,
            'venue' => 'Coastal Research Journal',
            'doi' => '10.5555/coastal.monitoring.2025',
            'url' => 'https://doi.org/10.5555/coastal.monitoring.2025',
            'source' => 'OpenAlex',
            'type' => 'article',
        ])
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $sourceLinkId = $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated()
        ->json('source.id');
    $citation = [
        'id' => 'citation-1',
        'source_link_id' => $sourceLinkId,
        'literature_source_id' => $sourceId,
        'field' => 'related_literature',
        'selected_text' => 'Participatory coastal monitoring can improve the continuity of local research activities.',
        'locator' => 'p. 14',
        'created_at' => now()->toIso8601String(),
    ];
    $payload = ($this->payload)([
        'related_literature' => '<p>Participatory coastal monitoring can <strong>improve</strong> the continuity of local research activities.<span data-proposal-citation="'.$sourceLinkId.'"> [1]</span></p>',
        'literature_citations' => json_encode([$citation], JSON_THROW_ON_ERROR),
        'references' => '<p>[1] M. Santos, “Participatory Coastal Monitoring,” Coastal Research Journal, 2025.</p>',
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sourceData = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->value('source_data');

    expect(json_decode($sourceData['literature_citations'], true, flags: JSON_THROW_ON_ERROR))
        ->toMatchArray([$citation])
        ->and($sourceData['related_literature'])
        ->toContain('<strong>improve</strong>')
        ->toContain('data-proposal-citation="'.$sourceLinkId.'"')
        ->toContain('[1]')
        ->and($sourceData['references'])
        ->toContain('“Participatory Coastal Monitoring,”');

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $payload)
        ->assertOk()
        ->assertSee('[1]')
        ->assertSee('Participatory Coastal Monitoring');

    $documentResponse = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $payload)
        ->assertOk();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'detailed-proposal-citation-');
    file_put_contents($temporaryPath, $documentResponse->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue()
            ->and($archive->getFromName('word/document.xml'))
            ->toContain('[1]');
    } finally {
        $archive->close();
        unlink($temporaryPath);
    }

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('Draft from selected evidence')
        ->assertSee('Save source')
        ->assertSee('Insert citation')
        ->assertDontSee('Add reference only')
        ->assertSee('proposal-cite-selection', false)
        ->assertSee('literature_citations', false);
});

test('a custom research agenda survives saving, reopening, and previewing a detailed proposal', function () {
    $agenda = 'Community-led coastal resilience';
    $payload = ($this->payload)(['research_agenda' => $agenda, 'save_as_draft' => '1']);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertOk()
        ->assertJsonPath('saved_as_draft', false);

    $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('>Others</option>', false)
        ->assertSee('Specify your research agenda')
        ->assertSee('value="'.$agenda.'"', false)
        ->assertViewHas('sourceData', fn (array $sourceData): bool => $sourceData['research_agenda'] === $agenda);

    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft))
        ->assertOk()
        ->assertSee($agenda);
});

test('a complete detailed proposal autosave is promoted immediately', function () {
    $payload = ($this->payload)(['save_as_draft' => '1']);
    $payload['responsibilities'][0]['percentage_fixed'] = '1';
    $payload['responsibilities'][1]['percentage_fixed'] = '0';

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertOk()
        ->assertJsonPath('saved_as_draft', false);

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();

    expect($document->completed_at)->not->toBeNull()
        ->and(array_column($document->source_data['responsibilities'], 'percentage_fixed'))->toBe(['1', '0']);

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('Complete')
        ->assertViewHas('sourceData', fn (array $sourceData): bool => array_column($sourceData['responsibilities'], 'percentage_fixed') === ['1', '0'])
        ->assertSee('recheckCompletion: false', false);
});

test('autosave keeps a newly added collaborator when their required proposal details are incomplete', function () {
    $completePayload = ($this->payload)(['save_as_draft' => '1']);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $completePayload)
        ->assertOk()
        ->assertJsonPath('document_version', 1)
        ->assertJsonPath('saved_as_draft', false);

    $collaborator = User::factory()->create([
        'name' => 'New Proposal Collaborator',
        'email' => 'new.collaborator@g.batstate-u.edu.ph',
        'contact_number' => null,
    ]);
    $this->draft->members()->create([
        'user_id' => $collaborator->id,
        'name' => $collaborator->name,
        'email' => $collaborator->email,
        'accepted_at' => now(),
    ]);
    $payload = ($this->payload)([
        'document_version' => 1,
        'save_as_draft' => '1',
        'staff' => [
            ...$completePayload['staff'],
            [
                'title' => '',
                'name' => $collaborator->name,
                'email' => $collaborator->email,
                'contact' => '',
            ],
        ],
        'responsibilities' => [
            ...$completePayload['responsibilities'],
            [
                'name' => $collaborator->name,
                'percentage' => '',
                'duties' => '',
            ],
        ],
    ]);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertOk()
        ->assertJsonPath('document_version', 2)
        ->assertJsonPath('saved_as_draft', true);

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();
    $storedCollaborator = collect($document->source_data['staff'])->firstWhere('email', $collaborator->email);
    $storedResponsibility = collect($document->source_data['responsibilities'])->firstWhere('name', $collaborator->name);

    expect($document->completed_at)->toBeNull()
        ->and($storedCollaborator)->toMatchArray([
            'title' => '',
            'name' => $collaborator->name,
            'email' => $collaborator->email,
            'contact' => '',
        ])
        ->and($storedResponsibility)->toMatchArray([
            'name' => $collaborator->name,
            'percentage' => '',
            'duties' => '',
        ]);
});

test('detailed proposal structures and numbers objectives and quantified expected outputs', function () {
    $payload = ($this->payload)([
        'general_objective' => 'Improve the management of the campus library collection.',
        'specific_objectives' => [
            ['description' => 'Implement an automated book cataloging module.'],
            ['description' => 'Create circulation and user management features.'],
        ],
        'expected_outputs' => [
            'publication' => [[
                'quantity' => 1,
                'unit' => 'publication',
                'description' => 'in a peer-reviewed computing journal.',
            ]],
            'social_impact' => [[
                'quantity' => null,
                'unit' => '',
                'description' => 'Improved access to academic literature across campus.',
            ]],
        ],
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sourceData = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->value('source_data');

    expect($sourceData['general_objective'])->toBe('<p>Improve the management of the campus library collection.</p>')
        ->and($sourceData['specific_objectives'])->toMatchArray([
            ['description' => 'Implement an automated book cataloging module.'],
            ['description' => 'Create circulation and user management features.'],
        ])
        ->and($sourceData['expected_outputs']['publication'][0]['quantity'])->toBeNull()
        ->and($sourceData['expected_outputs']['publication'][0]['description'])->toBe('One (1) publication in a peer-reviewed computing journal.')
        ->and($sourceData['expected_outputs']['social_impact'][0]['quantity'])->toBeNull();

    $preview = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $payload)
        ->assertOk();

    $preview
        ->assertSee('General Objective:')
        ->assertSee('Implement an automated book cataloging module.')
        ->assertSee('One (1) publication')
        ->assertSee('Improved access to academic literature across campus.');

    $documentResponse = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $payload)
        ->assertOk();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'structured-detailed-proposal-');
    file_put_contents($temporaryPath, $documentResponse->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();
        $documentXml = $archive->getFromName('word/document.xml');
        $document = new DOMDocument;
        $document->loadXML($documentXml, LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $objectivesText = (string) $xpath->evaluate('string(//w:body/w:tbl[1]/w:tr[20])');
        $expectedOutputText = (string) $xpath->evaluate('string(//w:body/w:tbl[1]/w:tr[21])');

        expect($objectivesText)
            ->toContain('1. Implement an automated book cataloging module.')
            ->toContain('2. Create circulation and user management features.');
        expect($expectedOutputText)
            ->toContain('One (1) publication');
    } finally {
        $archive->close();

        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('detailed proposal supports any number of separately worded specific-method groups', function () {
    $payload = ($this->payload)([
        'specific_objectives' => [
            ['description' => 'Implement an automated book cataloging module.'],
        ],
        'specific_method_objectives' => [
            [
                'heading' => 'To build the cataloging and search module.',
                'methods' => [
                    ['description' => 'Develop an indexed search engine for title, author, ISBN, and shelf-location queries.'],
                    ['description' => 'Integrate barcode and QR-code scanning for inventory and circulation workflows.'],
                ]],
            [
                'heading' => 'To establish the circulation and user-management module.',
                'methods' => [
                    ['description' => 'Build role-based profiles with loan limits, histories, and holds.'],
                    ['description' => 'Test borrowing, returns, renewals, and overdue fine scenarios.'],
                ]],
        ],
        'methodology' => [
            'research_design' => 'The project uses an iterative system-development design.',
            'specific_methods' => 'This hidden value is replaced by the structured method groups.',
            'data_analysis' => 'The team will summarize functional and usability test results.',
        ],
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sourceData = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->value('source_data');

    expect($sourceData['specific_method_objectives'])->toMatchArray([
        [
            'heading' => 'To build the cataloging and search module.',
            'methods' => [
                ['description' => 'Develop an indexed search engine for title, author, ISBN, and shelf-location queries.'],
                ['description' => 'Integrate barcode and QR-code scanning for inventory and circulation workflows.'],
            ]],
        [
            'heading' => 'To establish the circulation and user-management module.',
            'methods' => [
                ['description' => 'Build role-based profiles with loan limits, histories, and holds.'],
                ['description' => 'Test borrowing, returns, renewals, and overdue fine scenarios.'],
            ]],
    ])
        ->and($sourceData['methodology']['specific_methods'])
        ->toContain('<strong>A. To build the cataloging and search module.</strong>')
        ->toContain('<strong>B. To establish the circulation and user-management module.</strong>')
        ->toContain('<ol><li>Develop an indexed search engine')
        ->toContain('<li>Test borrowing, returns, renewals, and overdue fine scenarios.</li>');

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $payload)
        ->assertOk()
        ->assertSee('A. To build the cataloging and search module.')
        ->assertSee('Develop an indexed search engine for title, author, ISBN, and shelf-location queries.')
        ->assertSee('B. To establish the circulation and user-management module.')
        ->assertSee('Test borrowing, returns, renewals, and overdue fine scenarios.');

    $documentResponse = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $payload)
        ->assertOk();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'specific-method-objectives-');
    file_put_contents($temporaryPath, $documentResponse->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();
        $document = new DOMDocument;
        $document->loadXML($archive->getFromName('word/document.xml'), LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $methodologyText = (string) $xpath->evaluate('string(//w:body/w:tbl[1]/w:tr[23])');

        expect($methodologyText)
            ->toContain('A. To build the cataloging and search module.')
            ->toContain('1. Develop an indexed search engine for title, author, ISBN, and shelf-location queries.')
            ->toContain('B. To establish the circulation and user-management module.')
            ->toContain('2. Test borrowing, returns, renewals, and overdue fine scenarios.');
    } finally {
        $archive->close();

        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('legacy specific-method text remains available when a structured method group has not been saved yet', function () {
    $legacyMethods = '<p><strong>A. Implement an automated book cataloging module.</strong></p><ol><li>Develop an indexed search engine.</li><li>Test cataloging workflows.</li></ol>';
    $payload = ($this->payload)([
        'specific_objectives' => [
            ['description' => 'Implement an automated book cataloging module.'],
        ],
        'methodology' => [
            'research_design' => 'The project uses an iterative system-development design.',
            'specific_methods' => $legacyMethods,
            'data_analysis' => 'The team will summarize functional and usability test results.',
        ],
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sourceData = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->value('source_data');

    expect($sourceData['specific_method_objectives'])->toBe([])
        ->and($sourceData['methodology']['specific_methods'])
        ->toContain('<strong>A. Implement an automated book cataloging module.</strong>')
        ->toContain('<li>Develop an indexed search engine.</li>')
        ->toContain('<li>Test cataloging workflows.</li>');
});

test('legacy objective headings and plain output fields never expose rich text markup', function () {
    $payload = ($this->payload)([
        'general_objective' => '',
        'specific_objectives' => [
            ['description' => '<p>General Objective:</p>'],
            ['description' => '<p>Design and deploy a web-based Book Management System.</p>'],
            ['description' => '<p>Specific Objectives:</p>'],
            ['description' => '<p>Implement automated cataloging.</p>'],
            ['description' => '<p>Create circulation management.</p>'],
        ],
        'expected_outputs' => [
            'publication' => [[
                'quantity' => 1,
                'unit' => 'publication',
                'description' => '<p>in a peer-reviewed technology journal.</p>',
            ]],
        ],
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sourceData = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->value('source_data');

    expect($sourceData['general_objective'])->toBe('<p>Design and deploy a web-based Book Management System.</p>')
        ->and($sourceData['specific_objectives'])->toMatchArray([
            ['description' => 'Implement automated cataloging.'],
            ['description' => 'Create circulation management.'],
        ])
        ->and($sourceData['expected_outputs']['publication'][0]['description'])->toBe('One (1) publication in a peer-reviewed technology journal.');
});

test('detailed proposal preserves only approved semantic formatting', function () {
    $payload = ($this->payload)([
        'executive_brief' => '<p><strong>Important</strong> <span style="font-family: Comic Sans; color: red">library result</span><script>alert(1)</script></p>',
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $sourceData = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->value('source_data');

    expect($sourceData['executive_brief'])
        ->toBe('<p><strong>Important</strong> library result</p>')
        ->not->toContain('font-family')
        ->not->toContain('script');

    $documentResponse = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $payload)
        ->assertOk();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'formatted-detailed-proposal-');
    file_put_contents($temporaryPath, $documentResponse->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();
        $document = new DOMDocument;
        $document->loadXML($archive->getFromName('word/document.xml'), LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $importantRun = $xpath->query('//w:r[w:t = "Important"]')->item(0);

        expect($importantRun)->not->toBeNull()
            ->and($xpath->query('w:rPr/w:b', $importantRun)->length)->toBe(1)
            ->and($xpath->evaluate('string(w:rPr/w:rFonts/@w:ascii)', $importantRun))->toBe('Times New Roman');
    } finally {
        $archive->close();

        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('detailed proposal contact numbers must contain exactly 11 digits', function () {
    $payload = ($this->payload)([
        'leader_contact' => '0917123456',
        'staff' => [[
            'name' => 'Research Staff Member',
            'email' => 'staff@g.batstate-u.edu.ph',
            'contact' => '0918765432A',
        ]],
    ]);

    $response = $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect();

    $errors = $response->getSession()->get('errors')['default']['messages'];

    expect(array_keys($errors))
        ->toContain('leader_contact')
        ->toContain('staff.0.contact');
});

test('narrative tables survive autosave reopening preview and Word export with approved formatting', function () {
    $table = '<table style="width:9999px" onmouseover="alert(1)"><tbody><tr><th>Measure</th><th>Source</th></tr><tr><td><strong>Coastal monitoring</strong></td><td><em>Local monitors</em><script>alert(1)</script></td></tr></tbody></table>';
    $payload = ($this->payload)([
        'rationale' => '<p>Before the study table.</p>'.$table.'<p>After the study table.</p>',
        'responsibilities' => [
            ['name' => 'Faculty Project Leader', 'percentage' => 60, 'duties' => '<p>Leader duties table.</p>'.$table],
            ['name' => 'Research Staff Member', 'percentage' => 40, 'duties' => 'Coordinates field data collection.'],
        ],
    ]);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), [...$payload, 'save_as_draft' => 1])
        ->assertSuccessful();

    $document = $this->draft->documents()->where('document_type', config('proposal_papers.detailed-proposal.document_type'))->firstOrFail();
    $rationale = $document->source_data['rationale'];
    expect($rationale)->toContain('<table><tbody>', '<th>Measure</th>', '<strong>Coastal monitoring</strong>', '<em>Local monitors</em>')
        ->not->toContain('onmouseover', '9999px', 'alert(1)');

    $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertSuccessful()
        ->assertViewHas('sourceData', fn (array $data): bool => $data['rationale'] === $rationale);

    $resumed = [...$document->source_data, 'document_version' => $document->lock_version];
    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $resumed)
        ->assertSuccessful()
        ->assertSeeInOrder(['Before the study table.', '<th>Measure</th>', '<em>Local monitors</em>', 'After the study table.'], false)
        ->assertSeeInOrder(['Leader duties table.', '<th>Measure</th>', '<em>Local monitors</em>'], false)
        ->assertDontSee('onmouseover', false);

    $response = $this->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $resumed)->assertSuccessful();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'proposal-table-test-');
    file_put_contents($temporaryPath, $response->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();
        $xml = new DOMDocument;
        $xml->loadXML($archive->getFromName('word/document.xml'), LIBXML_NONET);
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $nestedTable = $xpath->query('//w:tc/w:tbl[w:tr/w:tc/w:p/w:r/w:t="Measure"]')->item(0);

        expect($nestedTable)->not->toBeNull()
            ->and($xpath->query('w:tr', $nestedTable)->length)->toBe(2)
            ->and($xpath->query('w:tr[2]/w:tc', $nestedTable)->length)->toBe(2)
            ->and($xpath->query('w:tr[1]/w:trPr/w:tblHeader', $nestedTable)->length)->toBe(1)
            ->and($xpath->query('w:tr/w:tc/w:p/w:r[w:t="Measure"]/w:rPr/w:b', $nestedTable)->length)->toBe(1)
            ->and($xpath->query('w:tr/w:tc/w:p/w:r[w:t="Coastal monitoring"]/w:rPr/w:b', $nestedTable)->length)->toBe(1)
            ->and($xpath->query('w:tr/w:tc/w:p/w:r[w:t="Local monitors"]/w:rPr/w:i', $nestedTable)->length)->toBe(1)
            ->and($xpath->evaluate('string(preceding-sibling::w:p[1])', $nestedTable))->toBe('Before the study table.')
            ->and($xpath->evaluate('string(following-sibling::w:p[last()])', $nestedTable))->toBe('After the study table.');
    } finally {
        $archive->close();
        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('the college is restored from the signed in user while department may remain blank', function () {
    $payload = ($this->payload)([
        'proponent_department' => '',
        'proponent_college' => '',
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertSessionHasNoErrors();

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();

    expect($document->source_data['proponent_department'])->toBe('')
        ->and($document->source_data['proponent_college'])->toBe($this->faculty->college);
});

test('the leader contact number is restored from the signed in user when left blank', function () {
    $this->faculty->forceFill(['contact_number' => '09170000001'])->save();
    $payload = ($this->payload)(['leader_contact' => '']);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertSessionHasNoErrors();

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();

    expect($document->source_data['leader_contact'])->toBe('09170000001');
});

test('the detailed proposal editor previews the saved profile contact number for the leader', function () {
    $this->faculty->forceFill(['contact_number' => '09170000002'])->save();

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('\u0022leader_contact\u0022:\u002209170000002\u0022', false);
});

test('detailed proposal headings and revision sections match the official template', function () {
    $archive = new ZipArchive;
    expect($archive->open(config('detailed_proposal.template_path')))->toBeTrue();
    try {
        $document = new DOMDocument;
        $document->loadXML($archive->getFromName('word/document.xml'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $templateHeadings = [];
        foreach ($xpath->query('//w:body//w:p') as $paragraph) {
            $text = implode('', array_map(fn (DOMNode $node): string => $node->textContent, iterator_to_array($xpath->query('.//w:t', $paragraph))));
            if (preg_match('/^([IVX]+)\.\s*([^:]+):/u', trim($text), $matches)) {
                $templateHeadings[] = $matches[1].'. '.trim($matches[2]).':';
            }
        }
    } finally {
        $archive->close();
    }
    expect($templateHeadings)->toHaveCount(17)->toBe(array_values(config('detailed_proposal.section_headings')));
    $sections = app(ProposalRevisionSectionCatalog::class)->forType(ProposalVersionFile::TYPE_DETAILED_PROPOSAL);
    expect(array_column(array_slice($sections, 0, 17), 'label'))->toBe($templateHeadings);
    $editorSections = array_map(fn (array $section): string => 'data-revision-section="'.$section['value'].'"', array_slice($sections, 0, 17));
    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()->assertSeeInOrder($editorSections, false)
        ->assertDontSee('XI. Introduction')->assertDontSee('V–VI.');
    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), ($this->payload)())
        ->assertOk()->assertSeeInOrder($templateHeadings)
        ->assertSee('Community coastal monitoring benefits from an integrated local research approach.')
        ->assertSee('Recent coastal monitoring studies demonstrate the value of participatory data collection.')
        ->assertDontSee('XI. Introduction:')->assertDontSee('Related Studies and Literature:');
});

test('review of related literature can be completed without separate introduction text', function (string $openingText) {
    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)(['introduction' => $openingText]))
        ->assertRedirect()->assertSessionHasNoErrors();
    $document = $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)->sole();
    expect($document->source_data['related_literature'])->toContain('Recent coastal monitoring studies')
        ->and($document->completed_at)->not->toBeNull();
})->with(['', '<p><br></p>']);

test('attachment references stay compact in the editor without blue panels or duplicate inputs', function () {
    $response = $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('Provided in Work Plan (Form A).')
        ->assertSee('Provided in Line-Item Budget (Form B).')
        ->assertSee('Provided in Curriculum Vitae (Form C).')
        ->assertDontSee('Complete this section in the Work Plan paper.')
        ->assertDontSee('totals come from the Line-Item Budget paper.')
        ->assertDontSee('Complete this section in the Curriculum Vitae paper.');

    $document = new DOMDocument;
    @$document->loadHTML($response->getContent());
    $xpath = new DOMXPath($document);
    expect($xpath->query('//*[@data-proposal-attachment-reference]')->length)->toBe(3);
    foreach (['work-plan', 'budget', 'curriculum-vitae'] as $section) {
        $reference = $xpath->query('//*[@data-revision-section="section-'.$section.'"][@data-proposal-attachment-reference]')->item(0);
        expect($reference)->not->toBeNull()
            ->and($reference->textContent)->toContain(config('detailed_proposal.section_headings.'.$section))
            ->and($reference->getAttribute('class'))->not->toContain('bg-blue', 'text-blue', 'rounded', 'p-5')
            ->and($xpath->query('.//input|.//textarea|.//select', $reference)->length)->toBe(0);
    }
});

test('the preview mirrors the official bordered form layout', function () {
    $response = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), ($this->payload)())
        ->assertOk()
        ->assertSee('detailed-proposal-table')
        ->assertSee('data-proposal-preview-section="rationale"', false)
        ->assertSee('data-proposal-preview-section="related-literature"', false)
        ->assertSee('data-proposal-preview-section="methodology-research_design"', false)
        ->assertSee('data-proposal-preview-section="responsibilities"', false)
        ->assertSee('images/batstateu-logo.png')
        ->assertSee('Reference No.: BatStateU-FO-RES-02')
        ->assertSee('Effectivity Date: August 22, 2023')
        ->assertSee('Revision No.: 04')
        ->assertSee('DETAILED RESEARCH PROPOSAL')
        ->assertSee('I. Research Project Title:')
        ->assertSee('Community Coastal Research')
        ->assertSee('II. BatStateU Research Agenda:')
        ->assertSee('III. Sustainable Development Goal:')
        ->assertSee('SDG17: Partnerships for the Goals')
        ->assertSee('IV. Project Leader:')
        ->assertSee('Project Staff (s):')
        ->assertSee('Asst Prof. FACULTY PROJECT LEADER')
        ->assertSee('Dr. RESEARCH STAFF MEMBER')
        ->assertSee('staff@g.batstate-u.edu.ph')
        ->assertSee('V. Proponent Agency:')
        ->assertSee('VI. Cooperating Agency:')
        ->assertSee('Municipality of Nasugbu')
        ->assertSee('VII. Executive Brief:')
        ->assertSee('VIII. Rationale:')
        ->assertSee('IX. Objectives of the Project:')
        ->assertSee('X. Expected Output of the Project:')
        ->assertSee('One peer-reviewed journal article')
        ->assertSee('XI. Review of Related Literature:')
        ->assertDontSee('Related Studies and Literature:')
        ->assertSee('XII. Methodology:')
        ->assertSee('XIII. Duties and Responsibilities of each member:')
        ->assertSee('FACULTY PROJECT LEADER (60%)')
        ->assertSee('XIV. Major Activities/Workplan (Gantt Chart):')
        ->assertSee('See attached Form A')
        ->assertSee('XV. Line-Item Budget:')
        ->assertSee('See attached Form B')
        ->assertSee('Maintenance and Operating Expenses')
        ->assertSee('Capital Outlay and Equipment')
        ->assertSee('XVI. References:')
        ->assertSee('XVII. Curriculum Vitae:')
        ->assertSee('See attached Form C')
        ->assertSee('Data Privacy Act of 2012')
        ->assertSee('To be accomplished by the Research Office')
        ->assertSee('To be accomplished by the Researcher/s')
        ->assertSee('Head, Research Office')
        ->assertSee('Vice Chancellor for Research Development and Extension Services')
        ->assertSee('Asst. Prof. DJOANNA MARIE V. SALAC')
        ->assertSee('Dr. FROILAN G. DESTREZA')
        ->assertSee('Assoc. Prof. ALBERTSON D. AMANTE')
        ->assertSee('Tracking No.________________')
        ->assertSee('Page 1 of 1')
        ->assertSee('detailed-proposal-page-number');

    $content = $response->getContent();

    expect(substr_count($content, '☒'))->toBe(4)
        ->and(substr_count($content, '☐'))->toBe(17)
        ->and(substr_count($content, 'Php 0.00'))->toBe(2)
        ->and($content)->not->toContain('Batangas State University, The National Engineering University')
        ->and($content)->not->toContain('Vice President/Vice Chancellor for Research Development and Extension Services')
        ->and($content)->not->toContain('detailed-proposal-signature-line');

    expect(file_get_contents(resource_path('css/detailed-proposal-print.css')))
        ->toContain('margin-left: 0.55in')
        ->toContain('detailed-proposal-note-indented { padding-left: 0.3in; }')
        ->toContain('detailed-proposal-note-detail { padding-left: 0.55in; }')
        ->toContain('-webkit-box-decoration-break: clone;')
        ->toContain('box-decoration-break: clone;')
        ->toContain('break-inside: auto;')
        ->toContain('page-break-inside: auto;')
        ->toContain('orphans: 2; widows: 2;')
        ->toContain('text-decoration: underline;')
        ->toContain('zoom: 1 !important;');
});

test('an incomplete detailed proposal can be previewed but not downloaded', function () {
    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), [])
        ->assertOk()
        ->assertSee('DETAILED RESEARCH PROPOSAL');

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), [])
        ->assertSessionHasErrors();
});

test('structured detailed proposal data saves, resumes, and observes optimistic locking', function () {
    $payload = ($this->payload)();

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertSessionHas('success', 'Detailed Research Proposal saved.');

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();

    expect($document->completed_at)->not->toBeNull()
        ->and($document->source_data['sdgs'])->toBe([1, 10, 17])
        ->and($document->source_data['leader_title'])->toBe('Asst Prof.')
        ->and($document->source_data['staff'][0]['title'])->toBe('Dr.')
        ->and($document->source_data['staff'][0]['email'])->toBe('staff@g.batstate-u.edu.ph')
        ->and($document->source_data['checked_verified_by_name'])->toBe('Asst. Prof. DJOANNA MARIE V. SALAC')
        ->and($document->source_data['recommending_approval_name'])->toBe('Dr. FROILAN G. DESTREZA')
        ->and($document->source_data['approved_by_name'])->toBe('Assoc. Prof. ALBERTSON D. AMANTE')
        ->and($document->source_data)->not->toHaveKeys(['project_title', 'project_leader']);

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('Municipality of Nasugbu')
        ->assertSee('Coastal monitoring dashboard');

    $stalePayload = $payload;
    $stalePayload['executive_brief'] = 'A stale overwrite.';

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $stalePayload)
        ->assertSessionHasErrors('document_version');
});

test('detailed proposal autosave promotes complete content without duplicating unchanged versions', function () {
    $payload = ($this->payload)(['save_as_draft' => '1']);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertOk()
        ->assertJsonPath('message', 'Detailed Research Proposal saved.')
        ->assertJsonPath('document_version', 1)
        ->assertJsonPath('draft_version', 0)
        ->assertJsonPath('saved_as_draft', false);

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();

    expect($document->completed_at)->not->toBeNull()
        ->and($document->lock_version)->toBe(1);

    $document->update([
        'file_path' => 'proposal-drafts/revision/detailed-proposal.docx',
        'original_filename' => 'detailed-proposal.docx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'file_size' => 1024,
        'checksum' => hash('sha256', 'detailed proposal'),
    ]);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), [
            ...$payload,
            'document_version' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('document_version', 1);

    expect($document->fresh()->file_path)->toBe('proposal-drafts/revision/detailed-proposal.docx');
});

test('detailed proposal autosave retains the literature assistant research trail', function () {
    $history = [[
        'id' => 'book-management-search-1',
        'query' => 'web based book management system library circulation',
        'context' => ['Project title', 'Specific objectives'],
        'result_count' => 12,
        'searched_at' => now()->toIso8601String(),
    ]];
    $payload = ($this->payload)([
        'save_as_draft' => '1',
        'literature_research_history' => json_encode($history, JSON_THROW_ON_ERROR),
    ]);

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertOk();

    $document = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->sole();

    expect(json_decode($document->source_data['literature_research_history'], true, 512, JSON_THROW_ON_ERROR))
        ->toBe($history);
});

test('detailed proposal autosave retains structured literature citations', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            'title' => 'Community Coastal Evidence',
            'authors' => 'R. Cruz',
            'description' => 'Community involvement supports the continuity of coastal monitoring practices.',
            'year' => 2025,
            'venue' => 'Coastal Evidence Review',
            'doi' => '10.5555/coastal.evidence.2025',
            'url' => 'https://doi.org/10.5555/coastal.evidence.2025',
            'source' => 'OpenAlex',
            'type' => 'article',
        ])
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $sourceLinkId = $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated()
        ->json('source.id');
    $citation = [
        'id' => 'autosave-citation',
        'source_link_id' => $sourceLinkId,
        'literature_source_id' => $sourceId,
        'field' => 'related_literature',
        'selected_text' => 'Community involvement supports the continuity of coastal monitoring practices.',
        'locator' => '',
        'created_at' => now()->toIso8601String(),
    ];
    $introductionCitation = [
        ...$citation,
        'id' => 'introduction-citation',
        'field' => 'introduction',
        'selected_text' => 'Coastal monitoring benefits from sustained community participation.',
        'locator' => 'p. 14',
    ];
    $submittedCitations = [
        $citation,
        [...$citation, 'id' => 'duplicate-autosave-citation'],
        $introductionCitation,
    ];

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'save_as_draft' => '1',
            'introduction' => '<p>Coastal monitoring benefits from sustained community participation.<span data-proposal-citation="'.$sourceLinkId.'"> [1]</span></p>',
            'related_literature' => '<p>Community involvement supports the continuity of coastal monitoring practices.<span data-proposal-citation="'.$sourceLinkId.'"> [1]</span></p>',
            'literature_citations' => json_encode($submittedCitations, JSON_THROW_ON_ERROR),
        ]))
        ->assertOk()
        ->assertJsonPath('saved_as_draft', false);

    $document = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->sole();

    $storedCitations = json_decode($document->source_data['literature_citations'], true, flags: JSON_THROW_ON_ERROR);

    expect($storedCitations)
        ->toHaveCount(2)
        ->and($storedCitations[0])
        ->toMatchArray($citation)
        ->and($storedCitations[1])
        ->toMatchArray($introductionCitation);
});

test('detailed proposal autosave preserves legacy reference-only content', function () {
    $sourceId = $this->actingAs($this->faculty)
        ->postJson(route('research-support.literature-library.store'), [
            'title' => 'Digital Library Processing',
            'authors' => 'R. Cruz',
            'description' => 'Digital systems can support consistent library processing and record retrieval.',
            'year' => 2025,
            'venue' => 'Library Systems Review',
            'doi' => '10.5555/digital.library.2025',
            'url' => 'https://doi.org/10.5555/digital.library.2025',
            'source' => 'OpenAlex',
            'type' => 'article',
        ])
        ->assertCreated()
        ->json('source.id');
    $source = LiteratureSource::query()->findOrFail($sourceId);
    $sourceLinkId = $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.literature-sources.store', [$this->draft, $source]))
        ->assertCreated()
        ->json('source.id');
    $reference = '<p>[1] R. Cruz, “Digital Library Processing,” Library Systems Review, 2025.</p>';
    $citation = [[
        'id' => 'reference-only-citation',
        'source_link_id' => $sourceLinkId,
        'literature_source_id' => $sourceId,
        'field' => 'references',
        'selected_text' => '',
        'locator' => '',
        'created_at' => now()->toIso8601String(),
    ]];

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'save_as_draft' => '1',
            'references' => $reference,
            'literature_citations' => json_encode($citation, JSON_THROW_ON_ERROR),
        ]))
        ->assertOk()
        ->assertJsonPath('saved_as_draft', false);

    $document = $this->draft->documents()
        ->where('document_type', config('proposal_papers.detailed-proposal.document_type'))
        ->sole();

    expect($document->source_data['references'])
        ->toBe($reference)
        ->and(json_decode($document->source_data['literature_citations'], true, flags: JSON_THROW_ON_ERROR))
        ->toMatchArray($citation);
});

test('detailed proposal preview returns structured validation errors to the editor', function () {
    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), [
            'leader_email' => 'invalid-email',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('leader_email');
});

test('detailed proposal requests reject image paths outside the authorized draft', function (string $action) {
    $foreignPath = 'proposal-drafts/another-private-draft/private-figure.png';
    Storage::disk('local')->put($foreignPath, UploadedFile::fake()->image('private-figure.png', 37, 29)->getContent());
    $payload = ($this->payload)([
        'methodology_images_present' => '1',
        'methodology_images' => [[
            'id' => Str::uuid()->toString(),
            'section' => 'research_design',
            'alignment' => 'center',
            'size' => 'medium',
            'caption' => 'Foreign image',
            'stored_path' => $foreignPath,
            'mime_type' => 'image/png',
        ]],
    ]);

    $this->actingAs($this->faculty)
        ->json($action === 'update' ? 'PUT' : 'POST', route('faculty.proposal-drafts.detailed-proposal.'.$action, $this->draft), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('methodology_images.0.image');
})->with(['preview', 'download', 'update']);

test('a missing figure upload cannot silently shift the autosave image identities', function () {
    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'methodology_images_present' => '1',
            'methodology_images' => [
                [
                    'client_id' => 'missing-image',
                    'section' => 'research_design',
                    'alignment' => 'center',
                    'size' => 'medium',
                    'caption' => 'Missing image',
                ],
                [
                    'client_id' => 'uploaded-image',
                    'section' => 'research_design',
                    'alignment' => 'center',
                    'size' => 'medium',
                    'caption' => 'Uploaded image',
                    'image' => UploadedFile::fake()->image('uploaded.png'),
                ],
            ],
        ]), ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('methodology_images.0.image');

    expect($this->draft->documents()->exists())->toBeFalse();
});

test('detailed proposal auto-save synchronizes saved methodology images', function () {
    $payload = ($this->payload)([
        'save_as_draft' => '1',
        'methodology_images_present' => '1',
        'methodology_images' => [[
            'client_id' => 'methodology-image-client-1',
            'section' => 'research_design',
            'alignment' => 'center',
            'size' => 'medium',
            'caption' => 'Community coastal monitoring workflow',
            'image' => UploadedFile::fake()->image('coastal-workflow.png', 1200, 800),
        ]],
    ]);

    $response = $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload, [
            'Accept' => 'application/json',
        ])
        ->assertOk()
        ->assertJsonPath('methodology_images.0.client_id', 'methodology-image-client-1');

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();
    $image = $document->source_data['methodology_images'][0];

    $response->assertJsonPath('methodology_images.0.id', $image['id'])
        ->assertJsonPath(
            'methodology_images.0.url',
            route('faculty.proposal-drafts.detailed-proposal.methodology-images.show', [$this->draft, $image['id'], 'preview' => 1]),
        );
});

test('the project leader can be edited from the detailed proposal and stays in shared project details', function () {
    $payload = ($this->payload)([
        'draft_version' => 0,
        'project_leader' => 'Updated Project Leader',
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertSessionHas('success', 'Detailed Research Proposal saved.');

    $this->draft->refresh();
    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();

    expect($this->draft->project_leader)->toBe('Updated Project Leader')
        ->and($this->draft->lock_version)->toBe(1)
        ->and($document->source_data)->not->toHaveKey('project_leader');
});

test('methodology visuals can be saved, positioned, previewed, and included in the Word document', function () {
    $payload = ($this->payload)([
        'methodology_images_present' => '1',
        'methodology_images' => [[
            'section' => 'research_design',
            'alignment' => 'center',
            'size' => 'medium',
            'caption' => 'Community coastal monitoring workflow',
            'image' => UploadedFile::fake()->image('coastal-workflow.png', 1200, 800),
        ]],
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertRedirect(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertSessionHasNoErrors();

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();
    $image = $document->source_data['methodology_images'][0];

    expect($image)
        ->toMatchArray([
            'section' => 'research_design',
            'alignment' => 'center',
            'size' => 'medium',
            'caption' => 'Community coastal monitoring workflow',
        ]);
    Storage::disk('local')->assertExists($image['path']);

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.methodology-images.show', [$this->draft, $image['id']]))
        ->assertOk()
        ->assertHeader('content-type', 'image/png');

    $otherFaculty = User::factory()->create();
    $otherFaculty->assignRole('faculty');
    $this->actingAs($otherFaculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.methodology-images.show', [$this->draft, $image['id']]))
        ->assertForbidden();

    $preview = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), ($this->payload)())
        ->assertOk()
        ->assertSee('Figure 1. Community coastal monitoring workflow')
        ->assertSee(route('faculty.proposal-drafts.detailed-proposal.methodology-images.show', [$this->draft, $image['id'], 'preview' => 1]))
        ->assertSee('media="print"', false);
    $previewContent = $preview->getContent();

    expect(strpos($previewContent, 'XII. Methodology:'))
        ->toBeLessThan(strpos($previewContent, 'Research Design'))
        ->and(strpos($previewContent, 'Research Design'))
        ->toBeLessThan(strpos($previewContent, 'src="'.route('faculty.proposal-drafts.detailed-proposal.methodology-images.show', [$this->draft, $image['id'], 'preview' => 1]).'"'))
        ->and(strpos($previewContent, 'src="'.route('faculty.proposal-drafts.detailed-proposal.methodology-images.show', [$this->draft, $image['id'], 'preview' => 1]).'"'))
        ->toBeLessThan(strpos($previewContent, 'Figure 1. Community coastal monitoring workflow'))
        ->and(strpos($previewContent, 'Figure 1. Community coastal monitoring workflow'))
        ->toBeLessThan(strpos($previewContent, 'The study uses a sequential mixed-method research design.'));

    $response = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), ($this->payload)())
        ->assertOk();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'detailed-proposal-image-test-');
    file_put_contents($temporaryPath, $response->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();

        $documentXml = $archive->getFromName('word/document.xml');
        $document = new DOMDocument;
        $document->loadXML($documentXml, LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xpath->registerNamespace('pic', 'http://schemas.openxmlformats.org/drawingml/2006/picture');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $embeddedImage = $xpath->query('//w:body/w:tbl[1]/w:tr[23]//a:blip')->item(0);
        $imageOutline = $xpath->query('ancestor::pic:pic/pic:spPr/a:ln', $embeddedImage)->item(0);
        $imageParagraph = $xpath->query('//w:body/w:tbl[1]/w:tr[23]//w:p[w:r/w:drawing]')->item(0);
        $figureTitleParagraph = $xpath->query('following-sibling::w:p[1]', $imageParagraph)->item(0);

        expect($archive->getFromName('word/media/methodology-'.$image['id'].'-1.png'))->not->toBeFalse()
            ->and($embeddedImage)->not->toBeNull()
            ->and($xpath->evaluate('string(@r:embed)', $embeddedImage))->toStartWith('rId')
            ->and($xpath->evaluate('string(@w)', $imageOutline))->toBe('12700')
            ->and($xpath->evaluate('string(a:solidFill/a:srgbClr/@val)', $imageOutline))->toBe('000000')
            ->and($xpath->evaluate('string(w:pPr/w:jc/@w:val)', $imageParagraph))->toBe('center')
            ->and(trim($xpath->evaluate('string(preceding-sibling::w:p[1])', $imageParagraph)))->toBe('Research Design')
            ->and(trim($xpath->evaluate('string(.)', $figureTitleParagraph)))->toBe('Figure 1. Community coastal monitoring workflow')
            ->and(trim($xpath->evaluate('string(following-sibling::w:p[1])', $figureTitleParagraph)))->toBe('The study uses a sequential mixed-method research design.');
    } finally {
        $archive->close();

        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('removed figures stay out of the preview even before the detailed proposal is saved', function () {
    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'methodology_images_present' => '1',
            'methodology_images' => [
                [
                    'section' => 'research_design',
                    'alignment' => 'center',
                    'size' => 'medium',
                    'caption' => 'Removed workflow figure',
                    'image' => UploadedFile::fake()->image('workflow.png'),
                ],
                [
                    'section' => 'data_analysis',
                    'alignment' => 'center',
                    'size' => 'medium',
                    'caption' => 'Retained analysis figure',
                    'image' => UploadedFile::fake()->image('analysis.png'),
                ],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)
        ->sole();
    $images = $document->source_data['methodology_images'];

    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), ($this->payload)([
        'methodology_images_present' => '1',
        'methodology_images' => [$images[1]],
    ]))
        ->assertOk()
        ->assertDontSee('Removed workflow figure')
        ->assertSee('Figure 1. Retained analysis figure');

    $clearedPayload = ($this->payload)([
        'document_version' => $document->lock_version,
        'methodology_images_present' => '1',
        'methodology_images' => [],
    ]);
    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $clearedPayload)
        ->assertOk()
        ->assertDontSee('Removed workflow figure')
        ->assertDontSee('Retained analysis figure')
        ->assertDontSee('data:image/png;base64,', false);

    expect($document->fresh()->source_data['methodology_images'])->toHaveCount(2);

    $this->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $clearedPayload)
        ->assertSessionHasNoErrors();

    expect($document->fresh()->source_data['methodology_images'])->toBe([]);

    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), ($this->payload)())
        ->assertOk()
        ->assertDontSee('Removed workflow figure')
        ->assertDontSee('Retained analysis figure');
});

test('the generated Word file preserves every unrelated official package part and fills the exact form', function () {
    $response = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), ($this->payload)())
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
        ->assertDownload('community-coastal-research-detailed-research-proposal.docx');

    $temporaryPath = tempnam(sys_get_temp_dir(), 'detailed-proposal-test-');
    file_put_contents($temporaryPath, $response->streamedContent());
    $generatedArchive = new ZipArchive;
    $templateArchive = new ZipArchive;

    try {
        expect($generatedArchive->open($temporaryPath))->toBeTrue()
            ->and($templateArchive->open(config('detailed_proposal.template_path')))->toBeTrue();

        $documentXml = $generatedArchive->getFromName('word/document.xml');
        $settingsXml = $generatedArchive->getFromName('word/settings.xml');
        $document = new DOMDocument;
        $document->loadXML($documentXml, LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('w14', 'http://schemas.microsoft.com/office/word/2010/wordml');
        $xpath->registerNamespace('wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing');
        $rows = $xpath->query('//w:body/w:tbl[1]/w:tr');
        $checkboxes = $xpath->query('//w:body/w:tbl[1]/w:tr[position() >= 6 and position() <= 14]//w14:checkbox');
        $checkedStates = [];
        $checkboxGlyphs = [];

        foreach ($checkboxes as $checkbox) {
            $checkedStates[] = (string) $xpath->evaluate('string(./w14:checked/@w14:val)', $checkbox);
            $checkboxGlyphs[] = (string) $xpath->evaluate('string(ancestor::w:sdt[1]/w:sdtContent//w:t)', $checkbox);
        }

        $rowText = fn (int $index): string => trim((string) $xpath->evaluate('string(.)', $rows->item($index)));
        $pageSize = $xpath->query('//w:body/w:sectPr/w:pgSz')->item(0);
        $headerCells = $xpath->query('./w:tc', $rows->item(0));
        $headerReferenceParagraph = $xpath->query('./w:p', $headerCells->item(1))->item(0);
        $headerEffectivityParagraph = $xpath->query('./w:p', $headerCells->item(2))->item(0);
        $headerLogoExtent = $xpath->query('.//wp:extent', $headerCells->item(0))->item(0);
        $projectTitleParagraph = $xpath->query('./w:tc/w:p', $rows->item(2))->item(0);
        $projectTitleRun = $xpath->query('.//w:r[w:t[contains(., "Community Coastal Research")]]', $projectTitleParagraph)->item(0);
        $leaderEmailParagraph = $xpath->query('./w:tc/w:p[3]', $rows->item(14))->item(0);
        $expectedOutputParagraph = $xpath->query('./w:tc/w:p[2]', $rows->item(20))->item(0);
        $methodologySectionHeading = $xpath->query('./w:tc/w:p[1]', $rows->item(22))->item(0);
        $methodologyHeading = $xpath->query('./w:tc/w:p[2]', $rows->item(22))->item(0);
        $responsibilityHeading = $xpath->query('./w:tc/w:p[2]', $rows->item(23))->item(0);
        $budgetValueParagraph = $xpath->query('./w:tc[2]/w:p', $rows->item(26))->item(0);
        $preparedNameParagraph = $xpath->query('./w:tc[1]/w:p[5]', $rows->item(31))->item(0);
        $preparedSignatureLine = $xpath->query('./w:tc[1]/w:p[4]', $rows->item(31))->item(0);
        $preparedDepartmentParagraph = $xpath->query('./w:tc[2]/w:p', $rows->item(31))->item(0);
        $sdgNoteRun = $xpath->query('.//w:r[w:t[contains(., "Check all applicable SDG")]]', $rows->item(4))->item(0);
        $expectedOutputNoteRun = $xpath->query('.//w:r[w:t[contains(., "based on expanded 6Ps")]]', $rows->item(20))->item(0);
        $checkedNameParagraph = $xpath->query('./w:tc[1]/w:p[normalize-space(.) = "Asst. Prof. DJOANNA MARIE V. SALAC"]', $rows->item(38))->item(0);
        $recommendingNameParagraph = $xpath->query('./w:tc[2]/w:p[normalize-space(.) = "Dr. FROILAN G. DESTREZA"]', $rows->item(38))->item(0);
        $approvedNameParagraph = $xpath->query('./w:tc[1]/w:p[normalize-space(.) = "Assoc. Prof. ALBERTSON D. AMANTE"]', $rows->item(39))->item(0);
        $notesHeadingParagraph = $xpath->query('//w:body/w:p[normalize-space(.) = "Notes: The Signatories funded by:"]')->item(0);
        $researchCouncilParagraph = $xpath->query('//w:body/w:p[normalize-space(.) = "Approval through Research Council"]')->item(0);
        $researchCouncilSignatoriesParagraph = $xpath->query('//w:body/w:p[normalize-space(.) = "Director, Research; Vice President for RDES: & University President"]')->item(0);
        $localCommitteeParagraph = $xpath->query('//w:body/w:p[normalize-space(.) = "Approval through Local Research Evaluation Committee"]')->item(0);
        $localCommitteeSignatoriesParagraph = $xpath->query('//w:body/w:p[normalize-space(.) = "Head, Research/Head Research & Extension; Vice Chancellor for RDES; & Vice President for RDES"]')->item(0);
        $officialPartNames = [];

        foreach ([$researchCouncilParagraph, $localCommitteeParagraph] as $approvalNote) {
            expect($xpath->query('./w:r[w:tab]/w:rPr/w:u[@w:val = "none"]', $approvalNote)->length)->toBe(1)
                ->and($xpath->query('./w:r[w:tab]/w:t', $approvalNote)->length)->toBe(0)
                ->and($xpath->query('./w:r[w:t]/w:rPr/w:u[@w:val = "single"]', $approvalNote)->length)->toBeGreaterThan(0)
                ->and($xpath->query('./w:r[w:t]/w:tab', $approvalNote)->length)->toBe(0);
        }

        for ($index = 0; $index < $templateArchive->numFiles; $index++) {
            $officialPartNames[] = $templateArchive->getNameIndex($index);
        }

        expect($rows->length)->toBe(40)
            ->and($checkboxes->length)->toBe(17)
            ->and($checkedStates)->toBe(['1', '1', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '0', '1', '0'])
            ->and($checkboxGlyphs)->toBe(['☒', '☒', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☐', '☒', '☐'])
            ->and($rowText(0))->toContain('Reference No.: BatStateU-FO-RES-02')
            ->and($xpath->query('./w:tcPr/w:noWrap', $headerCells->item(1))->length)->toBe(1)
            ->and($xpath->query('./w:tcPr/w:noWrap', $headerCells->item(2))->length)->toBe(1)
            ->and($xpath->evaluate('string(.//w:r[1]/w:rPr/w:sz/@w:val)', $headerReferenceParagraph))->toBe('18')
            ->and($xpath->evaluate('string(.//w:r[1]/w:rPr/w:sz/@w:val)', $headerEffectivityParagraph))->toBe('18')
            ->and($xpath->evaluate('string(@cx)', $headerLogoExtent))->toBe('411480')
            ->and($rowText(2))->toContain('Community Coastal Research')
            ->and($rowText(14))->toContain('Asst Prof. FACULTY PROJECT LEADER')
            ->and($rowText(14))->toContain('Dr. RESEARCH STAFF MEMBER')
            ->and($rowText(15))->not->toContain('Batangas State University')
            ->and($rowText(17))->toContain('community-led coastal monitoring system')
            ->and($rowText(20))->toContain('One peer-reviewed journal article')
            ->and($rowText(21))->toContain('XI. Review of Related Literature:')
            ->and($rowText(21))->not->toContain('XI. Introduction:', 'Related Studies and Literature:')
            ->and($rowText(22))->toContain('sequential mixed-method research design')
            ->and($rowText(23))->toContain('Coordinates field data collection')
            ->and($rowText(23))->toContain('FACULTY PROJECT LEADER (60%)')
            ->and($rowText(26))->toContain('Php 0.00')
            ->and($rowText(31))->toContain('FACULTY PROJECT LEADER')
            ->and($rowText(35))->toContain('To be accomplished by the Research Office')
            ->and($rowText(38))->toContain('Head, Research Office')
            ->and($rowText(38))->toContain('Vice Chancellor for Research Development and Extension Services')
            ->and($rowText(38))->toContain('Asst. Prof. DJOANNA MARIE V. SALAC')
            ->and($rowText(38))->toContain('Dr. FROILAN G. DESTREZA')
            ->and($rowText(39))->toContain('Assoc. Prof. ALBERTSON D. AMANTE')
            ->and($rowText(38))->not->toContain('Vice President/Vice Chancellor')
            ->and($xpath->query('./w:trPr/w:cantSplit', $rows->item(39))->length)->toBe(1)
            ->and($xpath->evaluate('string(w:pPr/w:ind/@w:left)', $notesHeadingParagraph))->toBe('0')
            ->and($xpath->evaluate('string(w:pPr/w:ind/@w:start)', $localCommitteeSignatoriesParagraph))->toBe('0')
            ->and($xpath->query('w:pPr/w:tabs', $notesHeadingParagraph)->length)->toBe(0)
            ->and($xpath->evaluate('string(w:pPr/w:jc/@w:val)', $notesHeadingParagraph))->toBe('left')
            ->and($xpath->evaluate('string(w:pPr/w:ind/@w:hanging)', $notesHeadingParagraph))->toBe('')
            ->and($xpath->evaluate('string(w:pPr/w:ind/@w:firstLine)', $localCommitteeParagraph))->toBe('')
            ->and($xpath->query('.//w:r/w:tab', $notesHeadingParagraph)->length)->toBe(3)
            ->and($xpath->query('.//w:r/w:tab', $researchCouncilParagraph)->length)->toBe(4)
            ->and($xpath->query('.//w:r/w:tab', $researchCouncilSignatoriesParagraph)->length)->toBe(5)
            ->and($xpath->query('.//w:r/w:tab', $localCommitteeParagraph)->length)->toBe(4)
            ->and($xpath->query('.//w:r/w:tab', $localCommitteeSignatoriesParagraph)->length)->toBe(5)
            ->and($xpath->query('.//w:br', $projectTitleParagraph)->length)->toBe(1)
            ->and($xpath->evaluate('string(w:rPr/w:sz/@w:val)', $projectTitleRun))->toBe('22')
            ->and($xpath->query('./w:rPr/w:b', $projectTitleRun)->length)->toBe(1)
            ->and($xpath->query('.//w:b', $leaderEmailParagraph)->length)->toBe(0)
            ->and($xpath->evaluate('string(.//w:r[1]/w:rPr/w:sz/@w:val)', $leaderEmailParagraph))->toBe('22')
            ->and($xpath->query('.//w:b', $expectedOutputParagraph)->length)->toBe(0)
            ->and($xpath->query('./w:pPr/w:keepNext', $methodologySectionHeading)->length)->toBe(1)
            ->and($xpath->query('.//w:b', $methodologyHeading)->length)->toBe(0)
            ->and($xpath->query('./w:pPr/w:keepNext', $methodologyHeading)->length)->toBe(1)
            ->and($xpath->evaluate('string(w:pPr/w:numPr/w:numId/@w:val)', $methodologyHeading))->toBe('8')
            ->and($xpath->query('.//w:i', $responsibilityHeading)->length)->toBeGreaterThan(0)
            ->and($xpath->query('.//w:b', $responsibilityHeading)->length)->toBe(1)
            ->and($xpath->evaluate('string(.)', $responsibilityHeading))->toContain('Project Leader: FACULTY PROJECT LEADER (60%)')
            ->and($xpath->query('.//w:b', $budgetValueParagraph)->length)->toBe(0)
            ->and($xpath->evaluate('string(w:pPr/w:jc/@w:val)', $budgetValueParagraph))->toBe('')
            ->and(trim($xpath->evaluate('string(.)', $preparedSignatureLine)))->toBe('')
            ->and($xpath->query('.//w:u[@w:val = "single"]', $preparedNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:b', $preparedNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:b', $preparedDepartmentParagraph)->length)->toBe(0)
            ->and($xpath->query('.//w:i', $sdgNoteRun)->length)->toBe(0)
            ->and($xpath->query('.//w:i', $expectedOutputNoteRun)->length)->toBe(0)
            ->and($xpath->query('.//w:b', $checkedNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:u[@w:val = "single"]', $checkedNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:b', $recommendingNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:u[@w:val = "single"]', $recommendingNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:b', $approvedNameParagraph)->length)->toBe(1)
            ->and($xpath->query('.//w:u[@w:val = "single"]', $approvedNameParagraph)->length)->toBe(1)
            ->and($xpath->evaluate('string(@w:w)', $pageSize))->toBe('12242')
            ->and($xpath->evaluate('string(@w:h)', $pageSize))->toBe('18722')
            ->and($settingsXml)->toContain('w:updateFields')
            ->and($settingsXml)->toMatch('/w:updateFields[^>]+w:val="true"/');

        foreach ([14, 17, 18, 19, 20, 21, 22, 23, 28] as $rowIndex) {
            expect($xpath->evaluate('string(./w:trPr/w:cantSplit/@w:val)', $rows->item($rowIndex)))
                ->toBe('0');
        }

        foreach (['word/footer1.xml', 'word/footer2.xml', 'word/footer3.xml'] as $footerPartName) {
            $footer = new DOMDocument;
            $footer->loadXML($generatedArchive->getFromName($footerPartName), LIBXML_NONET);
            $footerXPath = new DOMXPath($footer);
            $footerXPath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $footerText = trim((string) $footerXPath->evaluate('string(.)', $footer->documentElement));

            expect($footerXPath->query('//w:instrText[normalize-space(.) = "PAGE"]')->length)->toBe(1)
                ->and($footerXPath->query('//w:instrText[normalize-space(.) = "NUMPAGES"]')->length)->toBe(1)
                ->and($footerText)->toContain('Tracking No.')
                ->and($footerText)->toContain('________________');
        }

        foreach ($officialPartNames as $partName) {
            if (in_array($partName, [
                'word/document.xml',
                'word/footer1.xml',
                'word/footer2.xml',
                'word/footer3.xml',
                'word/settings.xml',
            ], true)) {
                continue;
            }

            expect(hash('sha256', $generatedArchive->getFromName($partName)))
                ->toBe(hash('sha256', $templateArchive->getFromName($partName)));
        }
    } finally {
        $generatedArchive->close();
        $templateArchive->close();

        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('revision preparation converts the Detailed Research Proposal to PDF before staging', function () {
    $pdfConverter = new class implements DocumentPdfConverter
    {
        public ?string $receivedDocx = null;

        public function convertDocx(string $contents): string
        {
            $this->receivedDocx = $contents;

            return "%PDF-1.7\nconverted detailed proposal";
        }

        public function convertXlsx(string $contents): string
        {
            throw new LogicException('An XLSX conversion was not expected.');
        }
    };
    app()->instance(DocumentPdfConverter::class, $pdfConverter);

    $this->actingAs($this->faculty)
        ->withHeader('X-Revision-PDF', '1')
        ->postJson(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), ($this->payload)())
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload('community-coastal-research-detailed-research-proposal.pdf')
        ->assertStreamedContent("%PDF-1.7\nconverted detailed proposal");

    expect($pdfConverter->receivedDocx)->toStartWith('PK');
});

test('data analysis is optional and omitted from both previews when blank', function () {
    $payload = ($this->payload)([
        'methodology' => [
            'research_design' => 'The study uses a sequential mixed-method research design.',
            'specific_methods' => 'Researchers will conduct surveys, interviews, and coastal transect observations.',
            'data_analysis' => '',
        ],
    ]);

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $payload)
        ->assertOk()
        ->assertDontSee('Data Analysis');

    $response = $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $payload)
        ->assertOk();
    $temporaryPath = tempnam(sys_get_temp_dir(), 'detailed-proposal-optional-analysis-test-');
    file_put_contents($temporaryPath, $response->streamedContent());
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();

        $documentXml = $archive->getFromName('word/document.xml');
        $document = new DOMDocument;
        $document->loadXML($documentXml, LIBXML_NONET);
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $methodologyRow = $xpath->query('//w:body/w:tbl[1]/w:tr[23]')->item(0);

        expect($xpath->evaluate('string(.)', $methodologyRow))->not->toContain('Data Analysis');
    } finally {
        $archive->close();

        if (is_file($temporaryPath)) {
            unlink($temporaryPath);
        }
    }
});

test('detailed proposal validation requires an SDG, review of related literature, essential methodology, and at least one expected output', function () {
    $payload = ($this->payload)([
        'sdgs' => [],
        'introduction' => '',
        'related_literature' => '',
        'expected_outputs' => array_fill_keys(array_keys(config('detailed_proposal.expected_outputs')), ''),
        'methodology' => [
            'research_design' => '',
            'specific_methods' => '',
            'data_analysis' => '',
        ],
        'methodology_images_present' => '1',
        'methodology_images' => [[
            'section' => 'references',
            'alignment' => 'center',
            'size' => 'medium',
            'caption' => '',
            'image' => UploadedFile::fake()->image('untitled-framework.png', 1200, 800),
        ]],
        'responsibilities' => [[
            'name' => 'Faculty Project Leader',
            'percentage' => '',
            'duties' => 'Leads the project.',
        ]],
    ]);

    $response = $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload);

    $response
        ->assertSessionHasErrors([
            'sdgs',
            'related_literature',
            'expected_outputs',
            'methodology.research_design',
            'methodology.specific_methods',
            'methodology_images.0.section',
            'methodology_images.0.caption',
            'responsibilities.0.percentage',
        ]);

    $errors = $response->getSession()->get('errors')->getBag('default')->messages();

    expect(array_keys($errors))->not->toContain('methodology.data_analysis');
});

test('draft saves keep missing requirements available without showing an initial warning when reopened', function () {
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'save_as_draft' => true,
            'specific_objectives' => [],
            'methodology' => ['research_design' => '', 'specific_methods' => 'Survey the residents.'],
        ]))
        ->assertOk()
        ->assertJsonPath('saved_as_draft', true)
        ->assertJsonStructure(['completion_errors' => ['specific_objectives', 'methodology.research_design']]);

    $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('data-proposal-completion-checklist', false)
        ->assertSee('x-show="showCompletionChecklist"', false)
        ->assertSee('data-proposal-check-requirements', false)
        ->assertSee('Remaining requirements')
        ->assertSee('x-show="showDetailedProposalSaveStatus"', false)
        ->assertSee('focusProposalRequirement(requirement.field)', false)
        ->assertViewHas('completionErrors', fn (array $errors): bool => isset($errors['specific_objectives'], $errors['methodology.research_design']));
});

test('filled specific objectives survive saving and reopening without a missing-field error', function () {
    $objectives = [['description' => 'Measure habitat recovery.'], ['description' => 'Validate community monitoring.']];
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'specific_objectives_present' => 1,
            'specific_objectives' => $objectives,
        ]))
        ->assertOk()->assertJsonPath('saved_as_draft', false)->assertJsonPath('completion_errors', []);

    $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()->assertViewHas('completionErrors', [])
        ->assertViewHas('sourceData', fn (array $source): bool => $source['specific_objectives'] === $objectives);
});

test('a general objective alone explains the separate specific objective requirement and filling it clears the warning', function (array $objectives, string $field, string $message) {
    $response = $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'save_as_draft' => true,
            'general_objective' => '<p>samplee</p>',
            'specific_objectives_present' => 1,
            'specific_objectives' => $objectives,
        ]))
        ->assertOk()
        ->assertJsonPath('saved_as_draft', true);
    expect($response->json('completion_errors')[$field])->toBe([$message]);

    $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('data-specific-objectives-fields', false)
        ->assertSee('Enter at least one specific objective in the required fields below.')
        ->assertViewHas('sourceData', fn (array $source): bool => $source['general_objective'] === '<p>samplee</p>');

    $this->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
        'document_version' => $response->json('document_version'),
        'general_objective' => '<p>samplee</p>',
        'specific_objectives_present' => 1,
        'specific_objectives' => [['description' => 'Measure habitat recovery.']],
    ]))->assertOk()->assertJsonPath('completion_errors', [])->assertJsonPath('saved_as_draft', false);
})->with([
    'no specific objectives' => [[], 'specific_objectives', 'Add at least one Specific Objective below the optional General Objective.'],
    'blank specific objective' => [[['description' => '']], 'specific_objectives.0.description', 'Enter text for Specific Objective 1.'],
]);

test('older saved objectives are recognized by the completion check before resaving', function () {
    $source = ($this->payload)();
    $source['expected_outputs'] = DetailedProposalData::fromValidated($source)['expected_outputs'];
    $this->draft->documents()->create([
        'document_type' => ProposalVersionFile::TYPE_DETAILED_PROPOSAL,
        'position' => 0,
        'source_data' => $source,
    ]);

    $this->actingAs($this->faculty)->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()->assertViewHas('detailedProposalComplete', true)->assertViewHas('completionErrors', []);
});

test('removing all specific objectives clears the saved rows instead of reusing them', function () {
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'specific_objectives' => [['description' => 'Measure habitat recovery.']],
        ]))->assertOk();
    $document = $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)->sole();
    $this->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), [
        'document_version' => $document->lock_version,
        'save_as_draft' => true,
        'specific_objectives_present' => 1,
    ])->assertOk()->assertJsonPath('saved_as_draft', true)
        ->assertJsonStructure(['completion_errors' => ['specific_objectives']]);
    expect($document->fresh()->source_data['specific_objectives'])->toBe([]);
});

test('a staff professional title is optional for proposal completion', function () {
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'staff' => [['name' => 'Research Staff Member', 'email' => 'staff@example.test', 'contact' => '09187654321']],
        ]))
        ->assertOk()
        ->assertJsonPath('saved_as_draft', false)
        ->assertJsonPath('completion_errors', []);
});

test('empty rich text and unfinished method groups are identified as incomplete', function () {
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)([
            'save_as_draft' => true,
            'rationale' => '<p><br></p>',
            'specific_method_objectives' => [['heading' => '', 'methods' => [['description' => 'Interview residents.']]]],
        ]))
        ->assertOk()
        ->assertJsonPath('saved_as_draft', true)
        ->assertJsonStructure(['completion_errors' => ['rationale', 'specific_method_objectives.0.heading']]);
});

test('figures survive save preview and Word export in their selected sections', function () {
    $sections = array_keys(config('detailed_proposal.image_sections'));
    $payload = ($this->payload)([
        'methodology_images_present' => '1',
        'methodology_images' => collect(array_reverse($sections))->map(fn (string $section): array => [
            'section' => $section,
            'alignment' => 'center',
            'size' => 'small',
            'caption' => 'Visual for '.$section,
            'image' => UploadedFile::fake()->image($section.'.png', 100, 100),
        ])->all(),
    ]);

    $this->actingAs($this->faculty)->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $payload)
        ->assertSessionHasNoErrors();
    $document = $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_DETAILED_PROPOSAL)->sole();
    expect(collect($document->source_data['methodology_images'])->pluck('section')->all())->toEqualCanonicalizing($sections);

    $previewPayload = [...$document->source_data, 'methodology_images_present' => 1, 'document_version' => $document->lock_version];
    $preview = $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $previewPayload)->assertOk();
    foreach ($sections as $index => $section) {
        $preview->assertSee('Figure '.($index + 1).'. Visual for '.$section);
    }

    $download = $this->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $previewPayload)->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'proposal-figures-');
    file_put_contents($path, $download->streamedContent());
    $archive = new ZipArchive;
    try {
        expect($archive->open($path))->toBeTrue();
        $xml = new DOMDocument;
        $xml->loadXML($archive->getFromName('word/document.xml'));
        $xpath = new DOMXPath($xml);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        foreach ([17 => 'executive_brief', 18 => 'rationale', 21 => 'introduction', 22 => 'research_design'] as $row => $section) {
            expect($xpath->evaluate('string(//w:body/w:tbl[1]/w:tr['.($row + 1).'])'))->toContain('Visual for '.$section);
        }
        expect($xml->textContent)->toContain('Figure 7. Visual for data_analysis');
    } finally {
        $archive->close();
        unlink($path);
    }
});

test('revised proposal previews and PDFs refresh checkbox marks while preserving the submitted paper', function (?string $level) {
    $topic = $this->faculty->proposals()->create([
        'title' => $this->draft->project_title, 'status' => 'revision_requested',
    ]);
    $this->draft->update(['topic_id' => $topic->id]);
    $this->actingAs($this->faculty)->put(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), ($this->payload)())
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->draft->documents()->create([
        'document_type' => ProposalVersionFile::TYPE_LINE_ITEM_BUDGET, 'position' => 0,
        'source_data' => ['level_of_call' => $level, 'amounts' => []], 'lock_version' => 1,
    ]);
    $original = "%PDF-1.7\nOriginal unchecked submitted paper";
    $version = $topic->versions()->create([
        'submitted_by' => $this->faculty->id, 'version_number' => 1, 'submission_type' => 'initial',
        'title' => $topic->title, 'file_path' => 'old-submitted/detailed_proposal.pdf',
        'original_filename' => 'original.pdf', 'mime_type' => 'application/pdf', 'file_size' => strlen($original),
    ]);
    foreach ([ProposalVersionFile::TYPE_DETAILED_PROPOSAL, ProposalVersionFile::TYPE_LINE_ITEM_BUDGET, ProposalVersionFile::TYPE_WORK_PLAN, ProposalVersionFile::TYPE_INITIAL_SCREENING_FORM] as $type) {
        $path = 'old-submitted/'.$type.'.pdf';
        Storage::disk('local')->put($path, $original);
        $version->files()->create([
            'document_type' => $type, 'file_path' => $path, 'original_filename' => $type.'.pdf',
            'mime_type' => 'application/pdf', 'file_size' => strlen($original),
        ]);
    }
    $expectedLevel = $level ?? 'constituent_campus';
    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft))
        ->assertOk()->assertSeeText('☒ Complete Documents')->assertSeeText('☒ Initial Screening Form')
        ->assertSeeText(($expectedLevel === 'constituent_campus' ? '☒' : '☐').' Constituent Campus')
        ->assertSeeText(($expectedLevel === 'central_agency' ? '☒' : '☐').' Central Agency');

    $this->mock(DocumentPdfConverter::class)->shouldReceive('convertDocx')->once()
        ->andReturnUsing(function (string $contents) use ($expectedLevel): string {
            $path = tempnam(sys_get_temp_dir(), 'athena-revised-checkboxes-');
            file_put_contents($path, $contents);
            $archive = new ZipArchive;
            try {
                expect($archive->open($path))->toBeTrue();
                $document = new DOMDocument;
                $document->loadXML($archive->getFromName('word/document.xml'), LIBXML_NONET);
                $xpath = new DOMXPath($document);
                $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $xpath->registerNamespace('w14', 'http://schemas.microsoft.com/office/word/2010/wordml');
                foreach (['Complete Documents' => true, 'Initial Screening Form' => true, 'Constituent Campus' => $expectedLevel === 'constituent_campus', 'Central Agency' => $expectedLevel === 'central_agency'] as $label => $selected) {
                    $checkbox = $xpath->query('//w:p[contains(string(.), "'.$label.'")]//w14:checkbox')->item(0);
                    expect($checkbox)->not->toBeNull()
                        ->and($xpath->evaluate('string(./w14:checked/@w14:val)', $checkbox))->toBe($selected ? '1' : '0')
                        ->and($xpath->evaluate('string(ancestor::w:sdt[1]/w:sdtContent//w:t)', $checkbox))->toBe($selected ? '☒' : '☐');
                }
            } finally {
                $archive->close();
                unlink($path);
            }

            return '%PDF-1.7 regenerated revision';
        });
    $this->post(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), [], ['X-Revision-PDF' => '1'])
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(Storage::disk('local')->get($version->file_path))->toBe($original);
    Storage::disk('local')->delete('old-submitted/initial_screening_form.pdf');
    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft))
        ->assertOk()->assertSeeText('☒ Complete Documents')->assertSeeText('☐ Initial Screening Form');
    $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_LINE_ITEM_BUDGET)
        ->update(['file_path' => 'missing-replacement.pdf', 'mime_type' => 'application/pdf']);
    $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft))
        ->assertOk()->assertSeeText('☐ Complete Documents');
})->with(['older missing level' => [null], 'explicit Central Agency' => ['central_agency']]);

test('the saved budget call level drives the proposal and screening previews', function (?string $level) {
    $this->draft->documents()->create([
        'document_type' => ProposalVersionFile::TYPE_LINE_ITEM_BUDGET,
        'position' => 0,
        'source_data' => ['level_of_call' => $level, 'amounts' => []],
        'lock_version' => 1,
    ]);
    $expectedLevel = $level ?? 'constituent_campus';
    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertDontSee('data-proposal-call-level', false)
        ->assertDontSee('Official form source')
        ->assertDontSee('The Word download is produced')
        ->assertSee('Edit shared details')
        ->assertDontSee('Set Level of Call in the Line-Item Budget')
        ->assertDontSee('Level of Call:');
    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), ($this->payload)())
        ->assertOk()
        ->assertSeeText(($expectedLevel === 'constituent_campus' ? '☒' : '☐').' Constituent Campus')
        ->assertSeeText(($expectedLevel === 'central_agency' ? '☒' : '☐').' Central Agency');
    $converter = new class implements DocumentPdfConverter
    {
        public string $document = '';

        public function convertDocx(string $contents): string
        {
            $this->document = $contents;

            return '%PDF-screening-preview';
        }

        public function convertXlsx(string $contents): string
        {
            return '%PDF-budget-preview';
        }
    };
    app()->instance(DocumentPdfConverter::class, $converter);
    $screening = $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.initial-screening-form.preview', $this->draft))
        ->assertOk();
    if ($screening->headers->get('Content-Type') === 'application/pdf') {
        $path = tempnam(sys_get_temp_dir(), 'screening-call-level-');
        file_put_contents($path, $converter->document);
        $archive = new ZipArchive;
        try {
            expect($archive->open($path))->toBeTrue();
            $document = new DOMDocument;
            $document->loadXML($archive->getFromName('word/document.xml'), LIBXML_NONET);
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            foreach (['central_agency', 'constituent_campus'] as $index => $value) {
                $checkbox = $xpath->query('//w:checkBox')->item(3 + $index);
                expect($xpath->evaluate('string(./w:checked/@w:val)', $checkbox))->toBe($expectedLevel === $value ? '1' : '0');
            }
        } finally {
            $archive->close();
            unlink($path);
        }
    } else {
        $screening->assertSee('data-screening-level="'.$expectedLevel.'"', false);
    }
})->with(['Central Agency' => ['central_agency'], 'Constituent Campus' => ['constituent_campus'], 'Unselected' => [null]]);

test('automatic revision replies use a complete editor and the official generated PDF', function () {
    if (! getenv('ATHENA_REVISION_AUTOMATION_FIXTURE') && ! getenv('ATHENA_REVISION_AUTOMATION_REPLY')) {
        $this->markTestSkipped('The full browser integration test enables real office-to-PDF conversion.');
    }

    $this->withVite();
    $originalPayload = ($this->payload)(['sdgs' => [1]]);
    $originalPayload['methodology']['specific_methods'] = "A. Community field research\n1. Researchers will conduct surveys, interviews, and coastal transect observations.";
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $originalPayload)
        ->assertOk()->assertJsonPath('completion_errors', []);
    $document = $this->draft->documents()->where('document_type', 'detailed_proposal')->sole();
    $source = [...$document->source_data, 'project_title' => $this->draft->project_title, 'project_leader' => $this->draft->project_leader];
    $topic = $this->faculty->proposals()->create([
        'research_call_id' => $this->draft->research_call_id,
        'title' => $this->draft->project_title, 'status' => 'revision_requested',
        'estimated_budget' => 50000, 'estimated_duration_months' => 12,
    ]);
    $version = $topic->versions()->create([
        'submitted_by' => $this->faculty->id, 'version_number' => 1, 'submission_type' => 'initial',
        'title' => $topic->title, 'file_path' => 'automation/submitted.pdf',
        'original_filename' => 'submitted.pdf', 'mime_type' => 'application/pdf', 'file_size' => 100,
    ]);
    $file = $version->files()->create([
        'document_type' => 'detailed_proposal', 'position' => 0,
        'file_path' => 'automation/submitted.pdf', 'original_filename' => 'submitted.pdf',
        'mime_type' => 'application/pdf', 'file_size' => 100, 'source_data' => $source,
    ]);
    $review = $topic->reviews()->create([
        'reviewer_id' => $this->faculty->id, 'decision' => 'revision_requested', 'review_stage' => 'research_head',
    ]);
    $revision = $review->fileRevisions()->create([
        'proposal_version_file_id' => $file->id, 'document_type' => 'detailed_proposal',
        'original_filename' => $file->original_filename,
    ]);
    $annotation = $file->annotations()->create([
        'reviewer_id' => $this->faculty->id, 'topic_review_file_revision_id' => $revision->id,
        'annotation_type' => 'area', 'page_number' => 1, 'rectangles' => [],
        'comment' => 'Explain the connection to quality education.', 'editor_target' => 'section-sdgs',
    ]);
    $this->draft->update(['topic_id' => $topic->id]);
    $parent = $this->get(route('faculty.topics.revision', $topic))->assertOk();
    $editor = $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', [$this->draft, 'revision_embed' => 1]))
        ->assertOk()->assertViewHas('completionErrors', [])
        ->assertSee('data-revision-editor-context', false)->assertSee('section-sdgs');
    $preview = $this->get(route('faculty.topics.comment-response-form.preview', ['topic' => $topic, 'embedded' => 1]))->assertOk();
    $revisedPayload = [...$originalPayload, 'sdgs' => [1, 4], 'document_version' => $document->lock_version];
    $pdfResponse = $this->withHeader('X-Revision-PDF', '1')
        ->postJson(route('faculty.proposal-drafts.detailed-proposal.download', $this->draft), $revisedPayload)
        ->assertOk()->assertHeader('content-type', 'application/pdf');
    $pdf = $pdfResponse->streamedContent();
    expect($pdf)->toStartWith('%PDF-');
    $previewHtml = $this->post(route('faculty.proposal-drafts.detailed-proposal.preview', $this->draft), $revisedPayload)->assertOk();
    $fixture = getenv('ATHENA_REVISION_AUTOMATION_FIXTURE');
    if (is_string($fixture) && $fixture !== '') {
        file_put_contents($fixture, json_encode([
            'parent' => $parent->getContent(), 'editor' => $editor->getContent(),
            'commentPaper' => $preview->getContent(), 'paperPreview' => $previewHtml->getContent(), 'pdf' => base64_encode($pdf),
            'draftId' => $this->draft->id, 'topicId' => $topic->id, 'reviewId' => $review->id,
            'annotationId' => $annotation->id, 'documentVersion' => $document->lock_version,
            'draftVersion' => $this->draft->fresh()->lock_version,
        ], JSON_THROW_ON_ERROR));
    }
    expect(app(CommentResponseFeedback::class)->rows($review)[0]['key'])->toBe('annotation_'.$annotation->id);

    $browserReply = getenv('ATHENA_REVISION_AUTOMATION_REPLY');
    if (is_string($browserReply) && $browserReply !== '') {
        $answer = json_decode($browserReply, true, flags: JSON_THROW_ON_ERROR);
        $this->putJson(route('faculty.proposal-drafts.detailed-proposal.update', $this->draft), $revisedPayload)
            ->assertOk()->assertJsonPath('completion_errors', []);
        $staged = $this->post(route('faculty.proposal-drafts.revision-files.store', $this->draft), [
            'document_type' => 'detailed_proposal', 'document_version' => $document->fresh()->lock_version,
            'file' => UploadedFile::fake()->createWithContent('detailed-proposal.pdf', $pdf),
        ], ['Accept' => 'application/json'])->assertOk();
        expect($staged->json('draft_id'))->toBe($this->draft->id);
        $this->patch(route('faculty.topics.resubmit', $topic), [
            'title' => $topic->title, 'estimated_budget' => 50000, 'estimated_duration_months' => 12,
            'revision_draft_id' => $this->draft->id, 'feedback_review_id' => $review->id,
            'feedback_responses' => ['annotation_'.$annotation->id => $answer],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $row = app(CommentResponseFeedback::class)->rows($review->fresh())[0];
        expect($topic->fresh()->status)->toBe('resubmitted')
            ->and($row['response'])->toBe($answer['response'])
            ->and($row['page'])->toBe($answer['page'])
            ->and($row['paragraph'])->toBe($answer['paragraph']);
        $this->get(route('faculty.topics.comment-response-form.preview', ['topic' => $topic, 'review' => $review->id]))
            ->assertOk()->assertSeeText($answer['response'])
            ->assertSeeText('Page '.$answer['page'].', paragraph '.$answer['paragraph']);
        $responsePdf = $this->get(route('faculty.topics.comment-response-form.pdf', ['topic' => $topic, 'review' => $review->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        expect($responsePdf->getContent())->toStartWith('%PDF-');
    }
});

test('incomplete shared details do not add a completion prompt to the proposal editor', function () {
    $this->draft->forceFill(['planned_start' => null, 'planned_end' => null])->save();

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertDontSee('Complete Project Details')
        ->assertDontSee('You can start writing now.')
        ->assertSee('data-paper-cancel-exit', false)
        ->assertSee('Edit shared details');
});

test('RRL assistance offers both drafting and revision in a new proposal', function () {
    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.detailed-proposal.edit', $this->draft))
        ->assertOk()
        ->assertSee('aria-label="Use AI for RRL"', false)
        ->assertSee('Find sources')
        ->assertSee("openSourceWorkspace('search')", false)
        ->assertSee('Use AI')
        ->assertSee('Open chat')
        ->assertSee('openRrlChat()', false)
        ->assertSee('Draft RRL')
        ->assertSee('Revise RRL')
        ->assertSee("requestRrlRevision('draft')", false)
        ->assertSee("requestRrlRevision('revise')", false)
        ->assertSee('aria-controls="rrl-assistance-actions"', false);
});
