<?php

use App\Models\ProjectDocument;
use App\Models\ProjectNarrativeReport;
use App\Models\TopicProposal;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Storage::fake('local');
    $this->withoutVite();

    foreach (['faculty_researcher', 'research_head'] as $role) {
        Role::findOrCreate($role, 'web');
    }
    $this->leader = User::factory()->create()->assignRole('faculty_researcher');
    $this->head = User::factory()->create()->assignRole('research_head');
    $this->project = TopicProposal::create([
        'user_id' => $this->leader->id,
        'title' => 'Coastal mapping',
        'status' => 'approved',
        'project_status' => 'ongoing',
        'notice_to_proceed_issued_at' => now()->subYear(),
        'notice_to_proceed_issued_by' => $this->head->id,
    ]);
    $this->storeUrl = route('topics.final-deliverables.store', $this->project);
    $this->folderUrl = route('topics.show', $this->project).'#final-deliverables';
    $this->workspaceUrl = route('research_head.projects.workspace.documents', $this->project);
});

test('the existing folders connect the signed terminal report and both final uploads to review', function (): void {
    $terminal = $this->project->narrativeReports()->create([
        'submitted_by' => $this->leader->id,
        'report_type' => 'terminal',
        'submission_date' => now()->toDateString(),
        'submission_status' => ProjectNarrativeReport::SUBMISSION_STATUS_SUBMITTED,
        'review_stage' => 'head',
        'review_status' => ProjectNarrativeReport::STATUS_REVIEWED,
        'researchers' => $this->leader->name,
        'implementation_start' => now()->subYear()->toDateString(),
        'implementation_end' => now()->subDay()->toDateString(),
        'budget' => 0,
        'funding_agency' => 'University',
        'accomplishment_summary' => 'Completed.',
        'introduction' => 'Introduction.',
        'objectives' => 'Objectives.',
        'methodology' => 'Method.',
        'results_discussion' => 'Results.',
        'terminal_data' => ['signed_copy' => ['path' => 'signed-terminal.pdf', 'original_filename' => 'signed-terminal.pdf', 'checksum' => hash('sha256', "%PDF-1.7\nSigned terminal report")]],
    ]);
    Storage::disk('local')->put('signed-terminal.pdf', "%PDF-1.7\nSigned terminal report");

    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->get(route('topics.show', $this->project))
        ->assertSuccessful()
        ->assertSee('data-final-deliverable="terminal"', false)
        ->assertSee('Turnitin similarity percentage');

    $this->post($this->storeUrl, [
        'deliverable_type' => 'turnitin',
        'document' => UploadedFile::fake()->createWithContent('similarity.pdf', "%PDF-1.7\nSimilarity"),
        'similarity_percentage' => '0',
    ])->assertRedirect($this->folderUrl);
    $this->post($this->storeUrl, [
        'deliverable_type' => 'manuscript',
        'document' => UploadedFile::fake()->createWithContent('manuscript.pdf', "%PDF-1.7\nManuscript"),
    ])->assertRedirect($this->folderUrl);

    $first = $this->project->projectDocuments()->where('deliverable_type', 'turnitin')->sole();
    $reviewUrl = route('topics.final-deliverables.review', [$this->project, $first]);
    $this->patch($reviewUrl, ['review_status' => 'accepted'])->assertForbidden();

    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->getJson($this->workspaceUrl)->assertSuccessful()
        ->assertJsonPath('final_deliverables.0.document.download_url', route('project-narrative-reports.signed-copy.download', $terminal))
        ->assertJsonPath('final_deliverables.1.similarity_percentage', '0.00')
        ->assertJsonPath('final_deliverables.1.status', 'Awaiting review')
        ->assertJsonPath('final_deliverables.2.status', 'Awaiting review');
    $this->patch($reviewUrl, ['review_status' => 'corrections_requested'])->assertSessionHasErrors(['review_remarks'], null, 'finalDeliverables');
    $this->patch($reviewUrl, ['review_status' => 'corrections_requested', 'review_remarks' => 'Upload the complete report.'])
        ->assertRedirect($this->folderUrl);

    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, [
            'deliverable_type' => 'turnitin',
            'document' => UploadedFile::fake()->createWithContent('full-similarity.pdf', "%PDF-1.7\nFull similarity"),
            'similarity_percentage' => '8.50',
        ])->assertRedirect($this->folderUrl);
    $latest = $this->project->projectDocuments()->where('deliverable_type', 'turnitin')->latest('id')->firstOrFail();
    expect($latest->id)->not->toBe($first->id);
    Storage::disk('local')->assertExists($first->file_path);

    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->patch($reviewUrl, ['review_status' => 'accepted'])->assertSessionHasErrors(['review_status'], null, 'finalDeliverables');
    $this->patch(route('topics.final-deliverables.review', [$this->project, $latest]), ['review_status' => 'accepted'])
        ->assertRedirect($this->folderUrl);
    $this->getJson($this->workspaceUrl)
        ->assertJsonPath('final_deliverables.1.status', 'Accepted')
        ->assertJsonPath('final_deliverables.1.similarity_percentage', '8.50');
});

test('final uploads require project ownership, a PDF and a valid similarity percentage', function (): void {
    $outsider = User::factory()->create()->assignRole('faculty_researcher');
    $this->actingAs($outsider)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, ['deliverable_type' => 'manuscript'])->assertForbidden();
    $this->actingAs($this->leader)
        ->post($this->storeUrl, [
            'deliverable_type' => 'turnitin',
            'document' => UploadedFile::fake()->createWithContent('fake.pdf', 'plain text'),
            'similarity_percentage' => '101',
        ])->assertSessionHasErrors(['document', 'similarity_percentage'], null, 'finalDeliverables');
    expect($this->project->projectDocuments()->where('category', ProjectDocument::CATEGORY_FINAL_DELIVERABLES)->count())->toBe(0);
});

test('the Research Head monitoring list numbers rows through pagination', function (): void {
    for ($index = 1; $index <= 15; $index++) {
        $project = $this->project->replicate();
        $project->title = 'Coastal mapping '.$index;
        $project->save();
    }

    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->get(route('research_head.projects.index', ['view' => 'monitoring', 'page' => 2]))
        ->assertSuccessful()->assertSee('data-project-row-number>16.</span>', false);
});
