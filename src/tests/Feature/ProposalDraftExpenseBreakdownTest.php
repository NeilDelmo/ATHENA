<?php

use App\Contracts\DocumentPdfConverter;
use App\Models\ProposalDraft;
use App\Models\ProposalVersionFile;
use App\Models\ResearchCall;
use App\Models\User;
use App\Services\ExpenseBreakdownDocumentService;
use App\Support\ExpenseBreakdownData;
use App\Support\LineItemBudgetData;
use App\Support\ProposalBudgetConsistency;
use App\Support\ProposalDraftReadiness;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Role::firstOrCreate(['name' => 'faculty']);
    Role::firstOrCreate(['name' => 'research_head']);

    $head = User::factory()->create();
    $head->assignRole('research_head');
    $this->faculty = User::factory()->create(['name' => 'Faculty Owner']);
    $this->faculty->assignRole('faculty');
    $this->otherFaculty = User::factory()->create();
    $this->otherFaculty->assignRole('faculty');
    $call = ResearchCall::create([
        'title' => 'Open Institutional Research Call',
        'academic_year' => '2026-2027',
        'opens_at' => now()->subDay(),
        'closes_at' => now()->addMonth(),
        'max_active_research_per_faculty' => 2,
        'maximum_budget' => 500000,
        'status' => 'open',
        'created_by' => $head->id,
    ]);
    $this->draft = ProposalDraft::create([
        'user_id' => $this->faculty->id,
        'research_call_id' => $call->id,
        'project_title' => 'Online Research Journal',
        'duration_months' => 12,
        'planned_start' => '2026-08-01',
        'planned_end' => '2027-07-31',
        'project_leader' => 'Faculty Owner',
    ]);
    $this->payload = [
        'document_version' => 0,
        'items' => [
            [
                'category' => 'mooe',
                'account' => 'Communication Expenses',
                'sub_account' => 'Telephone Expenses',
                'particulars' => 'Prepaid Card',
                'details' => 'Prepaid Call Card',
                'purpose' => 'For communication purposes',
                'unit' => 'pc',
                'quantity' => 12,
                'unit_cost' => 300,
            ],
            [
                'category' => 'mooe',
                'account' => 'Professional Services',
                'sub_account' => 'Other Professional Services',
                'particulars' => 'Back End Developer',
                'details' => 'Back End Developer',
                'purpose' => 'Responsible for system development',
                'unit' => 'hours',
                'quantity' => 240,
                'unit_cost' => 219.85,
            ],
            [
                'category' => 'capital_outlay',
                'account' => 'Machinery and Equipment Outlay',
                'sub_account' => 'ICT Equipment',
                'particulars' => 'Workstation',
                'details' => 'Development workstation',
                'purpose' => 'For application development and testing',
                'unit' => 'unit',
                'quantity' => 1,
                'unit_cost' => 50000,
            ],
        ],
    ];

    $this->withoutVite();
});

test('the estimated expense paper opens as a structured editor instead of a PDF uploader', function () {
    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.expense-breakdown.edit', $this->draft))
        ->assertOk()
        ->assertDontSeeText('printed above the official expense table')
        ->assertSee('Expense items')
        ->assertSee('Use MOOE, Capital Outlay, or both.')
        ->assertSee('Descriptions / Specifications / Details')
        ->assertSee('Purpose in the project')
        ->assertSee('Unit Cost (Php)')
        ->assertSee('Select an official account')
        ->assertSee('Total estimated budget')
        ->assertSee('data-expense-item-primary', false)
        ->assertSee('itemSummary(item)', false)
        ->assertSee('itemGroupingSummary(item)', false)
        ->assertSee('isItemExpanded(item)', false)
        ->assertSee('Collapse')
        ->assertSee('>Edit<', false)
        ->assertSee('Institutional budget limit')
        ->assertSee('150,000.00')
        ->assertSee('Budget limit exceeded')
        ->assertSee('border-slate-300 bg-gray-50', false)
        ->assertSee('expense-breakdown-preview-panel')
        ->assertSee('data-proposal-paper-workspace', false)
        ->assertSee('data-expense-breakdown-workspace', false)
        ->assertSee('proposal-writing-columns', false)
        ->assertSee('proposal-preview-dock', false)
        ->assertSee('Enlarge the paper preview')
        ->assertDontSee('Refresh preview')
        ->assertSee('Retry preview')
        ->assertSee('x-show="previewError || validationMessage"', false)
        ->assertSee('Minimize preview')
        ->assertSee('Document zoom controls')
        ->assertSee(':inert="previewFullscreen"', false)
        ->assertDontSee('data-proposal-preview-drag-handle', false)
        ->assertSee('Preview paper')
        ->assertSee('Changes save automatically.')
        ->assertSee('data-expense-breakdown-autosave="true"', false)
        ->assertSee('data-expense-breakdown-autosave-form', false)
        ->assertDontSee('data-paper-save-exit', false)
        ->assertDontSee('Choose completed PDF');

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.show', $this->draft))
        ->assertOk()
        ->assertSee(route('faculty.proposal-drafts.expense-breakdown.edit', $this->draft), false)
        ->assertDontSee('Upload PDF');
});

test('the Estimated Expense Breakdown auto-save returns the current version without duplicating unchanged versions', function () {
    $this->draft->update([
        'duration_months' => null,
        'planned_start' => null,
        'planned_end' => null,
    ]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), [
            ...$this->payload,
            'save_as_draft' => true,
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('document_version', 1)
        ->assertJsonPath('saved_as_draft', true);

    $document = $this->draft->documents()
        ->where('document_type', ProposalVersionFile::TYPE_EXPENSE_BREAKDOWN)
        ->sole();

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), [
            ...$document->source_data,
            'document_version' => 1,
            'save_as_draft' => true,
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('document_version', 1);

    expect($document->fresh()->lock_version)->toBe(1)
        ->and($document->versions()->count())->toBe(1);
});

test('saving a smaller expense item list removes the deleted item from the working copy', function () {
    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), [
            ...$this->payload,
            'save_as_draft' => true,
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('document_version', 1);

    $remainingItems = $this->payload['items'];
    unset($remainingItems[1]);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), [
            'document_version' => 1,
            'items' => array_values($remainingItems),
            'save_as_draft' => true,
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('document_version', 2);

    $document = $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_EXPENSE_BREAKDOWN)->sole()->fresh();

    expect($document->source_data['items'])->toHaveCount(2)
        ->and(collect($document->source_data['items'])->pluck('particulars')->all())
        ->not->toContain('Back End Developer');
});

test('expense items are validated saved resumed and marked ready', function () {
    $invalid = $this->payload;
    unset($invalid['items'][0]['purpose']);

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), $invalid)
        ->assertSessionHasErrors('items.0.purpose');

    $invalidGrouping = $this->payload;
    $invalidGrouping['items'][0]['sub_account'] = 'ICT Equipment';

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), $invalidGrouping)
        ->assertSessionHasErrors('items.0');

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), $this->payload)
        ->assertRedirect(route('faculty.proposal-drafts.expense-breakdown.edit', $this->draft))
        ->assertSessionHas('success', 'Estimated Expense Breakdown saved.');

    $document = $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_EXPENSE_BREAKDOWN)->sole();

    expect($document->document_type)->toBe(ProposalVersionFile::TYPE_EXPENSE_BREAKDOWN)
        ->and($document->source_data['items'])->toHaveCount(3)
        ->and($document->source_data['items'][0]['account'])->toBe('Communication Expenses')
        ->and($document->source_data['items'][0]['sub_account'])->toBe('Telephone Expenses')
        ->and($document->source_data['items'][1]['account'])->toBe('Professional Services')
        ->and($document->source_data['items'][1]['sub_account'])->toBe('Other Professional Services')
        ->and($document->source_data['items'][1]['unit_cost'])->toBe(219.85)
        ->and($document->file_path)->toBeNull()
        ->and($document->completed_at)->not->toBeNull()
        ->and(app(ProposalDraftReadiness::class)->checklist($this->draft->fresh())['expense-breakdown']['complete'])->toBeTrue();

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.expense-breakdown.edit', $this->draft))
        ->assertOk()
        ->assertSee('Back End Developer')
        ->assertSee('Professional Services')
        ->assertSee(':selected="account.label === item.account"', false)
        ->assertSee(':selected="subAccount.label === item.sub_account"', false)
        ->assertSee(':value="item.account"', false)
        ->assertSee(':value="item.sub_account"', false);

    $this->actingAs($this->faculty)
        ->get(route('faculty.proposal-drafts.show', $this->draft))
        ->assertOk()
        ->assertSee(route('faculty.proposal-drafts.expense-breakdown.edit', $this->draft), false);
});

test('the preview follows the supplied official table and calculates grouped totals', function () {
    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.expense-breakdown.preview', $this->draft), $this->payload)
        ->assertOk()
        ->assertSee('Estimated Breakdown and Details of Expenses')
        ->assertSee('Project Title:')
        ->assertSee('Online Research Journal')
        ->assertSee('Descriptions/ Specifications/ Details')
        ->assertSee('Total for Telephone Expenses')
        ->assertSee('rowspan="2"', false)
        ->assertSee('class="expense-breakdown-sub-account-total">', false)
        ->assertSee('<th colspan="6" scope="row">Total for Telephone Expenses</th>', false)
        ->assertSee('TOTAL MOOE:')
        ->assertSee('TOTAL CAPITAL OUTLAY:')
        ->assertSee('TOTAL MOOE and CAPITAL OUTLAY:')
        ->assertSee('106,364.00');
});

test('the preview stylesheet mirrors the official title weight, border hierarchy, and total-row formatting', function () {
    $stylesheet = file_get_contents(resource_path('css/expense-breakdown-print.css'));

    expect($stylesheet)
        ->toContain('min-width: 8.5in;', 'width: 8.5in;', 'min-width: 0;', 'zoom: 1 !important;')
        ->toContain('.expense-breakdown-project-title {')
        ->toContain('font-weight: 700;')
        ->toContain('border: 2px solid #111;')
        ->toContain('border-width: 1px 2px;')
        ->toContain('.expense-breakdown-account-total th,')
        ->toContain('.expense-breakdown-section-total th,')
        ->toContain('.expense-breakdown-grand-total th {')
        ->toContain('text-align: center;')
        ->toContain('.expense-breakdown-sub-account-total td,')
        ->toContain('.expense-breakdown-account-total td,')
        ->toContain('.expense-breakdown-section-total td,')
        ->toContain('.expense-breakdown-grand-total td {');
});

test('an incomplete expense breakdown can be previewed but not downloaded', function () {
    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.expense-breakdown.preview', $this->draft), [])
        ->assertOk()
        ->assertSee('Estimated Breakdown and Details of Expenses');

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.expense-breakdown.download', $this->draft), [])
        ->assertSessionHasErrors();
});

test('over-budget expense breakdowns remain drafts and can be previewed for printing', function () {
    $overBudgetPayload = $this->payload;
    $overBudgetPayload['items'][2]['unit_cost'] = 100000;

    $this->actingAs($this->faculty)
        ->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), [
            ...$overBudgetPayload,
            'save_as_draft' => true,
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('saved_as_draft', true);

    $this->actingAs($this->faculty)
        ->postJson(route('faculty.proposal-drafts.expense-breakdown.preview', $this->draft), $overBudgetPayload)
        ->assertOk()
        ->assertSee('Estimated Breakdown and Details of Expenses')
        ->assertSee('156,364.00');

    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), $overBudgetPayload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'items' => 'The total estimated budget cannot exceed the research call budget of Php 150,000.00.',
        ]);
});

test('the generated Excel file preserves the supplied workbook layout styles and formulas', function () {
    $validated = [
        'project_title' => $this->draft->project_title,
        'items' => $this->payload['items'],
    ];
    $contents = app(ExpenseBreakdownDocumentService::class)
        ->generate(ExpenseBreakdownData::fromValidated($validated));
    $temporaryPath = tempnam(sys_get_temp_dir(), 'expense-breakdown-test-');

    expect($contents)->toStartWith('PK');
    file_put_contents($temporaryPath, $contents);
    $archive = new ZipArchive;

    try {
        expect($archive->open($temporaryPath))->toBeTrue();
        $worksheetXml = $archive->getFromName('xl/worksheets/sheet1.xml');
        $workbookXml = $archive->getFromName('xl/workbook.xml');
        $stylesXml = $archive->getFromName('xl/styles.xml');
        $worksheetDocument = new DOMDocument;
        $workbookDocument = new DOMDocument;

        expect($worksheetDocument->loadXML($worksheetXml))->toBeTrue()
            ->and($workbookDocument->loadXML($workbookXml))->toBeTrue();

        expect($worksheetXml)->not->toContain('please remove the blank rows');
        expect($worksheetXml)
            ->toContain('paperSize="14"')
            ->toContain('orientation="portrait"')
            ->toContain('Descriptions/ Specifications/ Details')
            ->toContain('Total for Telephone Expenses')
            ->toContain('TOTAL MOOE and CAPITAL OUTLAY:')
            ->toContain('<f>G')
            ->toContain('*H')
            ->toContain('<v>106364</v>');
        expect($workbookXml)
            ->toContain('Breakdown!$A$1:$I$')
            ->toContain('fullCalcOnLoad="1"');
        expect($stylesXml)
            ->toContain('FFC9DAF8')
            ->toContain('FFFFF2CC')
            ->toContain('FFFFD966')
            ->toContain('FFB6D7A8');
        expect($archive->locateName('word/document.xml'))->toBeFalse();
        expect($archive->locateName('xl/calcChain.xml'))->toBeFalse();
    } finally {
        $archive->close();
        unlink($temporaryPath);
    }

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.expense-breakdown.download', $this->draft), $this->payload)
        ->assertHeader('content-type', 'application/pdf')
        ->assertDownload('online-research-journal-estimated-expense-breakdown.pdf');
});

test('contingency uses the official single-amount workbook row', function () {
    $payload = [
        'items' => [[
            'category' => 'mooe',
            'account' => 'Contingency',
            'sub_account' => 'none',
            'particulars' => 'N/A',
            'details' => 'N/A',
            'purpose' => 'For unexpected/unforeseen expenses',
            'unit' => 'N/A',
            'quantity' => 1,
            'unit_cost' => 2500,
        ]],
    ];

    $this->actingAs($this->faculty)
        ->post(route('faculty.proposal-drafts.expense-breakdown.preview', $this->draft), $payload)
        ->assertOk()
        ->assertSee('For unexpected/unforeseen expenses')
        ->assertSee('2,500.00');

    $expenseBreakdown = ExpenseBreakdownData::fromValidated([
        'project_title' => $this->draft->project_title,
        ...$payload,
    ]);

    expect($expenseBreakdown['items'][0])
        ->quantity->toBe(1.0)
        ->total_cost->toBe(2500.0)
        ->is_contingency->toBeTrue();
});

test('a single expense category completes both budget papers and supplies Detailed Proposal totals', function (int $itemIndex, float $mooeTotal, float $coTotal) {
    $this->mock(DocumentPdfConverter::class)->shouldReceive('convertDocx')->once()->andReturn("%PDF-1.7\nBudget test");
    $expensePayload = ['document_version' => 0, 'items' => [$this->payload['items'][$itemIndex]]];
    $this->actingAs($this->faculty)
        ->putJson(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), $expensePayload)
        ->assertOk()->assertJsonPath('saved_as_draft', false);
    $budgetVersion = $this->draft->documents()->where('document_type', ProposalVersionFile::TYPE_LINE_ITEM_BUDGET)->sole()->lock_version;
    $this->putJson(route('faculty.proposal-drafts.line-item-budget.update', $this->draft), ['document_version' => $budgetVersion])
        ->assertOk()->assertJsonPath('saved_as_draft', false);

    $draft = $this->draft->fresh(['documents']);
    $budgetDocument = $draft->documents->firstWhere('document_type', ProposalVersionFile::TYPE_LINE_ITEM_BUDGET);
    $budget = LineItemBudgetData::fromValidated($budgetDocument->source_data);
    expect($budget['mooe_total'])->toEqual($mooeTotal)
        ->and($budget['co_total'])->toEqual($coTotal)
        ->and(app(ProposalBudgetConsistency::class)->compare($draft)['consistent'])->toBeTrue();
    $checklist = app(ProposalDraftReadiness::class)->checklist($draft);
    expect($checklist['line-item-budget']['complete'])->toBeTrue()
        ->and($checklist['expense-breakdown']['complete'])->toBeTrue();

    $this->postJson(route('faculty.proposal-drafts.expense-breakdown.preview', $draft), $expensePayload)
        ->assertOk()->assertSee('0.00');
    $this->postJson(route('faculty.proposal-drafts.line-item-budget.preview', $draft), [])
        ->assertOk()->assertSee('0.00');
    $this->post(route('faculty.proposal-drafts.line-item-budget.download', $draft), [])
        ->assertOk()->assertDownload();
    $this->get(route('faculty.proposal-drafts.detailed-proposal.edit', $draft))
        ->assertOk()->assertViewHas('budgetTotals', fn (array $totals): bool => $totals['mooe_total'] === $mooeTotal && $totals['co_total'] === $coTotal
        );
})->with([
    'MOOE without Capital Outlay' => [0, 3600.0, 0.0],
    'Capital Outlay without MOOE' => [2, 0.0, 50000.0],
]);

test('another faculty member cannot access expense breakdown endpoints', function () {
    foreach ([
        fn () => $this->get(route('faculty.proposal-drafts.expense-breakdown.edit', $this->draft)),
        fn () => $this->put(route('faculty.proposal-drafts.expense-breakdown.update', $this->draft), $this->payload),
        fn () => $this->post(route('faculty.proposal-drafts.expense-breakdown.preview', $this->draft), $this->payload),
        fn () => $this->post(route('faculty.proposal-drafts.expense-breakdown.download', $this->draft), $this->payload),
    ] as $request) {
        $this->actingAs($this->otherFaculty);
        $request()->assertForbidden();
    }
});
