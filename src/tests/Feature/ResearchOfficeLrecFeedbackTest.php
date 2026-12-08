<?php

use App\Contracts\DocumentPdfConverter;
use App\Models\ProposalVersionFile;
use App\Models\ResearchCall;
use App\Models\ResearchCategory;
use App\Models\TopicProposal;
use App\Models\User;
use App\Notifications\ProposalActivityNotification;
use App\Services\CommentResponseFeedback;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->withoutVite();

    foreach (['faculty', 'research_office_secretary', 'research_coordinator', 'research_head'] as $role) {
        Role::firstOrCreate(['name' => $role]);
    }

    $this->office = User::factory()->create(['college' => User::COLLEGES['CICS']]);
    $this->office->assignRole(['faculty', 'research_office_secretary']);
    $this->faculty = User::factory()->create(['college' => User::COLLEGES['CICS']]);
    $this->faculty->assignRole('faculty');

    $category = ResearchCategory::create(['name' => 'Research Office LREC']);
    $call = ResearchCall::create([
        'title' => 'Research Office LREC Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'status' => 'open',
    ]);
    $call->categories()->attach($category);

    $this->topic = TopicProposal::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $call->id,
        'research_category_id' => $category->id,
        'title' => 'LREC office proposal',
        'estimated_budget' => 10000,
        'estimated_duration_months' => 12,
        'initial_file_path' => 'proposals/lrec-office.pdf',
        'status' => TopicProposal::STATUS_LREC_REVIEW,
        'review_stage' => 'lrec',
    ]);
    $this->topic->versions()->create([
        'submitted_by' => $this->faculty->id,
        'version_number' => 1,
        'submission_type' => 'initial',
        'file_path' => 'proposals/lrec-office.pdf',
        'original_filename' => 'lrec-office.pdf',
        'mime_type' => 'application/pdf',
        'file_size' => 18,
        'checksum' => hash('sha256', 'lrec office'),
        'title' => $this->topic->title,
        'estimated_budget' => 10000,
        'estimated_duration_months' => 12,
    ]);
});

test('Research Office records LREC comments into a faculty revision and Comment Response paper', function (?string $panelist) {
    Notification::fake();

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->get(route('research_secretary.dashboard'))
        ->assertOk()
        ->assertSee('LREC office proposal')
        ->assertSee('Record comments');

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->get(route('topics.show', $this->topic))
        ->assertOk()
        ->assertSee('data-lrec-office-feedback', false)
        ->assertDontSee('LREC reviewer / panelist name')->assertSee('Send LREC comments to faculty');

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post(route('research_secretary.topics.lrec-feedback.store', $this->topic), [
            'committee_comments' => [[
                'reviewer' => $panelist,
                'location' => 'Detailed Proposal, Methodology',
                'comment' => 'Clarify the sampling procedure.',
            ]],
        ])
        ->assertRedirect(route('topics.show', $this->topic).'#proposal-review');

    expect($this->topic->fresh()->status)->toBe('revision_requested');
    $review = $this->topic->reviews()->latest('id')->firstOrFail();
    expect(app(CommentResponseFeedback::class)->rows($review)[0]['reviewer'])->toBe('');
    expect($review->review_stage)->toBe('lrec');
    expect($review->reviewer_id)->toBe($this->office->id);
    expect($review->committee_comments[0]['comment'])->toBe('Clarify the sampling procedure.');
    expect(app(CommentResponseFeedback::class)->rows($review)[0]['stage'])->toBe('lrec');
    expect(app(CommentResponseFeedback::class)->rows($review)[0]['comment'])->toBe('Clarify the sampling procedure.');
    Notification::assertSentTo($this->faculty, ProposalActivityNotification::class);

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->get(route('topics.show', $this->topic))
        ->assertOk()
        ->assertSee('LREC Comment Response Paper');

    $this->actingAs($this->faculty)
        ->withSession(['active_workspace' => User::WORKSPACE_FACULTY])
        ->get(route('faculty.topics.revision', $this->topic))
        ->assertOk()
        ->assertSee('Clarify the sampling procedure.');
})->with(['named panelist' => ['Dr. External Panelist'], 'unnamed committee' => [null]]);

test('LREC feedback opens the selected paper for revision and preserves the replacement in the next version', function (string $type, bool $selectFile) {
    Notification::fake();
    Storage::fake('local');
    $version = $this->topic->latestVersion;
    Storage::disk('local')->put($version->file_path, '%PDF-1.7 original');
    $file = $version->files()->create([
        'document_type' => $type, 'position' => 0, 'file_path' => $version->file_path,
        'original_filename' => 'original.pdf', 'mime_type' => 'application/pdf',
        'checksum' => hash('sha256', '%PDF-1.7 original'),
    ]);
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post(route('research_secretary.topics.lrec-feedback.store', $this->topic), [
            'committee_comments' => [['comment' => 'Clarify the submitted paper.']],
            ...($selectFile ? ['revision_file_ids' => [$file->id]] : []),
        ])->assertSessionHasNoErrors();
    $review = $this->topic->reviews()->latest('id')->firstOrFail();
    expect($review->fileRevisions()->where('proposal_version_file_id', $file->id)->exists())->toBeTrue();

    $this->actingAs($this->faculty)->withSession(['active_workspace' => User::WORKSPACE_FACULTY])
        ->get(route('faculty.topics.revision', $this->topic))
        ->assertOk()->assertDontSee('No paper changes were requested.');
    $responses = collect(app(CommentResponseFeedback::class)->rows($review))->mapWithKeys(
        fn (array $row): array => [$row['key'] => ['response' => 'Clarified the paper.', 'no_change' => false, 'page' => 1, 'paragraph' => 1]],
    )->all();
    $uploadField = $type === ProposalVersionFile::TYPE_WORK_PLAN ? 'work_plan' : 'detailed_proposal';
    $this->patch(route('faculty.topics.resubmit', $this->topic), [
        'title' => $this->topic->title, 'estimated_budget' => 10000, 'estimated_duration_months' => 12,
        'feedback_review_id' => $review->id, 'feedback_responses' => $responses,
        $uploadField => UploadedFile::fake()->createWithContent('corrected.pdf', '%PDF-1.7 corrected paper'),
    ])->assertSessionHasNoErrors();

    $replacement = $this->topic->fresh()->latestVersion->files->firstWhere('document_type', $type);
    expect($replacement->checksum)->toBe(hash('sha256', '%PDF-1.7 corrected paper'))
        ->and($replacement->is_carried_forward)->toBeFalse()
        ->and($review->fileRevisions()->whereNull('resolved_at')->exists())->toBeFalse();
})->with([
    'default detailed proposal' => [ProposalVersionFile::TYPE_DETAILED_PROPOSAL, false],
    'selected work plan' => [ProposalVersionFile::TYPE_WORK_PLAN, true],
]);

test('LREC feedback cannot request a paper from another proposal', function () {
    $other = $this->topic->replicate();
    $other->save();
    $otherVersion = $this->topic->latestVersion->replicate();
    $other->versions()->save($otherVersion);
    $file = $otherVersion->files()->create([
        'document_type' => ProposalVersionFile::TYPE_DETAILED_PROPOSAL, 'position' => 0,
        'file_path' => 'other.pdf', 'original_filename' => 'other.pdf', 'mime_type' => 'application/pdf',
    ]);
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post(route('research_secretary.topics.lrec-feedback.store', $this->topic), [
            'committee_comments' => [['comment' => 'Clarify the paper.']], 'revision_file_ids' => [$file->id],
        ])->assertSessionHasErrors('revision_file_ids');
    expect($this->topic->fresh()->status)->toBe(TopicProposal::STATUS_LREC_REVIEW)
        ->and($this->topic->reviews()->exists())->toBeFalse();
});

test('Research Office can preview its saved LREC Comment Response paper', function () {
    $review = $this->topic->reviews()->create([
        'reviewer_id' => $this->office->id,
        'decision' => 'revision_requested',
        'review_stage' => 'lrec',
        'committee_comments' => [['reviewer' => 'LREC committee', 'comment' => 'Clarify the method.']],
    ]);
    $this->topic->update(['status' => 'revision_requested']);

    app()->instance(DocumentPdfConverter::class, new class implements DocumentPdfConverter
    {
        public function convertDocx(string $contents): string
        {
            return "%PDF-1.7\nLREC comment response";
        }

        public function convertXlsx(string $contents): string
        {
            throw new LogicException('An XLSX conversion was not expected.');
        }
    });

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->get(route('research_secretary.topics.comment-response-form.pdf', ['topic' => $this->topic, 'review' => $review->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertContent("%PDF-1.7\nLREC comment response");
});

test('Research Office can open LREC review after the presentation but only once', function () {
    Notification::fake();
    $this->topic->update(['status' => TopicProposal::STATUS_LREC_QUEUED]);
    $url = route('research_secretary.topics.lrec-review.start', $this->topic);

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->get(route('topics.show', $this->topic))
        ->assertOk()
        ->assertSee('Presentation complete — record comments');

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post($url)
        ->assertRedirect(route('topics.show', $this->topic).'#proposal-review');

    expect($this->topic->fresh()->status)->toBe(TopicProposal::STATUS_LREC_REVIEW);
    expect($this->topic->reviews()->where('decision', TopicProposal::STATUS_LREC_REVIEW)->count())->toBe(1);
    Notification::assertSentTo($this->faculty, ProposalActivityNotification::class);

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post($url)
        ->assertForbidden();

    expect($this->topic->reviews()->where('decision', TopicProposal::STATUS_LREC_REVIEW)->count())->toBe(1);
});

test('Research Office LREC access is limited to its college, stage, and selected workspace', function () {
    $url = route('research_secretary.topics.lrec-feedback.store', $this->topic);
    $payload = ['committee_comments' => [['reviewer' => 'LREC', 'comment' => 'Revise this section.']]];

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'faculty', 'active_workspace' => User::WORKSPACE_FACULTY])
        ->post($url, $payload)
        ->assertForbidden();

    $this->office->update(['college' => User::COLLEGES['CTE']]);
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->get(route('topics.show', $this->topic))
        ->assertForbidden();
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post($url, $payload)
        ->assertForbidden();

    $this->office->update(['college' => User::COLLEGES['CICS']]);
    $this->topic->update(['status' => TopicProposal::STATUS_LREC_QUEUED]);
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post($url, $payload)
        ->assertForbidden();

    $this->topic->update(['status' => TopicProposal::STATUS_LREC_REVIEW, 'review_stage' => 'initial']);
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post($url, $payload)
        ->assertForbidden();

    expect($this->topic->reviews()->count())->toBe(0);
});

test('a coordinator cannot view or submit LREC feedback even with secretary access in another workspace', function () {
    $this->office->assignRole('research_coordinator');
    $this->actingAs($this->office)
        ->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_OFFICE]);

    $this->get('/research-coordinator/proposals')->assertNotFound();
    $this->getJson(route('research_secretary.proposals.index'))->assertForbidden();
    $this->get(route('topics.show', $this->topic))->assertForbidden();
    $this->postJson(route('research_secretary.topics.lrec-feedback.store', $this->topic), [
        'committee_comments' => [['comment' => 'This comment must not be saved.']],
    ])->assertForbidden();

    $this->topic->update(['status' => TopicProposal::STATUS_LREC_QUEUED]);
    $this->postJson(route('research_secretary.topics.lrec-review.start', $this->topic))->assertForbidden();
    expect($this->topic->reviews()->count())->toBe(0);
});

test('Research Office cannot submit empty comments or a Research Head decision', function () {
    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post(route('research_secretary.topics.lrec-feedback.store', $this->topic), ['committee_comments' => []])
        ->assertSessionHasErrors('committee_comments');

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->post(route('research_secretary.topics.lrec-feedback.store', $this->topic), [
            'status' => 'ready_for_signature',
            'committee_comments' => [['reviewer' => 'LREC', 'comment' => 'Clarify the method.']],
        ])
        ->assertSessionHasErrors('status');

    $this->actingAs($this->office)
        ->withSession(['active_role' => 'research_office_secretary', 'active_workspace' => User::WORKSPACE_RESEARCH_SECRETARY])
        ->patch(route('research_head.topics.updateStatus', $this->topic), ['status' => 'ready_for_signature'])
        ->assertForbidden();

    expect($this->topic->fresh()->status)->toBe(TopicProposal::STATUS_LREC_REVIEW);
});
