<?php

use App\Models\ProjectDocument;
use App\Models\ProjectNarrativeReport;
use App\Models\TopicProposal;
use App\Models\User;
use App\Notifications\ProposalActivityNotification;
use App\Services\AccessibleRecordSearch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\ExecutableFinder;

beforeEach(function (): void {
    Storage::fake('local');
    Notification::fake();
    $this->withoutVite();

    foreach (['faculty_researcher', 'research_head', User::ROLE_RESEARCH_OFFICE_SECRETARY] as $role) {
        Role::findOrCreate($role, 'web');
    }
    $this->leader = User::factory()->create(['college' => 'College of Engineering'])->assignRole('faculty_researcher');
    $this->office = User::factory()->create(['college' => $this->leader->college])->assignRole(User::ROLE_RESEARCH_OFFICE_SECRETARY);
    $this->head = User::factory()->create(['college' => $this->leader->college])->assignRole('research_head');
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

test('the project explorer lists the signed terminal report and existing deliverables as files', function (): void {
    $terminal = $this->project->narrativeReports()->create([
        'submitted_by' => $this->leader->id,
        'report_type' => 'terminal',
        'submission_date' => now()->toDateString(),
        'submission_status' => ProjectNarrativeReport::SUBMISSION_STATUS_SUBMITTED,
        'review_stage' => 'secretary',
        'review_status' => ProjectNarrativeReport::STATUS_PENDING,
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
        'photos' => [],
        'official_pdf_path' => 'terminal-report.pdf',
        'official_pdf_filename' => 'terminal-report.pdf',
    ]);
    Storage::disk('local')->put('terminal-report.pdf', "%PDF-1.7\nTerminal report");
    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->getJson($this->workspaceUrl)->assertSuccessful()
        ->assertJsonPath('final_deliverables.0.status', 'Awaiting office review')
        ->assertJsonPath('final_deliverables.0.document', null)
        ->assertJsonPath('final_deliverables.0.report_url', route('topics.show', $this->project).'#terminal-reports');

    $terminal->update([
        'review_stage' => 'head',
        'review_status' => ProjectNarrativeReport::STATUS_REVIEWED,
        'official_pdf_path' => 'signed-terminal.pdf',
        'terminal_data' => ['signed_copy' => ['path' => 'signed-terminal.pdf', 'original_filename' => 'signed-terminal.pdf', 'checksum' => hash('sha256', "%PDF-1.7\nSigned terminal report")]],
    ]);
    Storage::disk('local')->put('signed-terminal.pdf', "%PDF-1.7\nSigned terminal report");

    $leaderPage = $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->get(route('topics.show', $this->project))
        ->assertSuccessful()
        ->assertSee('data-project-document-key="signed-narrative-report-'.$terminal->id.'"', false)
        ->assertDontSee('data-project-document-key="narrative-report-'.$terminal->id.'"', false)
        ->assertSeeInOrder(['id="final-deliverables-tab-button"', 'id="project-monitoring-tab"', 'id="final-deliverables-tab"', 'id="final-deliverables"', '<table', 'Signed Terminal Report', 'Turnitin Similarity Report', 'Publishable manuscript', 'id="project-files-tab"'], false)
        ->assertSee('Preview signed-terminal.pdf')
        ->assertSee('aria-controls="final-form-turnitin"', false)
        ->assertSee('id="final-form-manuscript"', false)
        ->assertSee('Choose PDF')
        ->assertDontSee('name="similarity_percentage"', false)
        ->assertSee('action="'.$this->storeUrl.'"', false)
        ->assertDontSee('name="review_status"', false);
    if (getenv('ATHENA_EXPORT_PROJECT_FILES') === '1') {
        file_put_contents(storage_path('framework/testing/final-leader.html'), $leaderPage->getContent());
    }
    $this->get(route('project-narrative-reports.signed-copy.download', $terminal))
        ->assertDownload('signed-terminal.pdf');

    Process::fake(['*' => Process::sequence()
        ->push(Process::result("Integrity Overview\n0% Overall Similarity\n0% Internet Sources"))
        ->push(Process::result("ORIGINALITY REPORT\n8.50%   4%  3%   6%\nSIMILARITY INDEX   INTERNET SOURCES   PUBLICATIONS   STUDENT PAPERS")),
    ]);
    $this->post($this->storeUrl, [
        'deliverable_type' => 'turnitin',
        'document' => UploadedFile::fake()->createWithContent('similarity.pdf', "%PDF-1.7\nSimilarity"),
        'similarity_percentage' => '97',
    ])->assertRedirect($this->folderUrl);
    $this->post($this->storeUrl, [
        'deliverable_type' => 'manuscript',
        'document' => UploadedFile::fake()->createWithContent('manuscript.pdf', "%PDF-1.7\nManuscript"),
        'similarity_percentage' => '35',
    ])->assertRedirect($this->folderUrl);

    $first = $this->project->projectDocuments()->where('deliverable_type', 'turnitin')->sole();
    $manuscript = $this->project->projectDocuments()->where('deliverable_type', 'manuscript')->sole();
    expect($first->similarity_percentage)->toBe('0.00')
        ->and($manuscript->similarity_percentage)->toBeNull();
    $this->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertSee('Preview similarity.pdf')
        ->assertSee('Preview manuscript.pdf')
        ->assertDontSee('required for corrections')
        ->assertSee('data-project-document-key="project-document-'.$first->id.'"', false)
        ->assertSee('data-project-document-key="project-document-'.$manuscript->id.'"', false);
    $reviewUrl = route('topics.final-deliverables.review', [$this->project, $first]);
    $this->patch($reviewUrl, ['review_status' => 'accepted'])->assertForbidden();

    Notification::assertSentTo($this->office, ProposalActivityNotification::class, fn ($notice) => $notice->url === $this->folderUrl);
    Notification::assertNotSentTo($this->head, ProposalActivityNotification::class);
    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertSee('Awaiting secretary review')->assertDontSee('similarity.pdf')
        ->assertDontSee('action="'.$reviewUrl.'"', false);
    $headQueue = route('research_head.report-reviews.index', ['type' => 'final']);
    $officeQueue = route('research_secretary.reports.index', ['type' => 'final']);
    $this->get($headQueue)->assertSuccessful()->assertDontSee($this->folderUrl, false);
    expect(app(AccessibleRecordSearch::class)->search($this->head, 'similarity.pdf', 'files')->total())->toBe(0);
    $this->get(route('topics.documents.download', [$this->project, $first]))->assertForbidden();
    $this->get(route('topics.documents.view', [$this->project, $first]))->assertForbidden();
    $this->patch($reviewUrl, ['review_status' => 'accepted'])->assertForbidden();
    $this->getJson($this->workspaceUrl)->assertJsonPath('final_deliverables.1.document', null)
        ->assertJsonPath('final_deliverables.1.review_url', null);

    $other = User::factory()->create(['college' => 'College of Education'])->assignRole(User::ROLE_RESEARCH_OFFICE_SECRETARY);
    $this->actingAs($other)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY])
        ->patch($reviewUrl, ['review_status' => 'forward'])->assertForbidden();
    $this->get($officeQueue)->assertSuccessful()->assertDontSee($this->folderUrl, false);
    $this->actingAs($this->office)->get($officeQueue)->assertSuccessful()->assertSee($this->folderUrl, false)
        ->assertSee('Turnitin Similarity Report')->assertSee('Publishable manuscript');
    $officePage = $this->actingAs($this->office)->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertSee('aria-controls="final-form-turnitin"', false)
        ->assertSee('Forward to Research Head')->assertSee('0.00% similarity')->assertDontSee('value="accepted"', false);
    if (getenv('ATHENA_EXPORT_PROJECT_FILES') === '1') {
        file_put_contents(storage_path('framework/testing/final-office.html'), $officePage->getContent());
    }
    $this->patch($reviewUrl, ['review_status' => 'accepted'])->assertSessionHasErrors('review_status', null, 'finalDeliverables');
    $this->patch($reviewUrl, ['review_status' => 'forward', 'review_remarks' => 'Complete.'])->assertRedirect($this->folderUrl);
    $this->patch($reviewUrl, ['review_status' => 'forward'])->assertForbidden();
    Notification::assertSentTo($this->head, ProposalActivityNotification::class, fn ($notice) => $notice->url === $this->folderUrl);
    $manuscriptUrl = route('topics.final-deliverables.review', [$this->project, $manuscript]);
    $this->patch($manuscriptUrl, ['review_status' => 'corrections_requested'])->assertSessionHasErrors('review_remarks', null, 'finalDeliverables');
    $this->patch($manuscriptUrl, ['review_status' => 'corrections_requested', 'review_remarks' => 'Please include the abstract.'])->assertRedirect($this->folderUrl);
    Notification::assertSentTo($this->leader, ProposalActivityNotification::class);
    $this->get($officeQueue)->assertSuccessful()->assertDontSee($this->folderUrl, false);
    $headPage = $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertDontSee('manuscript.pdf')->assertSee('0.00% similarity')
        ->assertSee('action="'.$reviewUrl.'"', false)
        ->assertSee('Request corrections')
        ->assertDontSee('name="similarity_percentage"', false);
    $this->get($headQueue)->assertSuccessful()->assertSee($this->folderUrl, false)
        ->assertSee('Turnitin Similarity Report')->assertDontSee('Publishable manuscript');
    $this->get(route('topics.documents.download', [$this->project, $first]))->assertDownload('similarity.pdf');
    if (getenv('ATHENA_EXPORT_PROJECT_FILES') === '1') {
        file_put_contents(storage_path('framework/testing/final-head.html'), $headPage->getContent());
    }
    $this->getJson($this->workspaceUrl)->assertSuccessful()
        ->assertJsonPath('final_deliverables.0.document.download_url', route('project-narrative-reports.signed-copy.download', $terminal))
        ->assertJsonPath('final_deliverables.1.similarity_percentage', '0.00')
        ->assertJsonPath('final_deliverables.1.status', 'Awaiting Research Head review')
        ->assertJsonPath('final_deliverables.2.status', 'Corrections requested');
    $this->patch($reviewUrl, ['review_status' => 'corrections_requested'])->assertSessionHasErrors(['review_remarks'], null, 'finalDeliverables');
    $this->patch($reviewUrl, ['review_status' => 'corrections_requested', 'review_remarks' => 'Upload the complete report.'])
        ->assertRedirect($this->folderUrl);

    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertSee('Upload the complete report.')->assertSee('Please include the abstract.')
        ->assertSee('Upload corrected PDF');
    $this->post($this->storeUrl, [
        'deliverable_type' => 'turnitin',
        'document' => UploadedFile::fake()->createWithContent('full-similarity.pdf', "%PDF-1.7\nFull similarity"),
    ])->assertRedirect($this->folderUrl);
    $latest = $this->project->projectDocuments()->where('deliverable_type', 'turnitin')->latest('id')->firstOrFail();
    expect($latest->id)->not->toBe($first->id);
    Storage::disk('local')->assertExists($first->file_path);

    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->patch($reviewUrl, ['review_status' => 'accepted'])->assertSessionHasErrors(['review_status'], null, 'finalDeliverables');
    $latestUrl = route('topics.final-deliverables.review', [$this->project, $latest]);
    $this->patch($latestUrl, ['review_status' => 'accepted'])->assertForbidden();
    $this->actingAs($this->office)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_SECRETARY])
        ->patch($latestUrl, ['review_status' => 'forward'])->assertRedirect($this->folderUrl);
    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->patch($latestUrl, ['review_status' => 'accepted', 'review_remarks' => 'Stale correction'])
        ->assertRedirect($this->folderUrl);
    expect($latest->refresh()->secretary_reviewed_by)->toBe($this->office->id)
        ->and($latest->reviewed_by)->toBe($this->head->id)
        ->and($first->refresh()->secretary_remarks)->toBeNull()
        ->and($latest->review_remarks)->toBeNull()
        ->and($first->review_remarks)->toBe('Upload the complete report.');
    $this->getJson($this->workspaceUrl)
        ->assertJsonPath('final_deliverables.1.status', 'Accepted')
        ->assertJsonPath('final_deliverables.1.similarity_percentage', '8.50');
    $this->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertSee('8.50% similarity')
        ->assertDontSee('0.00% similarity')
        ->assertDontSee('action="'.route('topics.final-deliverables.review', [$this->project, $latest]).'"', false);
});

test('a missing college keeps the submission pending and warns the leader instead of skipping the secretary', function (): void {
    $this->leader->update(['college' => null]);
    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, [
            'deliverable_type' => 'manuscript',
            'document' => UploadedFile::fake()->createWithContent('draft.pdf', "%PDF-1.7\nDraft"),
        ])->assertRedirect($this->folderUrl)->assertSessionHas('deliverable_warning');
    $document = $this->project->projectDocuments()->sole();
    expect($document->review_status)->toBe(ProjectDocument::REVIEW_PENDING);
    Storage::disk('local')->assertExists($document->file_path);
    Notification::assertNotSentTo($this->head, ProposalActivityNotification::class);
});

test('final uploads require project ownership and a valid PDF before reading a score', function (): void {
    Process::fake();
    $outsider = User::factory()->create()->assignRole('faculty_researcher');
    $this->actingAs($outsider)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, ['deliverable_type' => 'manuscript'])->assertForbidden();
    $plainText = UploadedFile::fake()->createWithContent('sample.txt', 'plain text');
    $this->actingAs($this->leader)
        ->post($this->storeUrl, [
            'deliverable_type' => 'turnitin',
            'document' => new UploadedFile($plainText->getPathname(), 'fake.pdf', 'application/pdf', test: true),
            'similarity_percentage' => '101',
        ])->assertRedirect($this->folderUrl)
        ->assertSessionHasErrors(['document'], null, 'finalDeliverables')
        ->assertSessionHasInput('deliverable_type', 'turnitin');
    expect($this->project->projectDocuments()->where('category', ProjectDocument::CATEGORY_FINAL_DELIVERABLES)->count())->toBe(0);

    $this->withCookie(config('session.cookie'), session()->getId())
        ->get(route('topics.show', $this->project))->assertSuccessful()
        ->assertSee('aria-expanded="true" aria-controls="final-form-turnitin"', false)
        ->assertSee('aria-expanded="false" aria-controls="final-form-manuscript"', false)
        ->assertDontSee('name="similarity_percentage"', false)
        ->assertSee('role="alert"', false);
    Process::assertNothingRan();
});

test('the report score comes from the overall summary and ignores source matches', function (string $text, string $expected): void {
    Process::fake(['*' => Process::result($text)]);
    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, [
            'deliverable_type' => 'turnitin',
            'document' => UploadedFile::fake()->createWithContent('report.pdf', libraryPdf()),
        ])->assertSessionDoesntHaveErrors()->assertRedirect($this->folderUrl);
    expect($this->project->projectDocuments()->sole()->similarity_percentage)->toBe($expected);
})->with([
    'overview' => ["Turnitin\fIntegrity Overview\n  18% Overall Similarity \n10% Internet sources\n4% Publications", '18.00'],
    'label first' => ["Overall Similarity:\n\n12,25 %\n2% Publications", '12.25'],
    'legacy' => ["ORIGINALITY REPORT\n100%\nSIMILARITY INDEX\n23% Internet Sources", '100.00'],
    'table' => ["Similarity Index    Similarity by Source    Percentage\n  7%   Internet Sources    4%", '7.00'],
]);

test('ambiguous or missing report totals never send a file to the secretary', function (string $text): void {
    Process::fake(['*' => Process::result($text)]);
    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, [
            'deliverable_type' => 'turnitin',
            'document' => UploadedFile::fake()->createWithContent('report.pdf', libraryPdf()),
            'similarity_percentage' => '19',
        ])->assertRedirect($this->folderUrl)->assertSessionHasErrors(['document'], null, 'finalDeliverables');
    expect($this->project->projectDocuments()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'scan' => [''],
    'only sources' => ["Top Sources\n24% Internet Sources\n3% Publications"],
    'inconsistent totals' => ["10% Overall Similarity\fSimilarity Score: 20%"],
    'outside range' => ['101% Overall Similarity'],
    'negative' => ['-10% Overall Similarity'],
    'different pages' => ["12%\fSimilarity Index"],
]);

test('the configured PDF reader extracts a real overview page when the report is submitted', function (): void {
    $binary = config('research_assistant.document.pdftotext_binary');
    if (! is_file($binary) && ! (new ExecutableFinder)->find($binary)) {
        $this->markTestSkipped('Set PDFTOTEXT_BINARY to the path of the PDF reader to test extraction.');
    }

    $stream = 'BT /F1 16 Tf 54 730 Td (Integrity Overview) Tj 0 -40 Td (14% Overall Similarity) Tj 0 -32 Td (8% Internet Sources) Tj ET';
    $pdf = "%PDF-1.4\n";
    $xref = "0000000000 65535 f \n";
    foreach ([
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length '.strlen($stream).">>\nstream\n".$stream."\nendstream",
    ] as $index => $object) {
        $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $pdf .= "xref\n0 6\n".$xref."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".strlen($pdf)."\n%%EOF\n";

    $this->actingAs($this->leader)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_FACULTY_RESEARCHER])
        ->post($this->storeUrl, [
            'deliverable_type' => 'turnitin',
            'document' => UploadedFile::fake()->createWithContent('overview.pdf', $pdf),
        ])->assertSessionDoesntHaveErrors()->assertRedirect($this->folderUrl);
    expect($this->project->projectDocuments()->sole()->similarity_percentage)->toBe('14.00');
});

test('the Research Head project lists number rows through pagination', function (string $route, string $status): void {
    $this->project->update(['project_status' => $status]);
    for ($index = 1; $index <= 15; $index++) {
        $project = $this->project->replicate();
        $project->title = 'Coastal mapping '.$index;
        $project->save();
    }

    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->get(route($route, ['view' => 'monitoring', 'page' => 2]))
        ->assertSuccessful()->assertSee('data-project-row-number>16.</span>', false);
})->with([
    'research projects' => ['research_head.projects.index', 'ongoing'],
    'completed projects' => ['research_head.completed-projects.index', 'completed'],
]);

test('budget monitoring numbers the visible projects from one after a search', function (): void {
    foreach (['Seagrass survey', 'Coastal mapping extension'] as $title) {
        $project = $this->project->replicate();
        $project->title = $title;
        $project->save();
    }

    $this->actingAs($this->head)->withSession([User::ACTIVE_WORKSPACE_SESSION_KEY => User::WORKSPACE_RESEARCH_HEAD])
        ->get(route('research_head.budgets.index', ['q' => 'Coastal mapping']))
        ->assertSuccessful()
        ->assertSeeInOrder(['data-project-row-number>1.</span>', 'data-project-row-number>2.</span>'], false)
        ->assertDontSee('data-project-row-number>3.</span>', false)
        ->assertDontSee('Seagrass survey');
});
